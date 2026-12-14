<?php

namespace App\Support\Ficha;

use App\Services\Ficha\AdminPedidosFicha;
use Carbon\CarbonImmutable;

final class PeriodoAdminFicha
{
    /** @return array{CarbonImmutable, CarbonImmutable} Intervalo local com fim exclusivo. */
    public static function janela(string $periodo): array
    {
        $hoje = CarbonImmutable::today(AdminPedidosFicha::FUSO);
        $inicio = match ($periodo) {
            'hoje' => $hoje,
            '7' => $hoje->subDays(6),
            'mes' => $hoje->startOfMonth(),
            'mes-passado' => $hoje->startOfMonth()->subMonth(),
            default => $hoje->subDays(29),
        };

        return [$inicio, $periodo === 'mes-passado' ? $hoje->startOfMonth() : $hoje->addDay()];
    }
}
