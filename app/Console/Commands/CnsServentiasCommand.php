<?php

namespace App\Console\Commands;

use App\Models\BemEncontrado;
use App\Models\CartorioServentia;
use App\Services\Consultas\Cartorio\CatalogoServentias;
use App\Support\Bem;
use Illuminate\Console\Command;

/**
 * Preenche `cartorio_serventias.cns` com o CNS que a Pesquisa Prévia JÁ trouxe e JÁ foi paga.
 *
 *   php artisan onr:cns-serventias
 *
 * O CNS é o único endereço do portal imune ao problema de ordinal/grafia ("1º RI" vs "1º Ofício"),
 * e a página pública de preços do ONR não o publica: ele só pode ser MEDIDO, nunca derivado.
 *
 * 🔴 Só lê o nosso banco. Nenhuma rede, nenhuma origem, nenhuma chamada paga — `hdnIDCartorio` e
 * Número Registral entram quando um pedido real de usuário passar pelo portal, não aqui.
 *
 * 🔴 Nunca deduz e nunca elege vencedor: registro sem CNS ou sem ordinal é pulado (não se chuta o
 * ordinal pelo município), e a gravação exige par ÚNICO dos dois lados — uma só serventia na
 * tabela e um só CNS entre os registros. Qualquer outra coisa deixa a tabela como está e é impressa.
 * Idempotente: CNS já armazenado nunca é sobrescrito (nem em memória, nem no UPDATE).
 *
 * 🔴 O município do BEM não é o da SERVENTIA: um imóvel de Fernando Prestes pode estar registrado no
 * "1º Ofício de RI de Taquaritinga". Casar pelo município do imóvel gravaria o CNS de Taquaritinga
 * na linha `SP|fernando-prestes|1`, e esse CNS endereça ato registral pago, sem estorno, no
 * cartório errado. Por isso o slug do município precisa aparecer DENTRO do slug do nome da
 * serventia; senão o registro é pulado. Nome que abrevia a cidade também é pulado: perda honesta.
 */
class CnsServentiasCommand extends Command
{
    protected $signature = 'onr:cns-serventias';

    protected $description = 'Preenche o CNS das serventias a partir da Pesquisa Prévia já gravada (sem rede, sem custo)';

