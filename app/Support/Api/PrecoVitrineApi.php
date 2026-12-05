<?php

namespace App\Support\Api;

use App\Services\Api\Contracts\EspecificacaoApi;
use App\Support\Consultas\MargemOnrResolver;
use App\Support\Onr\PrecoPrevistoOnr;

/**
 * O par de preços que a documentação da API publica: avulso e assinante Integrador, lado a lado.
 *
 * Pedido do Felipe em 11/11/2026. Até então o cartão de cada API trazia um número só, o do
 * avulso — e, nas três APIs do registro de imóveis, esse número era emolumento + taxa somados
 * (R$ 54,20 no inteiro teor). Quem avaliava a integração lia "R$ 54" como o NOSSO preço, quando o
 * que cobramos pela requisição é a taxa; o emolumento é do cartório, varia por UF e sai no
 * orçamento.
 *
 * 🔴 **Nada aqui cobra.** É vitrine: o valor debitado continua saindo de `precificar()` e de
 * {@see \App\Support\Consultas\PrecoOnr}. O teste `PrecoVitrineApiTest` amarra os dois lados.
 *
 * O degrau "assinante" é o do plano Integrador, que é também o do piloto de 15 dias
 * (`api.piloto_contas`) — por isso o rótulo da página diz "assinante ou teste".
 */
final class PrecoVitrineApi
{
    /**
     * @return array{avulso: float, assinante: float, emolumento: bool}|null
     *                                                                       `null` = API sem preço publicado (porta fechada) ou fonte que este par não descreve
     */
    public static function de(EspecificacaoApi $spec): ?array
    {
        $chave = (string) $spec->chaveFonte();

        if ($chave === '' || ! $spec->integravel()) {
            return null;
        }

        // Cartório: o preço da requisição é a TAXA. O emolumento é dinheiro de terceiro, à parte.
        // Avulso = taxa da tela do Gratuito (Felipe, 25/11/2026); as três do ONR e a cadeia têm uma.
        $avulsoOnr = in_array($chave, \App\Support\Consultas\PrecoOnr::FONTES_COM_TAXA, true)
            ? \App\Support\Consultas\PrecoOnr::taxaAvulsaApi($chave) : null;
        $assinanteOnr = config("planos.integradores.integrador.taxas.{$chave}");

        if (is_numeric($avulsoOnr) && is_numeric($assinanteOnr)) {
            return ['avulso' => (float) $avulsoOnr, 'assinante' => (float) $assinanteOnr, 'emolumento' => true];
        }
        // Certidões por tipo do RI Digital (05/12/2026): taxa da família do cartório, nunca a faixa de consulta comum.
        if (($onr = \App\Support\Onr\PrecoPrevistoOnr::paraApi($chave)) !== null) {
            return $onr;
        }

        return self::parDaFaixa($spec, $chave, fn () => $spec->precos());
    }

    /**
     * O par que a API FECHADA teria se abrisse hoje (Felipe, 02/12/2026: card em breve ou em
     * preparação já mostra o preço). Mesma regra da aberta, mais duas travas: a faixa tem de cobrir
     * o custo declarado do provedor, e cartório só com taxa já decidida ({@see PrecoPrevistoOnr}).
     *
     * @return array{avulso: float, assinante: float, emolumento: bool, previsto: true}|null
     */
    public static function previsto(EspecificacaoApi $spec): ?array
    {
        $chave = (string) $spec->chaveFonte();

        if ($spec->integravel()) {
            return null;
        }

        // Busca nacional: sem chave de fonte, com preço próprio já definido em `api.busca_nacional`.
        if ($spec instanceof \App\Services\Api\EspecificacaoBuscaProcessualNacional) {
            return ['avulso' => (float) config('api.busca_nacional.preco_avulso'), 'assinante' => (float) config('api.busca_nacional.preco_assinante'),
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

    /**
     * @param  callable(): array<string, float|null>  $tabela
     * @return array{avulso: float, assinante: float, emolumento: false}|null
     */
    private static function parDaFaixa(EspecificacaoApi $spec, string $chave, callable $tabela): ?array
    {
        $alvo = (array) (method_exists($spec, 'alvoFixo') ? ($spec->alvoFixo() ?: []) : []);
        $alvo['canal'] = MargemOnrResolver::CANAL_API;

        try {
            $avulso = FaixaPrecoApi::precoDoDegrau($chave, false, $alvo);
            $assinante = FaixaPrecoApi::precoDoDegrau($chave, true, $alvo);
        } catch (\LogicException) {
            // Fonte fora do registro ou provider sem faixa: a página segue com o preço de tabela.
            return null;
        }

        // 🔴 Só publica o par quando o avulso calculado aqui É o que a spec já anuncia. Fonte com
        // regra de preço própria (por página, por UF) não cabe em dois números, e um par que
        // discorda do preço de tabela seria a documentação contradizendo a fatura.
        $tabela = array_filter($tabela(), fn ($p) => $p !== null);

        if ($tabela === [] || abs(min($tabela) - $avulso) > 0.004 || abs(max($tabela) - $avulso) > 0.004) {
            return null;
        }

        return ['avulso' => $avulso, 'assinante' => $assinante, 'emolumento' => false];
    }
}
