<?php

namespace App\Actions\Asaas;

use App\Models\AccountSubscription;
use App\Models\CartaoSalvo;
use App\Models\User;
use App\Services\Asaas\AsaasClient;
use Illuminate\Http\Client\RequestException;
use RuntimeException;
use Throwable;

/**
 * Passa a assinatura do Asaas (boleto/Pix/fatura) para o cartão salvo. Medido no sandbox em
 * 2026-10-21: o `billingType` tem que virar `CREDIT_CARD` antes do `PUT /creditCard`; a mensalidade
 * já gerada continua na forma dela.
 *
 * `cobrarAberta` (decisão do dono, 2026-10-21): paga AGORA, pelo token, a mensalidade em aberto
 * (`PENDING`/`OVERDUE`), e o boleto dela deixa de valer. Sem isso ("já paguei o boleto"), o cartão
 * vale a partir da próxima — boleto pago e ainda compensando não é cobrado duas vezes.
 *
 * Contrato: docs/provedores/asaas/cartao-salvo.md.
 */
class UsarCartaoNaAssinatura
{
    private const ABERTAS = ['PENDING', 'OVERDUE'];

    public function __construct(private ?AsaasClient $client = null)
    {
        $this->client ??= AsaasClient::recebimento();
    }

    public function execute(User $user, CartaoSalvo $cartao, bool $cobrarAberta, string $ip): AccountSubscription
    {
        $sub = AccountSubscription::where('user_id', $user->id)
            ->whereIn('status', [AccountSubscription::STATUS_ATIVA, AccountSubscription::STATUS_INADIMPLENTE])
            ->whereNotNull('asaas_subscription_id')
            ->first();

        if ($sub === null) {
            throw new RuntimeException('Nenhuma assinatura no Asaas para pagar com o cartão.');
        }

        try {
            $this->client->atualizarAssinatura($sub->asaas_subscription_id, ['billingType' => 'CREDIT_CARD']);
            $this->client->cartaoNaAssinatura($sub->asaas_subscription_id, $cartao->asaas_card_token, $ip);
        } catch (RequestException $e) {
            throw new RuntimeException((string) ($e->response->json('errors.0.description') ?: 'O Asaas não aceitou o cartão na assinatura.'));
        }

        $sub->update(['cartao_salvo_id' => $cartao->id]);

        if ($cobrarAberta) {
            foreach ($this->client->cobrancasDaAssinatura($sub->asaas_subscription_id) as $cobranca) {
                if (! in_array($cobranca['status'] ?? null, self::ABERTAS, true)) {
                    continue;
                }

                try {
                    $this->client->pagarComToken((string) $cobranca['id'], $cartao->asaas_card_token);
                } catch (RequestException $e) {
                    $motivo = (string) ($e->response->json('errors.0.description') ?: 'O cartão foi recusado.');
                    $cartao->update(['ultimo_erro' => mb_substr($motivo, 0, 250), 'ultimo_erro_em' => now()]);
                    throw new RuntimeException('A assinatura já está no cartão, mas a mensalidade em aberto não foi cobrada: '.$motivo);
                }

                try {
                    app(ProcessarCobrancaAsaas::class)->execute((string) $cobranca['id']);
                } catch (Throwable $e) {
                    report($e); // o webhook aplica depois
                }
            }
        }

        return $sub->fresh();
    }
}
