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
            EixoFranquia::LOCALIZACAO => $this->ent->localizacaoInclusasMes($user),
            EixoFranquia::CREDITO => $this->ent->creditoInclusasMes($user),
            default => null,
        };
    }

    /** Unidades livres agora. Localização ilimitada = o que sobra do teto do DIA (São Paulo). */
    public function restante(User $user, string $eixo): int
    {
        $conta = $user->accountOwner()->ownedAccount;
        if ($conta === null) {
            return 0;
        }
        if ($eixo === EixoFranquia::LOCALIZACAO && $this->ent->localizacaoIlimitada($user)) {
            $teto = (int) ($this->ent->localizacaoTetoDia($user) ?? 0);

            return max(0, $teto - $this->usado($conta->id, $eixo, self::inicioDoDia()));
        }
        $limite = $this->limite($user, $eixo);

        return $limite === null ? 0 : max(0, $limite - $this->usado($conta->id, $eixo, self::inicioDoCiclo($user->accountOwner())));
    }

    /** Fotografia para orçamento; não aloca nem reserva unidades. */
    public function situacao(User $user, string $fonte): array
    {
        [$ordinarias, $investigativo, $cartorio] = $this->modos($user);
        $eixo = EixoFranquia::de($fonte, $ordinarias, $investigativo, $cartorio);
        $unidades = EixoFranquia::unidades($fonte, $ordinarias, $investigativo);
        $limite = $eixo === null ? null : $this->limite($user, $eixo);
        $restante = $eixo === null ? null : $this->restante($user, $eixo);
        $ilimitada = $eixo === EixoFranquia::LOCALIZACAO && $this->ent->localizacaoIlimitada($user);
        $owner = $user->accountOwner();
        $trial = $owner->hasActiveTrial() && $owner->trial_source === 'trial_empresarial_admin'
            && ! ($owner->subscription?->vigente() && $owner->subscription?->plan?->codigo === \App\Models\SubscriptionPlan::CODIGO_PERSONALIZADO);

        return [
            'status' => match (true) {
                $eixo === null => 'fonte_fora_da_cota',
                ! $ilimitada && ($limite === null || $limite <= 0) => 'plano_sem_cota',
                $restante === 0 => 'esgotada',
                $restante < $unidades => 'insuficiente',
                default => 'disponivel',
            },
            'eixo' => $eixo,
            'limite' => $limite,
            'restante' => $restante,
            'unidades_necessarias' => $unidades,
            'origem' => $trial ? 'trial' : 'plano',
        ];
    }

    /** O Ilimitado bateu o uso justo do dia? Falso para qualquer outro plano. */
    public function usoJustoEsgotado(User $user): bool
    {
        return $this->ent->localizacaoIlimitada($user) && $this->restante($user, EixoFranquia::LOCALIZACAO) === 0;
    }

    /** Meia-noite de HOJE em São Paulo, em UTC — o ledger grava `now()` do Laravel (UTC). */
    public static function inicioDoDia(): CarbonInterface
    {
        return now('America/Sao_Paulo')->startOfDay()->utc();
    }

    /**
     * Reserva UMA célula fora de lote (tela de investigação). Devolve o id da linha do ledger para
     * o estorno, ou `null` quando a célula não cabe em cota nenhuma.
     */
    public function reservarUma(User $user, string $fonte, string $alvo, ?int $loteId = null): ?int
    {
        $conta = $user->accountOwner()->ownedAccount;
        if ($conta === null) {
            return null;
        }

        return DB::transaction(function () use ($user, $conta, $fonte, $alvo, $loteId) {
            Account::whereKey($conta->id)->lockForUpdate()->first();
            [$ordinarias, $investigativo, $cartorio] = $this->modos($user);
            $eixo = EixoFranquia::de($fonte, $ordinarias, $investigativo, $cartorio);
            $unidades = EixoFranquia::unidades($fonte, $ordinarias, $investigativo);
            if ($eixo === null || $this->restante($user, $eixo) < $unidades) {
                return null;
            }

            return FranquiaConsumoRegistro::create([
                'account_id' => $conta->id, 'eixo' => $eixo, 'unidades' => $unidades,
                'fonte_chave' => $fonte, 'alvo_chave' => mb_substr($alvo, 0, 120),
                'consulta_lote_id' => $loteId, 'created_at' => now(),
            ])->id;
        });
    }

    public function estornarRegistro(?int $id): void
    {
        if ($id !== null) {
            FranquiaConsumoRegistro::whereKey($id)->whereNull('estornado_em')->update(['estornado_em' => now()]);
        }
    }

    /** @return array{0: bool, 1: bool} [escada ordinária, investigativo] */
    private function modos(User $user): array
    {
        return [
            \App\Support\Planos\EscadaPlanos::ativa($user),
            \App\Support\Planos\EscadaPlanos::investigativo($user),
            \App\Support\Planos\EscadaPlanos::cartorioNaCota(\App\Support\Planos\EscadaPlanos::caps($user)),
        ];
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
        $restante = [];
        foreach (EixoFranquia::TODOS as $eixo) {
            $restante[$eixo] = $this->restante($user, $eixo);
        }

        [$ordinarias, $investigativo, $cartorio] = $this->modos($user);
        $resultado = [];
        foreach ($celulas as $celula) {
            $eixo = EixoFranquia::de($celula['fonte'], $ordinarias, $investigativo, $cartorio);
            $unidades = EixoFranquia::unidades($celula['fonte'], $ordinarias, $investigativo);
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
            $restante = [];
            foreach (EixoFranquia::TODOS as $eixo) {
                $restante[$eixo] = $this->restante($user, $eixo);
            }

            [$ordinarias, $investigativo, $cartorio] = $this->modos($user);
            $gravadas = 0;
            foreach ($cobertas as $celula) {
                $eixo = EixoFranquia::de($celula['fonte'], $ordinarias, $investigativo, $cartorio);
                $unidades = EixoFranquia::unidades($celula['fonte'], $ordinarias, $investigativo);
                if ($eixo === null || $restante[$eixo] < $unidades) {
                    continue;
                }
                $restante[$eixo] -= $unidades;
                $gravadas++;

                FranquiaConsumoRegistro::create([
                    'account_id' => $conta->id,
                    'eixo' => $eixo,
                    'unidades' => $unidades,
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
