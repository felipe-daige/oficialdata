<?php

namespace App\Support\Consultas;

use App\Models\User;
use App\Services\Consultas\ConsumoInclusoService;
use App\Services\Entitlements\EntitlementService;
use Carbon\CarbonInterface;

/**
 * Leitura única das franquias do plano, para todas as telas e para a regra de cobrança
 * (D13, D16 — 2026-09-14).
 *
 * Existe pelo mesmo motivo de `App\Support\AvatarUsuario` e `App\Support\AbasConta`: o dado aparece
 * em quatro lugares (`/app/saldo`, o cabeçalho do catálogo, o orçamento antes de cobrar e o alerta
 * de 80%), e quatro cálculos divergiriam. O partial `<x-franquia-consumo>` lê daqui e só daqui.
 *
 * ⚠️ **Nenhum valor em REAIS sai deste retorno, de propósito.** A franquia é anunciada em consultas
 * e processos; um medidor em R$ na tela deixaria o cliente dividir gasto por consultas e descobrir
 * nosso custo unitário de provedor.
 */
final class FranquiaConsumo
{
    /**
     * @return array{
     *     consultas: array{usado:int,limite:?int,dentro:bool,pct:float},
     *     processos: array{usado:int,limite:?int,dentro:bool,pct:float},
     *     renova_em: ?CarbonInterface
     * }
     */
    public static function paraUsuario(?int $userId): array
    {
        $user = $userId === null ? null : User::find($userId);

        if ($user === null) {
            return ['consultas' => self::eixo(0, null), 'processos' => self::eixo(0, null), 'renova_em' => null];
        }

        $ent = app(EntitlementService::class);
        $servico = app(ConsumoInclusoService::class);
        $dono = $user->accountOwner();
        $conta = $dono->ownedAccount;
        $inicio = self::inicioDoCiclo($dono);

        return [
            'consultas' => self::eixo(
                // Sem conta não há ledger para somar — e o limite continua valendo, então o eixo
                // aparece zerado em vez de sumir da tela.
                $conta === null ? 0 : $servico->consultasUsadas($conta->id, $inicio),
                $ent->consultasInclusasMes($user),
            ),
            'processos' => self::eixo(
                $servico->processosMonitorados($dono->id),
                $ent->processosMonitoradosInclusos($user),
            ),
            'renova_em' => $inicio->copy()->addMonth(),
        ];
    }

    /** @return array{usado:int,limite:?int,dentro:bool,pct:float} */
    private static function eixo(int $usado, ?int $limite): array
    {
        return [
            'usado' => $usado,
            'limite' => $limite,
            // 🔴 Sem franquia declarada NUNCA é "dentro": ausência de capability não pode virar
            // consumo grátis por omissão. Mesma defesa de `EntitlementService::fontesInclusas()`.
            'dentro' => $limite !== null && $usado < $limite,
            'pct' => $limite === null || $limite === 0
                ? 0.0
                : round(min(100, $usado / $limite * 100), 1),
        ];
    }

    /**
     * Início do ciclo vigente — a data de RENOVAÇÃO, não o dia 1º. Sem isso quem assina dia 20
     * ganharia duas franquias em 11 dias.
     *
     * `renova_em` é a próxima renovação, então o ciclo vigente começou um mês antes dela. Sem esse
     * campo, cai em `iniciada_em` avançando de mês em mês até alcançar hoje; sem assinatura
     * nenhuma, o mês do calendário — que é irrelevante, porque plano sem assinatura não tem
     * franquia.
     */
    private static function inicioDoCiclo(User $dono): CarbonInterface
    {
        $assinatura = $dono->subscription;

        if ($assinatura?->renova_em !== null) {
            return $assinatura->renova_em->copy()->subMonth();
        }

        $inicio = $assinatura?->iniciada_em?->copy();

        if ($inicio === null) {
            return now()->startOfMonth();
        }

        while ($inicio->copy()->addMonth()->isPast()) {
            $inicio->addMonth();
        }

        return $inicio;
    }
}