    public function handle(): int
    {
        $base = BemEncontrado::query()->whereIn('tipo', Bem::TIPOS_IMOVEL);
        $semMunicipio = (clone $base)
            ->where(fn ($q) => $q->whereNull('uf')->orWhereNull('municipio')->orWhereNull('detalhes'))
            ->count();

        $semCns = $semOrdinal = $semNomeConfere = 0;
        // chave (uf|slug|ordinal) => [cns => nº de registros]
        $medidos = [];

        (clone $base)
            ->whereNotNull('uf')->whereNotNull('municipio')->whereNotNull('detalhes')
            ->cursor()
            ->each(function (BemEncontrado $bem) use (&$medidos, &$semCns, &$semOrdinal, &$semNomeConfere) {
                $registro = $bem->registro();
                $cns = trim((string) ($registro['cns'] ?? ''));
                $ordinal = $registro['cartorio_numero'] ?? null;
                $slug = CatalogoServentias::slug((string) $bem->municipio);

                if ($cns === '') {
                    $semCns++;

                    return;
                }
                if ($ordinal === null) {
                    $semOrdinal++;

                    return;
                }
                if ($slug === '' || ! str_contains(CatalogoServentias::slug((string) ($registro['cartorio'] ?? '')), $slug)) {
                    $semNomeConfere++;

                    return;
                }

                $chave = strtoupper((string) $bem->uf).'|'.$slug.'|'.$ordinal;
                $medidos[$chave][$cns] = ($medidos[$chave][$cns] ?? 0) + 1;
            });

        $preenchidas = 0;
        $puladas = 0;
        $conflitos = 0;
        // identidade da serventia => ['grupo' => linhas, 'cns' => [cns => [chaves]]]
        $porGrupo = [];

        foreach ($medidos as $chave => $contagem) {
            [$uf, $slug, $ordinal] = explode('|', $chave);

            if (count($contagem) > 1) {
                $conflitos++;
                $this->warn("Conflito {$uf} {$slug} {$ordinal}º: registros divergem no CNS ("
                    .implode(', ', array_map(fn ($c, $n) => "{$c} em {$n} registro(s)", array_keys($contagem), $contagem))
                    .') — nada gravado');

                continue;
            }

            $cns = (string) array_key_first($contagem);

            $linhas = CartorioServentia::query()
                ->where('uf', $uf)
                ->where('ordinal', (int) $ordinal)
                ->where(fn ($q) => $q->where('municipio_slug', $slug)->orWhere('cidade_base_slug', $slug))
                ->get();

            // A mesma serventia aparece uma vez por serviço; serventias distintas (dois "2º" de
            // Niterói) se distinguem pela opção do portal.
            $serventias = $linhas->groupBy(fn (CartorioServentia $l) => $l->municipio_slug.'|'.$l->opcao_cidade);

            if ($serventias->count() !== 1) {
                $conflitos++;
                $this->warn("Sem par único {$uf} {$slug} {$ordinal}º (CNS {$cns}): "
                    .($serventias->isEmpty() ? 'nenhuma serventia na tabela' : $serventias->count().' serventias casam')
                    .' — nada gravado');

                continue;
            }

            $identidade = $uf.'|'.$ordinal.'|'.$serventias->keys()->first();
            $porGrupo[$identidade]['grupo'] = $serventias->first();
            $porGrupo[$identidade]['cns'][$cns][] = $chave;
        }

        $gravar = []; // cns => [identidade => [descrição, grupo]]

        foreach ($porGrupo as $identidade => $dados) {
            $grupo = $dados['grupo'];

            // Chaves de município diferentes podem cair na mesma serventia: a concordância é por
            // SERVENTIA, não por chave do registro.
            if (count($dados['cns']) > 1) {
                $conflitos++;
                $this->warn("Conflito {$identidade}: registros divergem no CNS ("
                    .implode('; ', array_map(fn ($c, $k) => "{$c} via ".implode(', ', $k), array_keys($dados['cns']), $dados['cns']))
                    .') — nada gravado');

                continue;
            }

            $cns = (string) array_key_first($dados['cns']);
            $armazenados = $grupo->pluck('cns')->filter()->unique()->values();

            if ($armazenados->count() > 1) {
                $conflitos++;
                $this->warn("Conflito {$identidade}: as linhas já divergem entre si ({$armazenados->implode(', ')}) — nada gravado");

                continue;
            }

            if ($armazenados->isNotEmpty()) {
                if ($armazenados->first() !== $cns) {
                    $this->warn("{$identidade} já tem CNS {$armazenados->first()}; a pesquisa prévia diz {$cns} — mantido o armazenado");
                }
                if ($grupo->whereNull('cns')->isEmpty() || $armazenados->first() !== $cns) {
                    $puladas++;

                    continue;
                }
            }

            $gravar[$cns][$identidade] = [$identidade, $grupo];
        }

        foreach ($gravar as $cns => $serventias) {
            if (count($serventias) > 1) {
                $conflitos++;
                $this->warn("Conflito: o CNS {$cns} apareceu para ".count($serventias).' serventias ('
                    .implode('; ', array_map(fn ($s) => $s[0], $serventias)).') — nada gravado');

                continue;
            }

            [$identidade, $grupo] = array_values($serventias)[0];
            $gravadas = CartorioServentia::whereIn('id', $grupo->pluck('id'))->whereNull('cns')->update(['cns' => $cns]);
            $preenchidas++;
            $this->line("  {$identidade} → CNS {$cns} ({$gravadas} linha(s))");
        }

        $this->info("CNS preenchido em {$preenchidas} serventia(s) · {$puladas} já tinham · {$conflitos} em conflito"
            ." · pulados: {$semCns} sem CNS, {$semOrdinal} sem ordinal, {$semNomeConfere} com nome que não confere com o município, {$semMunicipio} sem UF/município");

        return self::SUCCESS;
    }
}
