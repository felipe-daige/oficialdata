<?php

namespace App\Actions\MercadoPago;

use App\Models\User;
use App\Services\PricingCatalogService;
use App\Support\Dinheiro;
use RuntimeException;

/**
 * Regra ÚNICA dos valores da recarga automática por saldo — ativar e editar passam por aqui.
 *
 * Valor é depósito livre com o piso do catálogo; a recarga tem que superar o limite (senão cai
 * abaixo do próprio gatilho) e respeitar o teto de cobrança automática. Admin fica fora do piso,
 * do teto e da regra do limite (teste real com o próprio cartão): o gatilho só dispara depois de
 * um débito, com cooldown e teto diário no job, então não vira laço.
 */
class RegraRecargaSaldo
{
    public function __construct(private PricingCatalogService $catalog = new PricingCatalogService) {}

    /**
     * @return array{valor: float, creditos: float, pacote: string, limite: float}
     */
    public function validar(User $user, float $valorRecarga, float $limiteCreditos): array
    {
        $deposito = $this->catalog->buildCustomDeposit($valorRecarga, $user);

        if ($deposito === null) {
            throw new RuntimeException('Valor mínimo de recarga: '.Dinheiro::brl($this->catalog->minimoPara($user)).'.');
        }

        $valor = round((float) $deposito['preco'], 2);
        $creditos = round((float) $deposito['creditos'], 2);
        $limite = round($limiteCreditos, 2);

        if ($limite < 0.01) {
            throw new RuntimeException('Informe o limite de saldo.');
        }

        if (! $user->is_admin && $creditos <= $limite) {
            throw new RuntimeException('A recarga precisa ser maior que o limite de saldo.');
        }

        $teto = (int) config('services.mercadopago.preapproval_teto_centavos', 400000);
        if (! $user->is_admin && (int) round($valor * 100) > $teto) {
            throw new RuntimeException('Valor acima do limite de cobrança automática. Fale com o atendimento.');
        }

        return ['valor' => $valor, 'creditos' => $creditos, 'pacote' => (string) $deposito['slug'], 'limite' => $limite];
    }
}
