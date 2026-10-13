<?php

namespace App\Services\Consultas;

use App\Models\Account;
use App\Models\FranquiaConsumoRegistro;
use App\Models\User;
use App\Services\Entitlements\EntitlementService;
use App\Support\Consultas\EixoFranquia;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Cota mensal do plano: quanto sobra e quais células de um lote ela cobre (escada 2026-10).
 *
 * `alocar()` só DECIDE; `reservar()` grava e precisa rodar na mesma transação do débito do lote,
 * com a conta travada — dois lotes simultâneos não podem gastar a mesma última unidade.
 */
class FranquiaCota
{
    public function __construct(private readonly EntitlementService $ent) {}

    public function limite(User $user, string $eixo): ?int
    {
        return match ($eixo) {
            EixoFranquia::CONSULTAS => $this->ent->consultasInclusasMes($user),
            EixoFranquia::CERTIDOES => $this->ent->certidoesInclusasMes($user),
            EixoFranquia::PROTESTO_DIVIDA => $this->ent->protestoDividaInclusoMes($user),
            default => null,
        };
    }

    public function usado(int $accountId, string $eixo, CarbonInterface $desde): int
    {
        return (int) FranquiaConsumoRegistro::query()
            ->where('account_id', $accountId)
            ->where('eixo', $eixo)
            ->whereNull('estornado_em')
            ->where('created_at', '>=', $desde)
            ->sum('unidades');
    }

    /**
     * @param  list<array{alvo:string, fonte:string}>  $celulas  em ordem de prioridade
     * @return array<string, bool> `"{alvo}|{fonte}" => coberta`
     */
    public function alocar(User $user, array $celulas): array
    {
        $dono = $user->accountOwner();
        $conta = $dono->ownedAccount;
        $inicio = self::inicioDoCiclo($dono);

        $restante = [];
        foreach (EixoFranquia::TODOS as $eixo) {
            $limite = $this->limite($user, $eixo);
            $restante[$eixo] = $limite === null || $conta === null
                ? 0
                : max(0, $limite - $this->usado($conta->id, $eixo, $inicio));
        }

        $ordinarias = \App\Support\Planos\EscadaPlanos::ativa($user);
        $resultado = [];
        foreach ($celulas as $celula) {
            $eixo = EixoFranquia::de($celula['fonte'], $ordinarias);
            $unidades = EixoFranquia::unidades($celula['fonte'], $ordinarias);
            $cabe = $eixo !== null && $restante[$eixo] >= $unidades;

            if ($cabe) {
                $restante[$eixo] -= $unidades;
            }

            $resultado[$celula['alvo'].'|'.$celula['fonte']] = $cabe;
        }

        return $resultado;
    }

    /** @param  list<array{alvo:string, fonte:string}>  $cobertas */
    public function reservar(User $user, int $loteId, array $cobertas): int
    {
        $conta = $user->accountOwner()->ownedAccount;
        if ($conta === null || $cobertas === []) {
            return 0;
        }

        return DB::transaction(function () use ($user, $conta, $loteId, $cobertas) {
            Account::whereKey($conta->id)->lockForUpdate()->first();

            // Reconfere SOB a trava: `alocar()` rodou antes, sem lock, e outro lote pode ter
            // gastado as últimas unidades no meio. O ledger nunca passa do limite; a célula que
            // perdeu a corrida já saiu a R$ 0 no preço (vazamento limitado, aceito — ver plano).
            $inicio = self::inicioDoCiclo($user->accountOwner());
            $restante = [];
            foreach (EixoFranquia::TODOS as $eixo) {
                $limite = $this->limite($user, $eixo);
                $restante[$eixo] = $limite === null ? 0 : max(0, $limite - $this->usado($conta->id, $eixo, $inicio));
            }

            $ordinarias = \App\Support\Planos\EscadaPlanos::ativa($user);
            $gravadas = 0;
            foreach ($cobertas as $celula) {
                $eixo = EixoFranquia::de($celula['fonte'], $ordinarias);
                $unidades = EixoFranquia::unidades($celula['fonte'], $ordinarias);
                if ($eixo === null || $restante[$eixo] < $unidades) {
                    continue;
                }
                $restante[$eixo] -= $unidades;
                $gravadas++;

                FranquiaConsumoRegistro::create([
                    'account_id' => $conta->id,
                    'eixo' => EixoFranquia::de($celula['fonte'], $ordinarias),
                    'unidades' => EixoFranquia::unidades($celula['fonte'], $ordinarias),
                    'fonte_chave' => $celula['fonte'],
                    'alvo_chave' => $celula['alvo'],
                    'consulta_lote_id' => $loteId ?: null,
                    'created_at' => now(),
                ]);
            }

            return $gravadas;
        });
    }

    /**
     * Início do ciclo vigente — ancorado no dia da RENOVAÇÃO, não no dia 1º (movido de
     * `FranquiaConsumo::inicioDoCiclo`, que passa a delegar para cá).
     */
    public static function inicioDoCiclo(User $dono): CarbonInterface
    {
        if ($dono->hasActiveTrial() && $dono->trial_source === 'trial_empresarial_admin') {
            return $dono->trial_started_at->copy();
        }
        $assinatura = $dono->subscription;

        // 🔴 `renova_em` é ÂNCORA (o dia do mês), não "fim do ciclo de um mês" (fix #3,
        // 2026-09-30): a anual grava `renova_em = +1 ano`, e `renova_em - 1 mês` punha o início
        // 11 meses à frente — `usado()` dava 0 para sempre, cota ilimitada. E um `renova_em` que
        // ficou no passado congelava o ciclo, acumulando uso de vários meses num só. Daqui, o
        // início é sempre o mês inteiro mais recente contado da âncora: ≤ agora < início + 1 mês.
        $ancora = ($assinatura?->renova_em ?? $assinatura?->iniciada_em)?->copy();

        if ($ancora === null) {
            return now()->startOfMonth();
        }

        $agora = now();
        // NoOverflow: âncora no dia 31 vira dia 28/30 nos meses curtos, sem pular para o seguinte.
        $mes = fn (int $k) => $ancora->copy()->addMonthsNoOverflow($k);

        $k = 0;
        while ($mes($k)->gt($agora)) {
            $k--;
        }
        while ($mes($k + 1)->lte($agora)) {
            $k++;
        }

        return $mes($k);
    }
}
