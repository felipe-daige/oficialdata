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
 * Idempotente: serventia que já tem CNS não é tocada.
 */
class CnsServentiasCommand extends Command
{
    protected $signature = 'onr:cns-serventias';

    protected $description = 'Preenche o CNS das serventias a partir da Pesquisa Prévia já gravada (sem rede, sem custo)';

    public function handle(): int
    {
        // chave (uf|slug|ordinal) => [cns => nº de registros]
        $medidos = [];

        BemEncontrado::query()
            ->whereIn('tipo', Bem::TIPOS_IMOVEL)
            ->whereNotNull('uf')
            ->whereNotNull('municipio')
            ->whereNotNull('detalhes')
            ->cursor()
            ->each(function (BemEncontrado $bem) use (&$medidos) {
                $registro = $bem->registro();
                $cns = trim((string) ($registro['cns'] ?? ''));
                $ordinal = $registro['cartorio_numero'] ?? null;
                $slug = CatalogoServentias::slug((string) $bem->municipio);

                if ($cns === '' || $ordinal === null || $slug === '') {
                    return;
                }

                $chave = strtoupper((string) $bem->uf).'|'.$slug.'|'.$ordinal;
                $medidos[$chave][$cns] = ($medidos[$chave][$cns] ?? 0) + 1;
            });

        $preenchidas = 0;
        $puladas = 0;
        $conflitos = 0;
        $porServentia = []; // identidade da serventia => [cns => chave] — mesmo CNS em duas serventias
        $gravar = [];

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

            $grupo = $serventias->first();
            $jaTem = $grupo->pluck('cns')->filter()->unique();

            if ($jaTem->isNotEmpty()) {
                $puladas++;
                if ($jaTem->first() !== $cns) {
                    $this->warn("{$uf} {$slug} {$ordinal}º já tem CNS {$jaTem->first()}; a pesquisa prévia diz {$cns} — mantido o armazenado");
                }

                continue;
            }

            $identidade = $serventias->keys()->first().'|'.$uf.'|'.$ordinal;
            $gravar[$cns][$identidade] = [$chave, $grupo];
        }

        foreach ($gravar as $cns => $serventias) {
            if (count($serventias) > 1) {
                $conflitos++;
                $this->warn("Conflito: o CNS {$cns} apareceu para ".count($serventias).' serventias ('
                    .implode('; ', array_map(fn ($s) => $s[0], $serventias)).') — nada gravado');

                continue;
            }

            [$chave, $grupo] = array_values($serventias)[0];
            CartorioServentia::whereIn('id', $grupo->pluck('id'))->update(['cns' => $cns]);
            $preenchidas++;
            $this->line("  {$chave}º → CNS {$cns} ({$grupo->count()} linha(s))");
        }

        $this->info("CNS preenchido em {$preenchidas} serventia(s) · {$puladas} já tinham · {$conflitos} em conflito");

        return self::SUCCESS;
    }
}
