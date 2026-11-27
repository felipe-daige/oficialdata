<?php

namespace App\Support\Api;

use App\Services\Api\CatalogoApisProprias;
use App\Services\Api\Contracts\EspecificacaoApi;
use App\Support\Consultas\MargemOnrResolver;
use App\Support\Consultas\PrecoOnr;

/**
 * As APIs ABERTAS agrupadas como a documentação as mostra (`CategoriaApi::secoes`), com o par de
 * preço de cada uma. Fonte única do Guia das APIs (`GuiaApisPdf`) e do resumo da proposta
 * (`PropostaApiPdf`): uma API aberta amanhã entra nos dois sem ninguém escrever lista.
 *
 * Preço: o par avulso × Integrador da vitrine (`PrecoVitrineApi::de`). Quando a vitrine não
 * publica par (cadeia dominial, que é orçada pelo cartório), cai na taxa de cartório quando há
 * uma, senão no menor preço de tabela da spec, marcado "a partir de".
 */
final class CatalogoGuiaApis
{
    /**
     * @return array<string, array{label: string, apis: list<array{slug: string, nome: string, avulso: ?float, assinante: ?float, emolumento: bool, a_partir: bool, beta: bool}>}>
     */
    public static function secoes(): array
    {
        $abertas = [];
        foreach (app(CatalogoApisProprias::class)->publicas() as $spec) {
            if ($spec->integravel()) {
                $abertas[$spec->slug()] = $spec;
            }
        }

        $out = [];
        foreach (CategoriaApi::secoes($abertas) as $chave => $secao) {
            $apis = array_values(array_map(self::linha(...), $secao['specs']));
            $out[$chave] = ['label' => (string) $secao['label'], 'apis' => $apis];
        }

        return $out;
    }

    /**
     * Quantas APIs custam cada par de preço, do mais comum ao mais raro (cartório à parte).
     *
     * @param  array<string, array{label: string, apis: list<array<string, mixed>>}>  $secoes
     * @return list<array{avulso: float, assinante: float, total: int, nomes: list<string>}>
     */
    public static function faixas(array $secoes): array
    {
        $faixas = [];
        foreach ($secoes as $secao) {
            foreach ($secao['apis'] as $api) {
                if ($api['emolumento'] || $api['avulso'] === null || $api['assinante'] === null || $api['a_partir']) {
                    continue;
                }
                $chave = number_format($api['avulso'], 2, '.', '').'|'.number_format((float) $api['assinante'], 2, '.', '');
                $faixas[$chave] ??= ['avulso' => $api['avulso'], 'assinante' => (float) $api['assinante'], 'total' => 0, 'nomes' => []];
                $faixas[$chave]['total']++;
                $faixas[$chave]['nomes'][] = $api['nome'];
            }
        }
        usort($faixas, fn ($a, $b) => $b['total'] <=> $a['total']);

        return $faixas;
    }

    /** @return array{slug: string, nome: string, avulso: ?float, assinante: ?float, emolumento: bool, a_partir: bool, beta: bool} */
    private static function linha(EspecificacaoApi $spec): array
    {
        $par = PrecoVitrineApi::de($spec);
        $chave = (string) $spec->chaveFonte();
        $base = [
            'slug' => $spec->slug(),
            'nome' => $spec->nome(),
            'beta' => $spec->estado() === 'beta',
        ];

        if ($par !== null) {
            return $base + ['avulso' => $par['avulso'], 'assinante' => $par['assinante'], 'emolumento' => $par['emolumento'], 'a_partir' => false];
        }

        // Cadeia dominial: sem par na vitrine, mas com a taxa da certidão por `PrecoOnr`.
        if (in_array($chave, PrecoOnr::FONTES_COM_TAXA, true)) {
            $integrador = config("planos.integradores.integrador.taxas.{$chave}")
                ?? config('planos.integradores.integrador.taxas.registradores_certidao');

            return $base + [
                'avulso' => PrecoOnr::taxaAvulsaApi($chave) ?: PrecoOnr::taxaAvulsaApi('registradores_certidao'),
                'assinante' => is_numeric($integrador) ? (float) $integrador : null,
                'emolumento' => true,
                'a_partir' => false,
            ];
        }

        // Preço por UF (CND estadual unificada): "desde", nos dois degraus, pelo mesmo cálculo da
        // fatura (`FaixaPrecoApi`) em cada UF que a spec publica.
        $tabela = array_filter($spec->precos(), fn ($p) => is_numeric($p) && $p > 0);
        $assinantes = [];
        foreach (array_keys($tabela) as $uf) {
            try {
                $assinantes[] = FaixaPrecoApi::precoDoDegrau($chave, true, ['uf' => $uf, 'canal' => MargemOnrResolver::CANAL_API]);
            } catch (\LogicException) {
                // UF sem faixa: fica de fora do "desde".
            }
        }

        return $base + [
            'avulso' => $tabela === [] ? null : (float) min($tabela),
            'assinante' => $assinantes === [] ? null : (float) min($assinantes),
            'emolumento' => false,
            'a_partir' => $tabela !== [] && min($tabela) !== max($tabela),
        ];
    }
}
