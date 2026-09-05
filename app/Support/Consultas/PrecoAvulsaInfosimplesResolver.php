<?php

namespace App\Support\Consultas;

use App\Models\User;
use App\Services\Entitlements\EntitlementService;

/**
 * Preço fixo por plano das fontes avulsas InfoSimples (`CatalogoFontesAvulsas`), pelo tier de
 * assinatura do comprador — escada decidida em 2026-08-22 (SPEC_PRECO_AVULSA_INFOSIMPLES.md):
 * Corporativo R$0,40 · Escritório R$0,60 · Equipe R$0,80 · demais planos R$1,00 (piso cheio). Vive
 * em `SubscriptionPlan.capabilities.preco_avulsa_infosimples`, editável em `/app/admin/planos` sem
 * deploy. Mirror de `MargemOnrResolver` (mesmo padrão para o ONR).
 *
 * 🔴 Deliberadamente SEPARADO de `EntitlementService::descontoPercentual()`: para esta categoria de
 * fonte o preço fixo do plano SUBSTITUI o desconto percentual, não soma com ele — ver docblock de
 * `CatalogoFontesAvulsas::precoDe()`/`precificar()`. Não se aplica a fonte de repasse
 * (`FontePrecoDinamico`) nem às exceções de `config('advocacia.preco_plano_excecoes')` — quem
 * decide a elegibilidade é `CatalogoFontesAvulsas::elegivelPrecoFixoPlano()`, não este resolver.
 */
final class PrecoAvulsaInfosimplesResolver
{
    /**
     * Preço quando não há usuário resolvível (`$userId` nulo ou inexistente) ou o plano não declara
     * `preco_avulsa_infosimples`. É o preço CHEIO — capability ausente nunca deve virar desconto por
     * acidente (mesma lógica defensiva do `MargemOnrResolver::PADRAO_PCT`).
     */
    public const PADRAO = 1.00;

    public static function paraUsuario(?int $userId): float
    {
        if ($userId === null) {
            return self::PADRAO;
        }

        $user = User::find($userId);

        if ($user === null) {
            return self::PADRAO;
        }

        return app(EntitlementService::class)->precoAvulsaInfosimples($user);
    }
}
