<?php

namespace App\Actions\MercadoPago;

use App\Models\RecargaAutomatica;
use App\Models\User;
use RuntimeException;

/**
 * Edita limite e valor da recarga automática por saldo já ligada, sem tocar no cartão nem no MP.
 * Mesma regra de valores da ativação (`RegraRecargaSaldo`). O estado não muda: recarga pausada
 * por cartão recusado continua pausada — o que a destrava é trocar o cartão.
 */
class EditarRecargaSaldo
{
    public function __construct(private RegraRecargaSaldo $regra = new RegraRecargaSaldo) {}

    public function execute(User $user, float $valorRecarga, float $limiteCreditos): RecargaAutomatica
    {
        $recarga = RecargaAutomatica::where('user_id', $user->id)
            ->where('gatilho', RecargaAutomatica::GATILHO_SALDO)
            ->whereIn('status', [RecargaAutomatica::STATUS_ATIVA, RecargaAutomatica::STATUS_INADIMPLENTE])
            ->first();

        if ($recarga === null) {
            throw new RuntimeException('Nenhuma recarga automática ligada para editar.');
        }

        $valores = $this->regra->validar($user, $valorRecarga, $limiteCreditos, $recarga->gateway === RecargaAutomatica::GATEWAY_ASAAS);

        $recarga->update([
            'limite_creditos' => $valores['limite'],
            'pacote' => $valores['pacote'],
            'creditos' => $valores['creditos'],
            'valor' => $valores['valor'],
        ]);

        return $recarga->fresh();
    }
}
