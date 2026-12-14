<?php

namespace App\Actions\Asaas;

use App\Models\MercadoPagoPayment;
use App\Models\User;
use App\Services\Asaas\AsaasClient;
use App\Services\Asaas\ClienteAsaas;
use App\Services\Asaas\PrefixoReferencia;
use App\Services\Pagamentos\CarteiraCartoes;
use App\Services\PricingCatalogService;
use App\Support\Dinheiro;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Depósito avulso de saldo pelo Asaas. O saldo só entra quando a cobrança é relida paga
 * ({@see ProcessarDepositoAsaas}).
 *
 * A forma escolhida na etapa de pagamento de `/app/saldo` decide o `billingType` (2026-10-16): `pix`
 * gera cobrança PIX com o QR na nossa tela; `cartao` gera CREDIT_CARD, cuja página do Asaas abre
 * direto no formulário do cartão (sem QR — o Asaas não emite QR para cobrança de cartão); `boleto`
 * gera BOLETO, com a linha digitável na tela e o PDF (`bankSlipUrl`). Sem forma
 * (checkout legado `/app/checkout/custom`), UMA cobrança `UNDEFINED`: QR na tela + página com boleto
 * e cartão.
 *
 * Mesmas regras do checkout do Mercado Pago: valor livre com piso (`PricingCatalogService`), linha
 * pendente gravada ANTES da chamada (o `externalReference` é o id dela), e o front nunca diz quanto
 * entra no saldo.
 */
class CriarDepositoAsaas
{
    /** Formas aceitas da tela → `billingType` da cobrança. `cartao_salvo` cobra pelo token da carteira. */
    public const FORMAS = ['pix', 'cartao', 'boleto', 'cartao_salvo'];

    private const BILLING_TYPE = ['pix' => 'PIX', 'cartao' => 'CREDIT_CARD', 'boleto' => 'BOLETO'];

    public function __construct(
        private ?AsaasClient $client = null,
        private ?ClienteAsaas $clientes = null,
        private PricingCatalogService $catalog = new PricingCatalogService,
        private ?CarteiraCartoes $carteira = null,
    ) {
        $this->client ??= AsaasClient::recebimento();
        $this->clientes ??= new ClienteAsaas($this->client);
        $this->carteira ??= app(CarteiraCartoes::class);
    }

    /**
     * `$primeiraConsulta`: Pix da primeira consulta da conta (piso de R$ 5 em vez do mínimo normal,
     * ver `PricingCatalogService::MINIMO_PRIMEIRA_CONSULTA`). Só vale no Pix; o serviço confere se a
     * conta ainda não depositou — o front não decide isso.
     */
    /**
     * `$pedidoExato`: Pix de um pedido avulso da Ficha do Imóvel. O valor é o do pedido, cotado no
     * servidor, e vale mesmo abaixo do depósito mínimo da OficialData (que é regra de recarga de
     * saldo, não de compra). Só Pix, com o piso do Asaas.
     */
    public function execute(User $user, ?float $amount, ?string $documento, ?string $forma = null, bool $primeiraConsulta = false, ?string $descricao = null, bool $pedidoExato = false): MercadoPagoPayment
    {
        if ($forma === 'cartao_salvo') {
            return $this->noCartaoSalvo($user, $amount);
        }

        if ($forma !== null && ! isset(self::BILLING_TYPE[$forma])) {
            throw new RuntimeException('Escolha Pix, cartão ou boleto para pagar.');
        }
        $billingType = self::BILLING_TYPE[$forma] ?? 'UNDEFINED';
        $primeiraConsulta = $primeiraConsulta && $forma === 'pix';

        $pedidoExato = $pedidoExato && $forma === 'pix';
        $pacote = $pedidoExato
            ? (round((float) $amount, 2) >= PricingCatalogService::MINIMO_PRIMEIRA_CONSULTA ? ['slug' => 'custom', 'preco' => round((float) $amount, 2), 'creditos' => round((float) $amount, 2)] : null)
            : $this->catalog->resolveCheckoutSelection('custom', $amount, $user, $primeiraConsulta);
        if ($pacote === null) {
            throw new RuntimeException('Valor mínimo de recarga: '.Dinheiro::brl($pedidoExato ? PricingCatalogService::MINIMO_PRIMEIRA_CONSULTA : $this->catalog->minimoPara($user, $primeiraConsulta)).'.');
        }

        $cliente = $this->clientes->garantir($user, $documento);
        $valor = round((float) $pacote['preco'], 2);

        $payment = MercadoPagoPayment::create([
            'user_id' => $user->id,
            'gateway' => MercadoPagoPayment::GATEWAY_ASAAS,
            'tipo' => 'avulso',
            'pacote' => $pacote['slug'],
            'status' => MercadoPagoPayment::STATUS_PENDING,
            'valor' => $valor,
            'creditos' => round((float) $pacote['creditos'], 2),
            'idempotency_key' => (string) Str::uuid(),
        ]);

        try {
            $cobranca = $this->client->criarCobranca([
                'customer' => $cliente,
                'billingType' => $billingType,
                'value' => $valor,
                // Vencimento curto: Pix e cartão caem na hora; o boleto ganha o dia seguinte.
                'dueDate' => Carbon::now('America/Sao_Paulo')->addDay()->toDateString(),
                'description' => $descricao ?? 'OficialData: saldo '.Dinheiro::brl($valor),
                'externalReference' => PrefixoReferencia::com('deposito:'.$payment->id),
            ]);
        } catch (RequestException $e) {
            // Recusa do Asaas (ex.: cartão abaixo de R$ 5) vira a mensagem dele na tela, não 500.
            $motivo = (string) ($e->response->json('errors.0.description') ?: 'O Asaas recusou a cobrança.');
            $payment->update(['status' => MercadoPagoPayment::STATUS_REJECTED, 'status_detail' => mb_substr($motivo, 0, 250)]);
            throw new RuntimeException($motivo);
        }

        $id = (string) ($cobranca['id'] ?? '');
        if ($id === '') {
            $payment->update(['status' => MercadoPagoPayment::STATUS_REJECTED, 'status_detail' => 'cobrança não criada', 'payload' => $cobranca]);
            throw new RuntimeException('O Asaas não criou a cobrança. Tente de novo em instantes.');
        }

        // QR (Pix/UNDEFINED) e linha digitável (boleto) são extras da tela: sem eles a página do Asaas e
        // o PDF ainda cobram, então falha aqui não derruba o depósito.
        $pix = null;
        $boleto = null;
        try {
            if ($billingType === 'BOLETO') {
                $boleto = $this->client->linhaDigitavel($id);
            } elseif ($billingType !== 'CREDIT_CARD') {
                $pix = $this->client->qrPix($id);
            }
        } catch (\Throwable $e) {
            report($e);
        }

        $payment->update([
            'mp_payment_id' => $id,
            'status_detail' => (string) ($cobranca['status'] ?? 'PENDING'),
            'payload' => ['cobranca' => $cobranca, 'pix' => $pix, 'boleto' => $boleto],
        ]);

        return $payment->refresh();
    }

