<?php

namespace App\Support\Api;

use App\Services\Api\Contracts\EspecificacaoApi;
use App\Services\Consultas\VolumeMensal;
use App\Support\Consultas\EixoFranquia;
use App\Support\Consultas\MargemOnrResolver;
use App\Support\Onr\PrecoPrevistoOnr;

/**
 * A ESCADA de volume que a documentação da API publica (Felipe, 07/12/2026: desconto por volume no
 * mês, no lugar do par avulso × assinante Integrador de 11/11/2026). Padrão, Volume e Atacado, com as
 * divisas do contador da fonte: atos de cartório ou chamadas das demais APIs.
 *
 * No cartório o preço da requisição é a TAXA; o emolumento é dinheiro de terceiro, à parte, e sai no
 * orçamento (o cartão do inteiro teor já anunciou R$ 54,20 somados, e quem lia achava que era o nosso).
 *
 * 🔴 **Nada aqui cobra.** É vitrine: o valor debitado continua saindo de `precificar()` e de
 * {@see \App\Support\Consultas\PrecoOnr} / {@see FaixaPrecoApi}, com as mesmas tabelas. O teste
 * `PrecoVitrineApiTest` amarra os dois lados.
 *
 * Formato: `avulso` (= Padrão, o preço de quem começa o mês) e `atacado` como atalhos, `escada` com as
 * três, `contador` (`cartorio` ou `consultas`), `divisas` e `emolumento`. `escada` nulo = preço fixo,
 * fora das faixas (busca nacional).
 */
final class PrecoVitrineApi
{
    /**
     * @return array{avulso: float, atacado: float, escada: array{padrao: float, volume: float, atacado: float}, contador: string, divisas: array{padrao: int, volume: int}, emolumento: bool}|null
     *                                                                                                                                                                                              `null` = API sem preço publicado (porta fechada) ou fonte que a escada não descreve
     */
    public static function de(EspecificacaoApi $spec): ?array
    {
        $chave = (string) $spec->chaveFonte();

        if ($chave === '' || ! $spec->integravel()) {
            return null;
        }

        // Cartório: a escada da TAXA; as três do ONR e a cadeia têm uma família própria.
        if (in_array($chave, \App\Support\Consultas\PrecoOnr::FONTES_COM_TAXA, true)) {
            return self::doCartorio($chave);
        }
        // Certidões por tipo do RI Digital (05/12/2026): taxa da família do cartório, nunca a faixa de consulta comum.
        if (($onr = PrecoPrevistoOnr::paraApi($chave)) !== null) {
            return $onr;
        }

        return self::parDaFaixa($spec, $chave, fn () => $spec->precos());
    }

    /** Escada da taxa de uma família do cartório (`PrecoOnr::FONTES_COM_TAXA`). */
    public static function doCartorio(string $familia): ?array
    {
        $escada = [];
        foreach (VolumeMensal::FAIXAS as $faixa) {
            $taxa = \App\Support\Consultas\PrecoOnr::taxaDaFaixa($familia, $faixa);
            if ($taxa === null) {
                return null;
            }
            $escada[$faixa] = $taxa;
        }

        return ['avulso' => $escada['padrao'], 'atacado' => $escada['atacado'], 'escada' => $escada, 'contador' => 'cartorio',
            'divisas' => VolumeMensal::divisas(EixoFranquia::VOLUME_CARTORIO), 'emolumento' => true];
    }

    /** @param  array{padrao: float, volume: float, atacado: float}  $escada */
    public static function daConsulta(array $escada): array
    {
        return ['avulso' => $escada['padrao'], 'atacado' => $escada['atacado'], 'escada' => $escada, 'contador' => 'consultas',
            'divisas' => VolumeMensal::divisas(EixoFranquia::VOLUME_API), 'emolumento' => false];
    }

    /**
     * A escada que a API FECHADA teria se abrisse hoje (Felipe, 02/12/2026: card em breve ou em
     * preparação já mostra o preço). Mesma regra da aberta, mais duas travas: a faixa tem de cobrir
     * o custo declarado do provedor, e cartório só com taxa já decidida ({@see PrecoPrevistoOnr}).
     */
    public static function previsto(EspecificacaoApi $spec): ?array
    {
        $chave = (string) $spec->chaveFonte();

        if ($spec->integravel()) {
            return null;
        }

        // Busca nacional: sem chave de fonte, com preço próprio e fixo em `api.busca_nacional`.
        if ($spec instanceof \App\Services\Api\EspecificacaoBuscaProcessualNacional) {
            $fixo = (float) config('api.busca_nacional.preco_avulso');

            return ['avulso' => $fixo, 'atacado' => $fixo, 'escada' => null, 'contador' => null, 'divisas' => null,
                'emolumento' => false, 'previsto' => true];
        }

        if ($chave === '') {
            return null;
        }

        if (($onr = PrecoPrevistoOnr::paraApi($chave)) !== null) {
            return [...$onr, 'previsto' => true];
        }

        try {
            if (! FaixaPrecoApi::precoCobreCusto($chave)) {
                return null;
            }
        } catch (\LogicException) {
            return null;
        }

        $par = self::parDaFaixa($spec, $chave, fn () => $spec->precos(['previsto' => true]));

        return $par === null ? null : [...$par, 'previsto' => true];
    }

    /** @param  callable(): array<string, float|null>  $tabela */
    private static function parDaFaixa(EspecificacaoApi $spec, string $chave, callable $tabela): ?array
    {
        $alvo = (array) (method_exists($spec, 'alvoFixo') ? ($spec->alvoFixo() ?: []) : []);
        $alvo['canal'] = MargemOnrResolver::CANAL_API;

        try {
            // O preço próprio da fonte só sobe: vale em todas as faixas, como na cobrança.
            $proprio = (float) config("api.precos_por_fonte.{$chave}", 0.0);
            $escada = array_map(fn (float $v) => round(max($v, $proprio), 2), FaixaPrecoApi::escada($chave, $alvo));
        } catch (\LogicException) {
            // Fonte fora do registro ou provider sem faixa: a página segue com o preço de tabela.
            return null;
        }

        // 🔴 Só publica a escada quando o Padrão calculado aqui É o que a spec já anuncia. Fonte com
        // regra de preço própria (por página, por UF) não cabe numa escada só, e uma escada que
        // discorda do preço de tabela seria a documentação contradizendo a fatura.
        $tabela = array_filter($tabela(), fn ($p) => $p !== null);

        if ($tabela === [] || abs(min($tabela) - $escada['padrao']) > 0.004 || abs(max($tabela) - $escada['padrao']) > 0.004) {
            return null;
        }

        return self::daConsulta($escada);
    }
}
