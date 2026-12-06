<?php

namespace App\Services\Api;

use App\Models\Account;

final class ContaFicha
{
    private static function ids(): array
    {
        return array_intersect(
            config('api.relatorios.contas', []),
            config('api.relatorios.isentas', []),
            config('api.relatorios.marca_ficha', []),
        );
    }

    public static function parceira(?Account $conta): bool
    {
        return $conta !== null && in_array((int) $conta->id, self::ids(), true);
    }

    public static function doTitular(?int $userId): bool
    {
        $ids = self::ids();

        return $userId !== null && $ids !== []
            && Account::whereKey($ids)->where('owner_user_id', $userId)->exists();
    }
}
