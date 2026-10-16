<?php

namespace App\Actions\MercadoPago;

use App\Models\RecargaAutomatica;
use App\Models\User;
use App\Services\MercadoPago\MercadoPagoClient;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Troca o cartão da recarga automática por saldo: salva o novo no MESMO customer do vault,
 * aponta a recarga para ele e só então apaga o antigo. Recarga pausada por cartão recusado
 * volta a ativa — trocar o cartão é justamente o que a destrava.
 *
 * Apagar o antigo é best-effort: se o MP falhar, a recarga já cobra no novo e o antigo fica
 * órfão no vault (log), em vez de a troca inteira falhar depois de o cartão novo estar salvo.
 */
class TrocarCartaoRecarga
{
    public function __construct(private MercadoPagoClient $client = new MercadoPagoClient) {}

    public function execute(User $user, string $cardToken): RecargaAutomatica
    {
        $recarga = RecargaAutomatica::where('user_id', $user->id)
            ->where('gatilho', RecargaAutomatica::GATILHO_SALDO)
            ->whereIn('status', [RecargaAutomatica::STATUS_ATIVA, RecargaAutomatica::STATUS_INADIMPLENTE])
            ->first();

        if ($recarga === null || $recarga->mp_customer_id === null) {
            throw new RuntimeException('Nenhuma recarga automática com cartão para trocar.');
        }

        $cartao = $this->client->salvarCartao($recarga->mp_customer_id, $cardToken);
        $cardId = $cartao['id'] ?? null;
        if ($cardId === null) {
            throw new RuntimeException('Não foi possível salvar o cartão novo.');
        }

        $antigo = $recarga->mp_card_id;

        $recarga->update([
            'mp_card_id' => (string) $cardId,
            ...SalvarCartaoVault::identificacao($cartao),
            'status' => RecargaAutomatica::STATUS_ATIVA,
            'cobranca_em_andamento' => false,
            'ultima_tentativa_em' => null,
        ]);

        if ($antigo !== null && $antigo !== (string) $cardId
            && ! $this->client->removerCartao($recarga->mp_customer_id, $antigo)) {
            Log::warning('TrocarCartaoRecarga: cartão antigo não saiu do vault', [
                'user_id' => $user->id,
                'card_id' => $antigo,
            ]);
        }

        return $recarga->fresh();
    }
}
