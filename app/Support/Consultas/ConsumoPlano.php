<?php

namespace App\Support\Consultas;

use App\Models\User;
use App\Services\Entitlements\EntitlementService;

final class ConsumoPlano
{
    public static function gratuito(User|int|null $user): bool
    {
        $user = is_int($user) ? User::find($user) : $user;

        return $user !== null && app(EntitlementService::class)->consumoGratuito($user);
    }

    public static function valor(User|int|null $user, float $valor): float
    {
        return self::gratuito($user) ? 0.0 : round($valor, 2);
    }
}
