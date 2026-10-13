<?php

namespace App\Services\Monitoramento;

use App\Models\Account;
use App\Models\FranquiaConsumoRegistro;
use App\Models\User;
use App\Models\VigilanciaParte;
use App\Services\Consultas\FranquiaCota;
use App\Support\Planos\EscadaPlanos;
use Illuminate\Support\Facades\DB;

final class FranquiaPartes
{
    public function limite(User $user): int
    {
        return EscadaPlanos::ativa($user) ? (int) (EscadaPlanos::caps($user)['partes_inclusas'] ?? 0) : 0;
    }

    public function inclusas(User $user)
    {
        $owner = $user->accountOwner();
        $ids = $owner->ownedAccount?->members()->pluck('user_id')->all() ?? [];
        $ids[] = $owner->id;

        return VigilanciaParte::whereIn('user_id', $ids)->where('inclusa_plano', true)
            ->where('status', '!=', VigilanciaParte::STATUS_CANCELADA)->orderBy('id');
    }

    public function restante(User $user): int
    {
        // Antes da implantação da coluna, planos antigos não consultam este campo.
        return $this->limite($user) <= 0 ? 0 : max(0, $this->limite($user) - $this->inclusas($user)->count());
    }

    public function destinoElegivel(User $user, string $tribunal, int $grau, int $dias, ?string $documento = null): bool
    {
        if ($this->limite($user) <= 0 || $dias < 7) {
            return false;
        }
        $custo = app(VigilanciaPartes::class)->custoCombinacao($tribunal, $grau, $documento);

        return $custo !== null && $custo <= (float) config('planos.custo_max_parte_verificacao', 0.08);
    }

    public function vigente(VigilanciaParte $vigilancia): bool
    {
        $user = $vigilancia->user;
        if (! $user || ! $this->destinoElegivel($user, $vigilancia->tribunal, $vigilancia->grau, $vigilancia->frequencia_dias, $vigilancia->documento())) {
            return false;
        }

        return $this->inclusas($user)->limit($this->limite($user))->pluck('id')->contains($vigilancia->id);
    }

    /** Reserva uma tentativa: falha do fornecedor também pode consumir custo. */
    public function reservarVerificacao(VigilanciaParte $vigilancia): bool
    {
        return DB::transaction(function () use ($vigilancia) {
            $account = $vigilancia->user->accountOwner()->ownedAccount;
            if (! $account) {
                return false;
            }
            Account::whereKey($account->id)->lockForUpdate()->firstOrFail();
            if (! $this->vigente($vigilancia)) {
                return false;
            }
            $inicio = FranquiaCota::inicioDoCiclo($vigilancia->user->accountOwner());
            $ciclo = FranquiaConsumoRegistro::where('account_id', $account->id)->where('eixo', 'parte_verificacao')
                ->where('created_at', '>=', $inicio)->whereNull('estornado_em');
            $parte = (clone $ciclo)->where('alvo_chave', 'vigilancia:'.$vigilancia->id);
            $ultima = FranquiaConsumoRegistro::where('account_id', $account->id)
                ->where('eixo', 'parte_verificacao')->where('alvo_chave', 'vigilancia:'.$vigilancia->id)
                ->whereNull('estornado_em')->latest('created_at')->value('created_at');
            $maximo = (int) config('planos.verificacoes_parte_ciclo', 6);
            if ($parte->count() >= $maximo || $ciclo->count() >= $this->limite($vigilancia->user) * $maximo
                || ($ultima !== null && \Carbon\Carbon::parse($ultima)->addDays(7)->isFuture())) {
                return false;
            }
            FranquiaConsumoRegistro::create([
                'account_id' => $account->id, 'eixo' => 'parte_verificacao', 'unidades' => 1,
                'fonte_chave' => $vigilancia->tribunal.':'.$vigilancia->grau,
                'alvo_chave' => 'vigilancia:'.$vigilancia->id, 'created_at' => now(),
            ]);

            return true;
        });
    }
}
