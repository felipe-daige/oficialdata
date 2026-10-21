<?php

namespace App\Actions\Recarga;

use App\Models\RecargaAutomatica;
use App\Models\User;
use RuntimeException;

/**
 * Desliga a recarga automática do usuário. Só local: o Asaas não tem como apagar o token, e
 * esquecê-lo aqui basta (sem ele nada cobra o cartão). Linha legada do Mercado Pago (antes de
 * 2026-10-20) só é desligada — o MP saiu do sistema e não é chamado.
 */
class CancelarRecarga
{
    public function execute(User $user): RecargaAutomatica
    {
        $recarga = RecargaAutomatica::where('user_id', $user->id)
            ->whereIn('status', [RecargaAutomatica::STATUS_ATIVA, RecargaAutomatica::STATUS_INADIMPLENTE])
            ->first();

        if ($recarga === null) {
            throw new RuntimeException('Nenhuma recarga automática ativa para cancelar.');
        }

        $recarga->update([
            'status' => RecargaAutomatica::STATUS_CANCELADA,
            'cobranca_em_andamento' => false,
            'mp_card_id' => null,
            'mp_customer_id' => null,
            'mp_preapproval_id' => null,
            'asaas_card_token' => null,
            // O cartão continua na carteira: desligar a recarga não remove o meio de pagamento.
            'cartao_salvo_id' => null,
            'cartao_bandeira' => null,
            'cartao_final' => null,
            'cartao_validade' => null,
        ]);

        return $recarga->fresh();
    }
}
