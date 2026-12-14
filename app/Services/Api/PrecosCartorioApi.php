<?php

namespace App\Services\Api;

use App\Services\Consultas\Cartorio\EmolumentosOnr;
use App\Services\Consultas\VolumeMensal;
use App\Support\Consultas\EixoFranquia;
use App\Support\Consultas\PrecoOnr;
use App\Support\DataBr;
use App\Support\Onr\PrecoPrevistoOnr;

/**
 * Preços do registro de imóveis na API, lidos pelo Guia das APIs ({@see GuiaApisPdf}) e pela página de
 * preços: a escada de volume por família (com o Escritório ao lado) e o "desde" por UF de cada documento. Nasceu dentro da proposta da
 * API em PDF (14/10/2026), que saiu em 28/11/2026 quando o guia virou a Parte 2 da proposta comercial
 * canônica; os planos agora são da `Comercial\PropostaComercialPdf`.
 *
 * 🔴 Nenhum número digitado: taxas de `PrecoOnr`/`planos.integradores`, emolumentos medidos de
 * `EmolumentosOnr`, mensalidade do Escritório do banco.
 */
final class PrecosCartorioApi
{
    /**
     * A escada de volume do cartório por família (Felipe, 07/12/2026), com o Escritório ao lado: a
     * tabela que guia, PDF e página de preços publicam. Substitui o comparativo com o Integrador.
     *
     * @return array{divisas: array{padrao: int, volume: int}, linhas: list<array{chave: string, nome: string, padrao: float, volume: float, atacado: float, escritorio: float}>}
     */
    public const NOMES_FAMILIA = [
        'pesquisa_previa_bens' => 'Pesquisa Prévia',
        'registradores_matricula' => 'Visualização de Matrícula',
        'registradores_certidao' => 'Certidão de Inteiro Teor',
        PrecoOnr::CADEIA => 'Cadeia Dominial',
    ];

    public function escadaCartorio(): array
    {
        $linhas = [];
        foreach (self::NOMES_FAMILIA as $chave => $nome) {
            $linhas[] = [
                'chave' => $chave,
                'nome' => $nome,
                'padrao' => (float) PrecoOnr::taxaDaFaixa($chave, 'padrao'),
                'volume' => (float) PrecoOnr::taxaDaFaixa($chave, 'volume'),
                'atacado' => (float) PrecoOnr::taxaDaFaixa($chave, 'atacado'),
                'escritorio' => (float) config("planos.onr.taxas_por_degrau.escritorio.{$chave}", 0),
            ];
        }

        return ['divisas' => VolumeMensal::divisas(EixoFranquia::VOLUME_CARTORIO), 'linhas' => $linhas];
    }

    /**
     * As três linhas públicas da taxa de cartório, por tipo de serviço (Felipe, 08/12/2026): as 22
     * APIs do ONR têm só três escadas. Cada linha diz quais APIs abertas segue, pela família que
     * cobra ({@see PrecoPrevistoOnr::familiaDe}). Fonte única do guia em PDF, da página
     * `/precos-por-volume`, do guia web e da tabela de preços em PDF.
     */
    public const TIPOS = [
        'pesquisas' => ['nome' => 'Pesquisas e visualização', 'familias' => ['pesquisa_previa_bens', 'registradores_matricula']],
        'certidoes' => ['nome' => 'Certidões', 'familias' => ['registradores_certidao']],
        'cadeia' => ['nome' => 'Cadeia dominial e protocolo', 'familias' => [PrecoOnr::CADEIA]],
    ];

