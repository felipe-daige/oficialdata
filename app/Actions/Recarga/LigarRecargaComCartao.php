<?php

namespace App\Actions\Recarga;

use App\Models\CartaoSalvo;
use App\Models\RecargaAutomatica;
use App\Models\User;
use App\Services\MercadoPago\AutoTopUpTrigger;
use App\Services\Pagamentos\CarteiraCartoes;

/**
 * Liga (ou religa) a recarga automática com o cartão que já está na carteira: sem 1ª recarga na
 * fatura, porque o cartão já foi registrado num pagamento anterior. Mesma regra de valores da
 * ativação pela fatura; saldo já abaixo do limite dispara a recarga na hora.
 *
 * Contrato: docs/provedores/asaas/cartao-salvo.md.
 */
class LigarRecargaComCartao
{
    public function __construct(
        private RegraRecargaSaldo $regra = new RegraRecargaSaldo,
        private ?CarteiraCartoes $carteira = null,
    ) {
        $this->carteira ??= app(CarteiraCartoes::class);
    }

    public function execute(User $user, float $valorRecarga, float $limiteCreditos, CartaoSalvo $cartao): RecargaAutomatica
    {
        $valores = $this->regra->validar($user, $valorRecarga, $limiteCreditos, cartaoAsaas: true);

        $recarga = RecargaAutomatica::updateOrCreate(['user_id' => $user->id], $this->carteira->espelho($cartao) + [
            'gatilho' => RecargaAutomatica::GATILHO_SALDO,
            'gateway' => RecargaAutomatica::GATEWAY_ASAAS,
            'limite_creditos' => $valores['limite'],
            'pacote' => $valores['pacote'],
            'creditos' => $valores['creditos'],
            'valor' => $valores['valor'],
            'frequencia_meses' => null,
            'mp_preapproval_id' => null,
            'mp_customer_id' => null,
            'mp_card_id' => null,
            'cobranca_em_andamento' => false,
            'ultima_tentativa_em' => null,
            'status' => RecargaAutomatica::STATUS_ATIVA,
        ]);

        app(AutoTopUpTrigger::class)->aposConfigurar($user);

        return $recarga->fresh();
    }
}
