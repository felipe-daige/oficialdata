<?php

namespace App\Support\Consultas;

use App\Models\User;
use App\Services\Entitlements\EntitlementService;

/**
 * Resolver percentual compartilhado das demais fontes de repasse e compatibilidade histórica.
 * Desde 09/10/2026, Pesquisa Prévia, Visualização e Inteiro Teor usam PrecoOnr:
 * taxas fixas por produto/canal, sem desconto automático.
 * A capability margem_onr_pct continua valendo nas outras fontes, sem reajuste nesta frente.
 */
final class MargemOnrResolver
{
    /**
     * Margem quando não há usuário resolvível (vitrine sem contexto, alvo sem `user_id`) ou o plano
     * não declara `margem_onr_pct`. É a margem do "demais" — conservadora de propósito: capability
     * ausente nunca deve virar desconto por acidente.
     */
    public const PADRAO_PCT = 25.0;

    /** Valor de `$alvo['canal']` que marca a venda entrada pela API pública. */
    public const CANAL_API = 'api';

    /**
     * Margem para o alvo de uma cobrança real.
     *
     * Dois eixos, nesta ordem:
     *
     * 1. **Canal.** `$alvo['canal'] = 'api'` usa o percentual fixo de `api.margem_onr_pct`.
     *    Posto pelos dois controllers da API — o que ORÇA e o que COBRA, e os dois porque orçamento
     *    que não bate com a fatura é pior que não orçar.
     * 2. **Tier**, o caminho da tela: `$alvo['user_id']` é injetado por
     *    `CatalogoFontesAvulsas::precificar()`, o único que sabe QUEM está pagando.
     */
    public static function paraAlvo(array $alvo): float
    {
        if (isset($alvo['user_id'], $alvo['_fonte_acordo'])
            && (AcordoComercial::regra(AcordoComercial::para((int) $alvo['user_id']), $alvo['_fonte_acordo'])['modo'] === 'custo'
                || AcordoComercial::corporativoAssinado((int) $alvo['user_id']))) {
            return 0.0;
        }

        if (($alvo['canal'] ?? null) === self::CANAL_API) {
            // O servidor congela a margem no alvo para o job não recalcular após outro pedido.
            if (isset($alvo['_margem_onr_pct'])) {
                return max(0.0, min(100.0, (float) $alvo['_margem_onr_pct']));
            }

            return max(0.0, min(100.0, (float) config('api.margem_onr_pct', 20.0)));
        }

        $userId = $alvo['user_id'] ?? null;

        if (! is_numeric($userId)) {
            return self::PADRAO_PCT;
        }

        $user = User::find((int) $userId);

        if ($user === null) {
            return self::PADRAO_PCT;
        }

        return app(EntitlementService::class)->margemOnrPercentual($user);
    }
}
