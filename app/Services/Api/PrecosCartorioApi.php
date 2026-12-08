<?php

namespace App\Services\Api;

use App\Services\Consultas\Cartorio\EmolumentosOnr;
use App\Services\Consultas\VolumeMensal;
use App\Support\Consultas\EixoFranquia;
use App\Support\Consultas\PrecoOnr;
use App\Support\DataBr;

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
    public function escadaCartorio(): array
    {
        $nomes = [
            'pesquisa_previa_bens' => 'Pesquisa Prévia',
            'registradores_matricula' => 'Visualização de Matrícula',
            'registradores_certidao' => 'Certidão de Inteiro Teor',
            PrecoOnr::CADEIA => 'Cadeia Dominial',
        ];

        $linhas = [];
        foreach ($nomes as $chave => $nome) {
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
