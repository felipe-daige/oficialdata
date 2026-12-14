<?php

namespace App\Support\Relatorios;

use App\Services\Consultas\Cartorio\RegistroPedidosCartorio;
use App\Support\Monitoramento\CalendarioForense;
use Carbon\CarbonImmutable;

/**
 * Calendário do Vigia até a escritura (spec local 2026-12-08-vigia-escritura-design.md).
 *
 * Datas de negócio em São Paulo (`relatorios.imovel.vigia`); o que vai para o banco sai em UTC, a
 * convenção dos timestamps. A matrícula da véspera depende da janela do cartório
 * ({@see RegistroPedidosCartorio::janelaDias()}): ele recusa um segundo pedido da mesma matrícula
 * enquanto o anterior está vigente.
 */
class AgendaVigia
{
    private const TZ = 'America/Sao_Paulo';

    /** Último dia útil antes da escritura, às `hora_vespera` de São Paulo, em UTC. */
    public static function vespera(CarbonImmutable $escrituraEm): CarbonImmutable
    {
        $dia = CarbonImmutable::parse($escrituraEm->format('Y-m-d'), self::TZ)->setTime(12, 0)->subDay();
        for ($i = 0; $i < 30 && ! CalendarioForense::ehDiaUtil($dia); $i++) {
            $dia = $dia->subDay();
        }

        return $dia->setTime((int) config('relatorios.imovel.vigia.hora_vespera', 7), 0)->utc();
    }

    /** A véspera cai fora da janela do cartório contada do início: dá para pedir a matrícula de novo. */
    public static function matriculaNaVespera(CarbonImmutable $inicio, CarbonImmutable $escrituraEm): bool
    {
        return self::vespera($escrituraEm)->gte($inicio->addDays(app(RegistroPedidosCartorio::class)->janelaDias()));
    }

    /** A rodada semanal depois de `$ultima`, ou `null` se ela cairia perto demais da véspera. */
    public static function proximaRodada(CarbonImmutable $ultima, CarbonImmutable $vespera): ?CarbonImmutable
    {
        $proxima = $ultima->addDays(max(1, (int) config('relatorios.imovel.vigia.intervalo_dias', 7)));

        return $proxima->addDays(max(0, (int) config('relatorios.imovel.vigia.folga_vespera_dias', 3)))->gt($vespera) ? null : $proxima->utc();
    }

    /** Base + semanais + a final: o piso do preço multiplica o custo de uma rodada por isto. */
    public static function rodadasPrevistas(CarbonImmutable $inicio, CarbonImmutable $escrituraEm): int
    {
        $vespera = self::vespera($escrituraEm);
        $total = 2;
        for ($r = self::proximaRodada($inicio, $vespera); $r !== null && $total < 100; $r = self::proximaRodada($r, $vespera)) {
            $total++;
        }

        return $total;
    }

    /** @return array{min: CarbonImmutable, max: CarbonImmutable} datas (São Paulo) aceitas para a escritura */
    public static function limites(?CarbonImmutable $hoje = null): array
    {
        $dia = ($hoje ?? CarbonImmutable::now())->setTimezone(self::TZ)->startOfDay();

        return [
            'min' => $dia->addDays((int) config('relatorios.imovel.vigia.dias_min', 3)),
            'max' => $dia->addDays((int) config('relatorios.imovel.vigia.dias_max', 60)),
        ];
    }
}