    /**
     * @return array{divisas: array{padrao: int, volume: int}, linhas: list<array{chave: string, nome: string, padrao: float, volume: float, atacado: float, slugs: list<string>, resumo: string}>}
     */
    public function linhasPorTipo(): array
    {
        $porFamilia = [];
        foreach (app(CatalogoApisProprias::class)->publicas() as $spec) {
            $chave = (string) $spec->chaveFonte();
            $familia = $spec->integravel() ? PrecoPrevistoOnr::familiaDe($chave) : null;
            if ($familia !== null) {
                $porFamilia[$familia][] = ['slug' => $spec->slug(), 'nome' => $spec->nome(), 'por_tipo' => PrecoPrevistoOnr::ehCertidaoPorTipo($chave)];
            }
        }

        $escada = fn (string $f): array => array_map(fn ($faixa) => (float) PrecoOnr::taxaDaFaixa($f, $faixa), ['padrao' => 'padrao', 'volume' => 'volume', 'atacado' => 'atacado']);
        $linhas = [];
        foreach (self::TIPOS as $chave => $tipo) {
            // Família com preço diferente das irmãs vira linha própria: a tabela nunca esconde preço.
            $grupos = count(array_unique(array_map(fn ($f) => serialize($escada($f)), $tipo['familias']))) === 1
                ? [[$chave, $tipo['nome'], $tipo['familias']]]
                : array_map(fn ($f) => [$f, self::NOMES_FAMILIA[$f], [$f]], $tipo['familias']);
            foreach ($grupos as [$id, $nome, $familias]) {
                $apis = array_merge(...array_map(fn ($f) => $porFamilia[$f] ?? [], $familias));
                $nomes = array_column(array_filter($apis, fn ($a) => ! $a['por_tipo']), 'nome');
                $porTipo = count(array_filter($apis, fn ($a) => $a['por_tipo']));
                if ($porTipo > 0) {
                    $nomes[] = $porTipo.($porTipo === 1 ? ' certidão por tipo' : ' certidões por tipo');
                }
                $linhas[] = ['chave' => $id, 'nome' => $nome] + $escada($familias[0])
                    + ['slugs' => array_column($apis, 'slug'), 'resumo' => self::juntar($nomes)];
            }
        }

        return ['divisas' => VolumeMensal::divisas(EixoFranquia::VOLUME_CARTORIO), 'linhas' => $linhas];
    }

    /** "A, B e C". */
    private static function juntar(array $nomes): string
    {
        $ultimo = array_pop($nomes);

        return $nomes === [] ? (string) $ultimo : implode(', ', $nomes).' e '.$ultimo;
    }

    /** Taxa total no mês para N atos de uma família, marginal pela escada. */
    public function totalNoMes(string $chave, int $atos): float
    {
        $linha = collect($this->escadaCartorio()['linhas'])->firstWhere('chave', $chave);

        return VolumeMensal::totalNoMes(EixoFranquia::VOLUME_CARTORIO, ['padrao' => $linha['padrao'], 'volume' => $linha['volume'], 'atacado' => $linha['atacado']], $atos);
    }

    /**
     * Visualização e inteiro teor: mínimo e máximo de emolumento medidos por UF e o preço "desde"
     * com a taxa da API — a mesma conta de `DocsController::precosPdf`.
     *
     * @return list<array{nome: string, slug: string, chave: string, medidoAte: ?string, referencias: array<string, array{minimo: ?float, maximo: ?float, desde: ?float}>}>
     */
    public function documentosOnr(float $execucao): array
    {
        $ufs = EmolumentosOnr::ufs();
        $datas = array_filter(array_column($ufs, 'medido_em'));
        $out = [];

        foreach ([
            'visualizacao' => ['Visualização de Matrícula', 'visualizacao-matricula', 'registradores_matricula'],
            'certidao' => ['Certidão de Inteiro Teor', 'certidao-inteiro-teor', 'registradores_certidao'],
        ] as $servico => [$nome, $slug, $chave]) {
            $referencias = [];
            foreach ($ufs as $uf => $dados) {
                $valores = array_filter(array_column($dados['municipios'] ?? [], $servico), fn ($v) => is_numeric($v) && $v > 0);
                $minimo = $valores === [] ? null : (float) min($valores);
                $referencias[$uf] = [
                    'minimo' => $minimo,
                    'maximo' => $valores === [] ? null : (float) max($valores),
                    'desde' => $minimo === null ? null : PrecoOnr::detalhar($chave, $minimo, $execucao, ['canal' => 'api'])['total'],
                ];
            }
            ksort($referencias);

            $out[] = [
                'nome' => $nome,
                'slug' => $slug,
                'chave' => $chave,
                'medidoAte' => $datas === [] ? null : DataBr::formatar(max($datas)),
                'referencias' => $referencias,
            ];
        }

        return $out;
    }
}