    /**
     * Depósito pelo cartão salvo (2026-10-21): cobrança `CREDIT_CARD` pelo token, `CONFIRMED` na própria
     * resposta, e o saldo entra aqui mesmo pelo {@see ProcessarDepositoAsaas} (o webhook depois não
     * credita de novo). Recusa vem como `400` e vira a mensagem do Asaas na tela.
     */
    private function noCartaoSalvo(User $user, ?float $amount): MercadoPagoPayment
    {
        $cartao = $this->carteira->ativo($user);
        if ($cartao === null) {
            throw new RuntimeException('Nenhum cartão salvo. Escolha outra forma de pagamento.');
        }

        $pacote = $this->catalog->resolveCheckoutSelection('custom', $amount, $user);
        if ($pacote === null) {
            throw new RuntimeException('Valor mínimo de recarga: '.Dinheiro::brl($this->catalog->minimoPara($user)).'.');
        }

        $valor = round((float) $pacote['preco'], 2);
        $payment = MercadoPagoPayment::create([
            'user_id' => $user->id,
            'gateway' => MercadoPagoPayment::GATEWAY_ASAAS,
            'tipo' => 'avulso',
            'pacote' => $pacote['slug'],
            'status' => MercadoPagoPayment::STATUS_PENDING,
            'valor' => $valor,
            'creditos' => round((float) $pacote['creditos'], 2),
            'idempotency_key' => (string) Str::uuid(),
        ]);

        try {
            $cobranca = $this->client->criarCobranca([
                'customer' => $cartao->asaas_customer_id,
                'billingType' => 'CREDIT_CARD',
                'value' => $valor,
                'dueDate' => Carbon::now('America/Sao_Paulo')->toDateString(),
                'description' => 'OficialData: saldo '.Dinheiro::brl($valor),
                'externalReference' => PrefixoReferencia::com('deposito:'.$payment->id),
                'creditCardToken' => $cartao->asaas_card_token,
            ]);
        } catch (RequestException $e) {
            $motivo = (string) ($e->response->json('errors.0.description') ?: 'O cartão foi recusado.');
            $payment->update(['status' => MercadoPagoPayment::STATUS_REJECTED, 'status_detail' => mb_substr($motivo, 0, 250)]);
            $cartao->update(['ultimo_erro' => mb_substr($motivo, 0, 250), 'ultimo_erro_em' => now()]);
            throw new RuntimeException($motivo);
        }

        if ((string) ($cobranca['id'] ?? '') === '') {
            $payment->update(['status' => MercadoPagoPayment::STATUS_REJECTED, 'status_detail' => 'cobrança não criada']);
            throw new RuntimeException('O Asaas não criou a cobrança. Tente de novo em instantes.');
        }

        $payment->update(['mp_payment_id' => (string) $cobranca['id'], 'payload' => ['cobranca' => $cobranca]]);

        try {
            app(ProcessarDepositoAsaas::class)->execute($cobranca);
        } catch (\Throwable $e) {
            // A cobrança existe e o webhook vai aplicá-la; aqui só se perde o "na hora".
            report($e);
        }

        return $payment->refresh();
    }
}
