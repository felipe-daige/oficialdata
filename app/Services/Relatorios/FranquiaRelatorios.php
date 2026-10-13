<?php

namespace App\Services\Relatorios;

use App\Models\RelatorioPedido;
use App\Models\User;
use App\Services\Consultas\FranquiaCota;
use App\Support\Planos\EscadaPlanos;

final class FranquiaRelatorios
{
    public function restante(User $owner, string $tipo): int
    {
        $limite = (int) (EscadaPlanos::caps($owner)['relatorios_'.$tipo.'_inclusos_mes'] ?? 0);
        if ($limite <= 0) {
            return 0;
        }
        $usado = RelatorioPedido::where('user_id', $owner->accountOwner()->id)
            ->where('tipo', $tipo)->whereNull('estornado_em')
            ->where('created_at', '>=', FranquiaCota::inicioDoCiclo($owner->accountOwner()))
            ->where('composicao->preco->cortesia_plano', true)->count();

        return max(0, $limite - $usado);
    }

    public function cobre(User $owner, string $tipo, int $ufs, int $extras, int $empresas, float $custo): bool
    {
        return EscadaPlanos::ativa($owner) && in_array($tipo, ['essencial', 'completo'], true)
            && $ufs === 1 && $extras === 0 && $empresas === 0
            && $custo <= (float) config('planos.relatorios_custo_max.'.$tipo, 0)
            && $this->restante($owner, $tipo) > 0;
    }
}
