<?php

namespace App\Support\Planos;

use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\Entitlements\EntitlementService;
use App\Support\Consultas\AcordoComercial;

/**
 * Nome do plano exibido na topbar e na sidebar.
 *
 * Segue a mesma precedência de `EntitlementService::planFor()`: acordo personalizado vigente vence
 * o trial. Ler só `hasActiveTrial()` mostrava "Trial" para a conta cujo acordo é que valia
 * (Brasil Salomão, 2026-10-14) — o nome dizia uma coisa e as cotas, outra.
 */
final class NomePlano
{
    public static function de(User $user, ?SubscriptionPlan $plano = null): string
    {
        $dono = $user->accountOwner();
        if (self::emTrial($dono)) {
            return 'Trial';
        }

        return ($plano ?? app(EntitlementService::class)->planFor($dono))->nome ?: 'Gratuito';
    }

    public static function emTrial(User $user): bool
    {
        $dono = $user->accountOwner();

        return $dono->hasActiveTrial() && AcordoComercial::para($dono) === null;
    }
}
