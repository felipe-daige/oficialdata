<?php

namespace App\Actions\MercadoPago;

use App\Models\RecargaAutomatica;
use App\Models\User;
use App\Services\MercadoPago\MercadoPagoClient;
use RuntimeException;

/**
 * Cancela a recarga automática ativa do usuário: PUT status=cancelled no preapproval
 * do MP e marca a linha como cancelada. O webhook de preapproval confirma idempotente.
 */
class CancelarRecargaMercadoPago
{
    public function __construct(private MercadoPagoClient $client = new MercadoPagoClient) {}

    public function execute(User $user): RecargaAutomatica
    {
        $recarga = RecargaAutomatica::where('user_id', $user->id)
            ->whereIn('status', [RecargaAutomatica::STATUS_ATIVA, RecargaAutomatica::STATUS_INADIMPLENTE])
            ->first();

        if ($recarga === null) {
            throw new RuntimeException('Nenhuma recarga automática ativa para cancelar.');
        }

        // Por tempo: cancela o preapproval no MP. Por saldo: apaga o cartão do vault — sem
        // recarga ele não serve para mais nada, e cartão guardado sem uso é risco sem motivo.
        if ($recarga->mp_preapproval_id !== null) {
            $this->client->cancelarPreapproval($recarga->mp_preapproval_id);
        }

        if ($recarga->mp_customer_id !== null && $recarga->mp_card_id !== null) {
            $this->client->removerCartao($recarga->mp_customer_id, $recarga->mp_card_id);
        }

        // Asaas: não há como apagar o token lá; esquecê-lo aqui basta (sem ele nada cobra o cartão).
        $recarga->update([
            'status' => RecargaAutomatica::STATUS_CANCELADA,
            'cobranca_em_andamento' => false,
            'mp_card_id' => null,
            'asaas_card_token' => null,
            'cartao_bandeira' => null,
            'cartao_final' => null,
            'cartao_validade' => null,
        ]);

        return $recarga->fresh();
    }
}
