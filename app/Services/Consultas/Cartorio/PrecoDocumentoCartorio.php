<?php

namespace App\Services\Consultas\Cartorio;

use App\Services\Admin\ComercialParametroService;
use App\Support\Consultas\MargemOnrResolver;

/**
 * Preço de venda de documento de cartório: **(emolumento cotado + custo de API) × (1 + margem%)**.
 *
 * Até 2026-08-21 a margem era fixa em reais (R$ 20, igual pra visualização e certidão — decisão do
 * sócio em 2026-08-11). Virou **percentual por tier de assinatura** (`margem_onr_pct`,
 * `MargemOnrResolver`) porque o R$ 20 fixo era caro demais no piso (BH: R$ 31 sobre R$ 9,79 de
 * emolumento, 3,2×) e o cliente do plano de R$ 3.000/mês não tinha razão pra pagar a mesma margem
 * em reais que o plano gratuito. O custo de API continua embutido ANTES da margem — ela incide
 * sobre `emolumento + custo_api`, nunca só sobre o emolumento sozinho.
 *
 * 🔴 **Sem cotação não há preço.** `precoDe()` devolve null e quem chama deixa a fonte indisponível.
 * Chutar um valor faria protocolar um pedido cujo emolumento sai do NOSSO saldo sem ninguém ter
 * conferido quanto é — e não existe estorno depois do ato registral.
 */
class PrecoDocumentoCartorio
{
    public function __construct(
        private CotacaoRiDigital $cotacao,
        private ComercialParametroService $comercial,
    ) {}

    /**
     * Preço final ao cliente, em reais. `null` quando o cartório não pôde ser cotado.
     *
     * `$margemPct` é a margem do TIER de quem compra (`MargemOnrResolver::paraAlvo()`); default é o
     * piso conservador (`MargemOnrResolver::PADRAO_PCT`) para chamada sem contexto de usuário.
     */
    public function precoDe(
        string $uf,
        string $municipio,
        int $cartorio,
        string $servico = CotacaoRiDigital::SERVICO_VISUALIZACAO,
        ?string $tipo = null,
        float $margemPct = MargemOnrResolver::PADRAO_PCT,
    ): ?float {
        $emolumento = $this->cotacao->emolumento($uf, $municipio, $cartorio, $servico, $tipo);

        return $emolumento === null ? null : $this->aplicarMargem($emolumento, $margemPct);
    }

    /**
     * A fórmula, isolada para poder ser testada sem rede.
     *
     * `(emolumento + custo de API) × (1 + margem%)`. O custo de API entra ANTES da margem de
     * propósito: assim a margem percentual incide sobre o que realmente saiu do nosso caixa, e não
     * fica menor na prática do que o número configurado.
     */
    public function aplicarMargem(float $emolumento, float $margemPct = MargemOnrResolver::PADRAO_PCT): float
    {
        $custoApi = (float) $this->comercial->valor('custo_api_repasse_cartorio', 0.48);

        $base = $emolumento + $custoApi;

        return round($base * (1 + max(0.0, $margemPct) / 100), 2);
    }

    /**
     * Quebra do preço para exibir ao cliente e para a nota: o emolumento é REPASSE ao cartório e
     * precisa aparecer separado da nossa taxa de serviço (pendência fiscal do handoff).
     *
     * @return array{emolumento:float,custo_api:float,margem:float,margem_pct:float,total:float}|null
     */
    public function detalharPreco(
        string $uf,
        string $municipio,
        int $cartorio,
        string $servico = CotacaoRiDigital::SERVICO_VISUALIZACAO,
        ?string $tipo = null,
        float $margemPct = MargemOnrResolver::PADRAO_PCT,
    ): ?array {
        $emolumento = $this->cotacao->emolumento($uf, $municipio, $cartorio, $servico, $tipo);

        if ($emolumento === null) {
            return null;
        }

        $custoApi = (float) $this->comercial->valor('custo_api_repasse_cartorio', 0.48);
        $base = $emolumento + $custoApi;
        $margem = round($base * max(0.0, $margemPct) / 100, 2);

        return [
            // ÚNICA linha que é repasse ao cartório. O custo de API é serviço NOSSO contratado de
            // terceiro — somá-lo aqui inflaria o repasse na nota com um valor que o cartório não
            // cobrou, que é exatamente o que a pendência fiscal do handoff quer evitar.
            'emolumento' => round($emolumento, 2),
            'custo_api' => $custoApi,
            'margem' => $margem,
            'margem_pct' => $margemPct,
            'total' => $this->aplicarMargem($emolumento, $margemPct),
        ];
    }
}
