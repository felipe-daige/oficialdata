<?php

namespace App\Services\Consultas\Cartorio;

use App\Services\Admin\ComercialParametroService;
use App\Support\Consultas\MargemOnrResolver;

/**
 * Cotação ONR e decomposição do preço. Com alvo, usa as taxas de PrecoOnr (09/10/2026).
 * Métodos percentuais sem alvo preservam a compatibilidade de cálculos legados.
 * Sem cotação não há preço: nunca estimar um emolumento para autorizar um ato pago.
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
        bool $somenteEmolumento = false,
        ?array $alvo = null,
    ): ?float {
        $emolumento = $this->cotacao->emolumento($uf, $municipio, $cartorio, $servico, $tipo);

        if ($emolumento === null) {
            return null;
        }
        if ($alvo !== null) {
            $fonte = $servico === CotacaoRiDigital::SERVICO_CERTIDAO ? 'registradores_certidao' : 'registradores_matricula';

            return \App\Support\Consultas\PrecoOnr::detalhar($fonte, $emolumento, (float) $this->comercial->valor('custo_api_repasse_cartorio', 0.48), $alvo)['total'];
        }

        return $this->aplicarMargem($emolumento, $margemPct, $somenteEmolumento);
    }

    /**
     * A fórmula, isolada para poder ser testada sem rede.
     *
     * `(emolumento + custo de API) × (1 + margem%)`. O custo de API entra ANTES da margem de
     * propósito: assim a margem percentual incide sobre o que realmente saiu do nosso caixa, e não
     * fica menor na prática do que o número configurado. Com `$somenteEmolumento`, o canal API
     * usa `emolumento × (1 + margem%) + custo_api`.
     */
    public function aplicarMargem(float $emolumento, float $margemPct = MargemOnrResolver::PADRAO_PCT, bool $somenteEmolumento = false): float
    {
        $custoApi = (float) $this->comercial->valor('custo_api_repasse_cartorio', 0.48);

        $base = $emolumento + $custoApi;

        return round($base + ($somenteEmolumento ? $emolumento : $base) * max(0.0, $margemPct) / 100, 2);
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
        bool $somenteEmolumento = false,
        ?array $alvo = null,
    ): ?array {
        $emolumento = $this->cotacao->emolumento($uf, $municipio, $cartorio, $servico, $tipo);

        if ($emolumento === null) {
            return null;
        }

        $custoApi = (float) $this->comercial->valor('custo_api_repasse_cartorio', 0.48);
        if ($alvo !== null) {
            $fonte = $servico === CotacaoRiDigital::SERVICO_CERTIDAO ? 'registradores_certidao' : 'registradores_matricula';

            return \App\Support\Consultas\PrecoOnr::detalhar($fonte, $emolumento, $custoApi, $alvo);
        }
        $base = $emolumento + $custoApi;
        $margem = round(($somenteEmolumento ? $emolumento : $base) * max(0.0, $margemPct) / 100, 2);

        return [
            // ÚNICA linha que é repasse ao cartório. O custo de API é serviço NOSSO contratado de
            // terceiro — somá-lo aqui inflaria o repasse na nota com um valor que o cartório não
            // cobrou, que é exatamente o que a pendência fiscal do handoff quer evitar.
            'emolumento' => round($emolumento, 2),
            'custo_api' => $custoApi,
            'margem' => $margem,
            'margem_pct' => $margemPct,
            'total' => $this->aplicarMargem($emolumento, $margemPct, $somenteEmolumento),
        ];
    }
}
