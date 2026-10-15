<?php

namespace App\Actions\Asaas;

use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\Asaas\AsaasClient;
use App\Services\Asaas\ClienteAsaas;
use App\Services\Asaas\ReferenciaAssinatura;
use Illuminate\Support\Carbon;
use RuntimeException;

/**
 * Abre a assinatura no Asaas e devolve a fatura da 1ª cobrança (boleto, Pix ou cartão à escolha do
 * cliente — `billingType: UNDEFINED`). Pago no cartão, o Asaas guarda o cartão e passa a cobrar
 * sozinho (medido no sandbox em 2026-10-15); no boleto/Pix, cada mês gera uma fatura nova.
 *
 * 🔴 Nada muda na conta aqui. Plano, ciclo e conta viajam no `externalReference` da assinatura, e
 * é a 1ª cobrança PAGA, lida de volta na API, que assina ou troca o plano
 * ({@see ProcessarCobrancaAsaas}). Assim um boleto que leva três dias não tira o plano atual de
 * ninguém, e checkout abandonado não deixa assinatura pendente pendurada na conta.
 *
 * Preço e ciclo vêm do catálogo (`subscription_plans`), nunca do front. Sem teto: o do Mercado
 * Pago (R$ 4.000) era limite do preapproval dele.
 */
class CriarAssinaturaAsaas
{
    /** Folga do 1º vencimento: dá tempo de o boleto compensar antes de a fatura vencer. */
    private const DIAS_PRIMEIRO_VENCIMENTO = 3;

    public function __construct(private ?AsaasClient $client = null, private ?ClienteAsaas $clientes = null)
    {
        $this->client ??= AsaasClient::recebimento();
        $this->clientes ??= new ClienteAsaas($this->client);
    }

    /** @return array{invoice_url: string, asaas_subscription_id: string} */
    public function execute(User $user, string $codigoPlano, string $ciclo, ?string $documento): array
    {
        $ciclo = $ciclo === 'anual' ? 'anual' : 'mensal';

        $plan = SubscriptionPlan::where('codigo', $codigoPlano)->where('is_active', true)->first();
        if ($plan === null || in_array($plan->codigo, ['free', SubscriptionPlan::CODIGO_PERSONALIZADO], true)) {
            throw new RuntimeException('Plano não assinável.');
        }

        $centavos = $plan->precoCentavos($ciclo);
        if ($centavos <= 0) {
            throw new RuntimeException('Plano sem preço para este ciclo.');
        }

        $assinatura = $this->client->criarAssinatura([
            'customer' => $this->clientes->garantir($user, $documento),
            'billingType' => 'UNDEFINED',
            'value' => round($centavos / 100, 2),
            'nextDueDate' => Carbon::now('America/Sao_Paulo')->addDays(self::DIAS_PRIMEIRO_VENCIMENTO)->toDateString(),
            'cycle' => $ciclo === 'anual' ? 'YEARLY' : 'MONTHLY',
            'description' => "OficialData {$plan->nome} ({$ciclo})",
            'externalReference' => ReferenciaAssinatura::montar($user->id, $plan->codigo, $ciclo),
        ]);

        $id = (string) ($assinatura['id'] ?? '');
        $fatura = $id !== '' ? ($this->client->cobrancasDaAssinatura($id)[0]['invoiceUrl'] ?? null) : null;

        if ($fatura === null) {
            throw new RuntimeException('O Asaas não devolveu a fatura da assinatura. Tente de novo em instantes.');
        }

        return ['invoice_url' => (string) $fatura, 'asaas_subscription_id' => $id];
    }
}
