<?php

namespace App\Actions\MercadoPago;

use App\Models\RecargaAutomatica;
use App\Models\User;
use App\Services\MercadoPago\MercadoPagoClient;
use App\Services\PricingCatalogService;
use RuntimeException;

/**
 * Setup do auto top-up por saldo baixo: salva o cartão do usuário no vault do MP
 * (Customers + Cards) e grava a config exclusiva com gatilho=saldo.
 *
 * Regra dura: o valor é depósito livre (pacote fixo morreu em 2026-08-19); piso, teto e a
 * regra do limite moram em `RegraRecargaSaldo`, a mesma que a edição dos valores usa.
 * Exclusividade: se havia recarga por tempo (preapproval), cancela antes.
 */
class SalvarCartaoVault
{
    public function __construct(
        private MercadoPagoClient $client = new MercadoPagoClient,
        private PricingCatalogService $catalog = new PricingCatalogService,
    ) {}

    public function execute(User $user, string $cardToken, float $valorRecarga, float $limiteCreditos): RecargaAutomatica
    {
        $regra = (new RegraRecargaSaldo($this->catalog))->validar($user, $valorRecarga, $limiteCreditos);

        // Vault: reusa customer por email; senão cria.
        $busca = $this->client->buscarCustomerPorEmail($user->email);
        $customerId = $busca['results'][0]['id'] ?? null;
        if ($customerId === null) {
            $customerId = $this->client->criarCustomer($user->email)['id'] ?? null;
        }
        if ($customerId === null) {
            throw new RuntimeException('Não foi possível registrar o cartão (customer).');
        }

        $cartao = $this->client->salvarCartao((string) $customerId, $cardToken);
        $cardId = $cartao['id'] ?? null;
        if ($cardId === null) {
            throw new RuntimeException('Não foi possível salvar o cartão: '.json_encode($cartao));
        }

        // Exclusividade: cancela preapproval de uma recarga por tempo anterior.
        $anterior = RecargaAutomatica::where('user_id', $user->id)->first();
        if ($anterior && $anterior->ehTempo() && $anterior->mp_preapproval_id) {
            $this->client->cancelarPreapproval($anterior->mp_preapproval_id);
        }

        return RecargaAutomatica::updateOrCreate(
            ['user_id' => $user->id],
            [
                'gatilho' => RecargaAutomatica::GATILHO_SALDO,
                'limite_creditos' => $regra['limite'],
                'pacote' => $regra['pacote'],
                'creditos' => $regra['creditos'],
                'valor' => $regra['valor'],
                'frequencia_meses' => null,
                'mp_preapproval_id' => null,
                'mp_customer_id' => (string) $customerId,
                'mp_card_id' => (string) $cardId,
                ...self::identificacao($cartao),
                'cobranca_em_andamento' => false,
                'ultima_tentativa_em' => null,
                'status' => RecargaAutomatica::STATUS_ATIVA,
            ],
        )->fresh();
    }

    /**
     * O que a tela mostra do cartão salvo, lido da resposta do MP ao salvar (nunca o número).
     *
     * @param  array<string, mixed>  $cartao
     * @return array{cartao_bandeira: ?string, cartao_final: ?string, cartao_validade: ?string}
     */
    public static function identificacao(array $cartao): array
    {
        $mes = (int) ($cartao['expiration_month'] ?? 0);
        $ano = (int) ($cartao['expiration_year'] ?? 0);

        return [
            'cartao_bandeira' => ($cartao['payment_method']['name'] ?? null) ?: (isset($cartao['payment_method']['id']) ? ucfirst((string) $cartao['payment_method']['id']) : null),
            'cartao_final' => isset($cartao['last_four_digits']) ? substr((string) $cartao['last_four_digits'], -4) : null,
            'cartao_validade' => $mes > 0 && $ano > 0 ? sprintf('%02d/%02d', $mes, $ano % 100) : null,
        ];
    }
}
