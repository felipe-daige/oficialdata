<?php

namespace App\Support\Consultas;

use App\Models\User;
use App\Services\Consultas\ConsumoInclusoService;
use App\Services\Consultas\FranquiaCota;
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
     *     certidoes: array{usado:int,limite:?int,dentro:bool,pct:float},
     *     protesto_divida: array{usado:int,limite:?int,dentro:bool,pct:float},
     *     localizacao: array{usado:int,limite:?int,dentro:bool,pct:float},
     *     credito: array{usado:int,limite:?int,dentro:bool,pct:float},
     *     processos: array{usado:int,limite:?int,dentro:bool,pct:float},
     *     renova_em: ?CarbonInterface
     * }
     */
    public static function paraUsuario(?int $userId): array
    {
        return \App\Support\Monitoramento\LeituraProcessos::lembrar('franquia:'.($userId ?? 'anonimo'), fn () => self::calcularParaUsuario($userId));
    }

    /**
     * Só o Estúdio pede este saldo. A cobrança pode esgotar o teste antes do limite de unidades.
     *
     * @return array{livres:int, limite:int, teste:bool}|null
     */
    public static function especiais(User $user): ?array
    {
        $cota = app(FranquiaCota::class);
        $limite = $cota->limite($user, EixoFranquia::ESPECIAIS);
        if ($limite === null) {
            return null;
        }

        $dono = $user->accountOwner();

        return [
            'livres' => $cota->restante($user, EixoFranquia::ESPECIAIS),
            'limite' => $limite,
            'teste' => $dono->hasActiveTrial() && \App\Support\TrialOferta::ehManual($dono->trial_source),
        ];
    }

    private static function calcularParaUsuario(?int $userId): array
    {
        $user = $userId === null ? null : User::find($userId);

        if ($user === null) {
            return [
                'consultas' => self::eixo(0, null) + ['diaria' => false],
                'cartorio' => self::eixo(0, null),
                'certidoes' => self::eixo(0, null),
                'protesto_divida' => self::eixo(0, null),
                'localizacao' => self::eixo(0, null),
                'credito' => self::eixo(0, null),
                'processos' => self::eixo(0, null),
                'renova_em' => null,
            ];
        }

        $ent = app(EntitlementService::class);
        $servico = app(ConsumoInclusoService::class);
        $dono = $user->accountOwner();
        $conta = $dono->ownedAccount;
        $inicio = self::inicioDoCiclo($dono);
        // Cota DIÁRIA (08/12/2026): o medidor conta o dia de São Paulo, o mesmo da cobrança
        // ({@see \App\Services\Consultas\FranquiaCota::janelaDiaria}).
        $porDia = $ent->consultasInclusasDia($user);
        $cota = app(\App\Services\Consultas\FranquiaCota::class);

        return [
            'consultas' => ($porDia !== null
                ? self::eixo($conta === null ? 0 : $cota->usado($conta->id, \App\Support\Consultas\EixoFranquia::CONSULTAS, \App\Services\Consultas\FranquiaCota::inicioDoDia()), $porDia)
                : self::eixo(
                    // Sem conta não há ledger para somar — e o limite continua valendo, então o eixo
                    // aparece zerado em vez de sumir da tela.
                    $conta === null ? 0 : $servico->consultasUsadas($conta->id, $inicio),
                    $ent->consultasInclusasMes($user),
                )) + ['diaria' => $porDia !== null],
            'cartorio' => self::eixo(
                $conta === null ? 0 : $cota->usado($conta->id, \App\Support\Consultas\EixoFranquia::CARTORIO, \App\Services\Consultas\FranquiaCota::inicioDoDia()),
                $ent->cartorioInclusoDia($user) ?: null,
            ),
            'certidoes' => self::eixo(
                $conta === null ? 0 : app(\App\Services\Consultas\FranquiaCota::class)->usado($conta->id, \App\Support\Consultas\EixoFranquia::CERTIDOES, $inicio),
                $ent->certidoesInclusasMes($user),
            ),
            // Cesta "Protesto e dívida ativa" (repasse de 2026-10-08).
            'protesto_divida' => self::eixo(
                $conta === null ? 0 : app(\App\Services\Consultas\FranquiaCota::class)->usado($conta->id, \App\Support\Consultas\EixoFranquia::PROTESTO_DIVIDA, $inicio),
                $ent->protestoDividaInclusoMes($user),
            ),
            // Planos investigativos (2026-10-14). No Ilimitado e nos de cota diária (08/12/2026) o
            // medidor é o DIA de São Paulo.
            'localizacao' => $ent->localizacaoIlimitada($user) || $ent->localizacaoInclusasDia($user) !== null
                ? self::eixo(
                    $conta === null ? 0 : app(\App\Services\Consultas\FranquiaCota::class)->usado($conta->id, \App\Support\Consultas\EixoFranquia::LOCALIZACAO, \App\Services\Consultas\FranquiaCota::inicioDoDia()),
                    $ent->localizacaoIlimitada($user) ? $ent->localizacaoTetoDia($user) : $ent->localizacaoInclusasDia($user),
                ) + ['diaria' => true]
                : self::eixo(
                    $conta === null ? 0 : app(\App\Services\Consultas\FranquiaCota::class)->usado($conta->id, \App\Support\Consultas\EixoFranquia::LOCALIZACAO, $inicio),
                    $ent->localizacaoInclusasMes($user),
                ),
            'credito' => self::eixo(
                $conta === null ? 0 : app(\App\Services\Consultas\FranquiaCota::class)->usado($conta->id, \App\Support\Consultas\EixoFranquia::CREDITO, $inicio),
                $ent->creditoInclusasMes($user),
            ),
            'processos' => self::eixo(
                $servico->processosMonitorados($dono->id),
                $ent->processosMonitoradosInclusos($user),
            ),
            'renova_em' => $dono->hasActiveTrial() && \App\Support\TrialOferta::ehManual($dono->trial_source)
                ? $dono->trial_expires_at : $inicio->copy()->addMonthNoOverflow(),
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
     * Movido para `App\Services\Consultas\FranquiaCota::inicioDoCiclo()` (escada 2026-10,
     * 2026-09-30) — esta função passa a delegar para lá, e não duplica a regra.
     */
    private static function inicioDoCiclo(User $dono): CarbonInterface
    {
        return \App\Services\Consultas\FranquiaCota::inicioDoCiclo($dono);
    }
}
