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

        return $this->abrir($user, $documento, [
            'value' => round($centavos / 100, 2),
            'cycle' => $ciclo === 'anual' ? 'YEARLY' : 'MONTHLY',
            'description' => "OficialData {$plan->nome} ({$ciclo})",
            'externalReference' => ReferenciaAssinatura::montar($user->id, $plan->codigo, $ciclo),
        ], self::DIAS_PRIMEIRO_VENCIMENTO);
    }

    /**
     * Oferta exclusiva (preço negociado em `config/ofertas.php`), aberta pelo admin: a fatura vai ao
     * cliente por fora. O pagamento assina o `personalizado` com as condições do perfil
     * ({@see ProcessarCobrancaAsaas}). Vencimento mais folgado, porque a fatura viaja por e-mail ou
     * WhatsApp antes de ser paga.
     *
     * @return array{invoice_url: string, asaas_subscription_id: string}
     */
    public function oferta(User $user, string $chave, int $diasVencimento = 7): array
    {
        $perfil = config('ofertas.'.$chave);
        if (! is_array($perfil) || (float) ($perfil['mensalidade'] ?? 0) <= 0) {
            throw new RuntimeException("Oferta desconhecida ou sem mensalidade: {$chave}.");
        }

        return $this->abrir($user, null, [
            'value' => round((float) $perfil['mensalidade'], 2),
            'cycle' => 'MONTHLY',
            'description' => 'OficialData '.($perfil['rotulo'] ?? $chave).' (mensal)',
            'externalReference' => ReferenciaAssinatura::montarOferta($user->id, $chave),
        ], $diasVencimento);
    }

    /**
     * @param  array<string, mixed>  $dados
     * @return array{invoice_url: string, asaas_subscription_id: string}
     */
    private function abrir(User $user, ?string $documento, array $dados, int $diasVencimento): array
    {
        $assinatura = $this->client->criarAssinatura([
            'customer' => $this->clientes->garantir($user, $documento),
            'billingType' => 'UNDEFINED',
            'nextDueDate' => Carbon::now('America/Sao_Paulo')->addDays($diasVencimento)->toDateString(),
        ] + $dados);

        $id = (string) ($assinatura['id'] ?? '');
        $fatura = $id !== '' ? ($this->client->cobrancasDaAssinatura($id)[0]['invoiceUrl'] ?? null) : null;

        if ($fatura === null) {
            throw new RuntimeException('O Asaas não devolveu a fatura da assinatura. Tente de novo em instantes.');
        }

        return ['invoice_url' => (string) $fatura, 'asaas_subscription_id' => $id];
    }
}
