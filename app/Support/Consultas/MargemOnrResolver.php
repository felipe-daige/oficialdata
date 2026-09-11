<?php

namespace App\Support\Consultas;

use App\Models\User;
use App\Services\Entitlements\EntitlementService;

/**
 * Margem % sobre repasse ONR (emolumento de cartório + custo de API), pelo tier de assinatura do
 * comprador — escada decidida em 2026-08-21 e revista em 2026-09-02: Corporativo (R$3.000/mês)
 * **0%** · Escritório (R$1.200) 10% · Equipe (R$799) 15% · demais planos 25%. O topo é repasse
 * PURO: emolumento, busca e visualização saem pelo custo da origem, e a receita vem da assinatura. Vive em `SubscriptionPlan.capabilities.margem_onr_pct`
 * (mesma mecânica de `desconto_pct`), editável em `/app/admin/planos` sem deploy.
 *
 * Fonte única para as 3 fontes de preço dinâmico do ONR (`PesquisaPreviaBensFonte`,
 * `RegistradoresMatriculaFonte`, `RegistradoresCertidaoFonte`) — nenhuma resolve o tier sozinha.
 *
 * 🔴 **Há DOIS eixos, e o canal vence o tier.** Desde 2026-09-01 a venda que entra pela API paga
 * uma margem única (`config('api.margem_onr_pct')`, 10%), qualquer que seja o plano — quem integra
 * não é consumidor final, é revendedor, e precisa de margem própria em cima da nossa. Sem esse eixo
 * o parceiro caía nos 25% do "demais" (ele costuma chegar sem assinatura), pagando MAIS que o
 * cliente Corporativo da tela — o inverso do que se quer de um canal de revenda.
 *
 * 🔴 Deliberadamente SEPARADA de `EntitlementService::descontoPercentual()`: aquele desconto nunca
 * incide em `FontePrecoDinamico` (o emolumento é repasse, descontar sairia do nosso caixa — ver
 * docblock de `descontoPercentual`). Este é outro eixo: a MARGEM que cobramos por cima do repasse,
 * que também varia por tier, mas por número próprio.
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
     * 1. **Canal.** `$alvo['canal'] = 'api'` paga `config('api.margem_onr_pct')`, sem olhar plano.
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
            // Clampado como o do tier: config é editável por env, e margem negativa venderia
            // abaixo do emolumento — prejuízo silencioso, do tipo que só aparece no fechamento.
            return max(0.0, min(100.0, (float) config('api.margem_onr_pct', 10.0)));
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
