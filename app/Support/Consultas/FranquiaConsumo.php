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
     *     especiais: array{usado:int,limite:int,dentro:bool,pct:float,livres:int,teste:bool,teto_trial:bool}|null,
     *     processos: array{usado:int,limite:?int,dentro:bool,pct:float},
     *     renova_em: ?CarbonInterface
     * }
     */
    public static function paraUsuario(?int $userId): array
    {
        return \App\Support\Monitoramento\LeituraProcessos::lembrar('franquia:'.($userId ?? 'anonimo'), fn () => self::calcularParaUsuario($userId));
    }

    /**
     * As consultas grátis do dia para o selo de consumo do Estúdio: `null` quando a conta não tem
     * limite. A mesma contagem que recusa a consulta ({@see \App\Services\PricingCatalogService::gratuitoCapStatus}).
     *
     * @return array{limite: int, livres: int}|null
     */
    public static function gratis(User $user): ?array
    {
        $cap = app(\App\Services\PricingCatalogService::class)->gratuitoCapStatus($user);

        return $cap['ilimitado'] ? null : ['limite' => $cap['limite'], 'livres' => $cap['restantes']];
    }

    /** O teto do teste pode zerar a disponibilidade antes de esgotar a quantidade. */
    public static function especiais(User $user): ?array
    {
        $c = ContadorCota::de($user, EixoFranquia::ESPECIAIS, 1, 0);
        if ($c === null) {
            return null;
        }

        return [
            'livres' => $c['restante'],
            'teste' => $c['trial'],
            'teto_trial' => $c['teto_trial'],
            'dentro' => ! $c['cheia'],
        ] + self::eixo($c['usado'], $c['limite']);
    }

    private static function calcularParaUsuario(?int $userId): array
    {
        $user = $userId === null ? null : User::find($userId);

        if ($user === null) {
            return [
                'consultas' => self::eixo(0, null) + ['diaria' => false],
                'cartorio' => self::eixo(0, null),
                'especiais' => null,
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
        $ilimitada = $ent->localizacaoIlimitada($user);
        $localizacaoDia = $ilimitada ? $ent->localizacaoTetoDia($user) : $ent->localizacaoInclusasDia($user);
        $localizacaoDiaria = $ilimitada || $localizacaoDia !== null;
        $hoje = FranquiaCota::inicioDoDia();
        // Uma soma por eixo na mesma leitura. A cota especial tem teto próprio no trial.
        $usos = $conta === null ? [] : app(FranquiaCota::class)->usadosPorEixo($conta->id, [
            EixoFranquia::CONSULTAS => $porDia !== null ? $hoje : $inicio,
            EixoFranquia::CARTORIO => $hoje,
            EixoFranquia::CERTIDOES => $inicio,
            EixoFranquia::PROTESTO_DIVIDA => $inicio,
            EixoFranquia::LOCALIZACAO => $localizacaoDiaria ? $hoje : $inicio,
            EixoFranquia::CREDITO => $inicio,
        ]);

        return [
            'consultas' => self::eixo($usos[EixoFranquia::CONSULTAS] ?? 0, $porDia ?? $ent->consultasInclusasMes($user))
                + ['diaria' => $porDia !== null],
            'especiais' => self::especiais($user),
            'cartorio' => self::eixo($usos[EixoFranquia::CARTORIO] ?? 0, $ent->cartorioInclusoDia($user) ?: null),
            'certidoes' => self::eixo($usos[EixoFranquia::CERTIDOES] ?? 0, $ent->certidoesInclusasMes($user)),
            'protesto_divida' => self::eixo($usos[EixoFranquia::PROTESTO_DIVIDA] ?? 0, $ent->protestoDividaInclusoMes($user)),
            'localizacao' => self::eixo($usos[EixoFranquia::LOCALIZACAO] ?? 0,
                $localizacaoDiaria ? $localizacaoDia : $ent->localizacaoInclusasMes($user))
                + ($localizacaoDiaria ? ['diaria' => true] : []),
            'credito' => self::eixo($usos[EixoFranquia::CREDITO] ?? 0, $ent->creditoInclusasMes($user)),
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
