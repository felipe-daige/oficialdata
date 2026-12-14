<?php

namespace App\Actions\Asaas;

use App\Models\AccountSubscription;
use App\Models\CartaoSalvo;
use App\Models\MercadoPagoPayment;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Notifications\AssinaturaPagamentoFalhouNotification;
use App\Notifications\AssinaturaRenovadaNotification;
use App\Services\Asaas\AsaasClient;
use App\Services\Asaas\ReferenciaAssinatura;
use App\Services\Ficha\AssinaturaFicha;
use App\Services\Pagamentos\CarteiraCartoes;
use App\Services\Subscription\ConcederSaldoService;
use App\Support\Consultas\AcordoComercial;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Aplica uma cobrança de ASSINATURA do Asaas na conta. Chamado pelo webhook e pela conciliação.
 *
 * Fonte de verdade: `GET /v3/payments/{id}` — o corpo do webhook é só o gatilho. Idempotente: uma
 * linha por cobrança em `mercado_pago_payments` (`gateway = asaas`), e reprocessar a mesma
 * cobrança não concede nem notifica de novo.
 *
 * - Assinatura ainda desconhecida + cobrança PAGA = 1ª cobrança de um checkout: lê o pedido no
 *   `externalReference` da assinatura e assina (ou troca) o plano, com o 1º mês como compra.
 * - Assinatura vinculada + PAGA = renovação: ativa e avança `renova_em` pelo vencimento.
 * - VENCIDA = inadimplente; no checkout que nunca pagou, remove a assinatura no Asaas para ela não
 *   seguir gerando boleto todo mês.
 *
 * Cobrança avulsa (sem `subscription`) é depósito de saldo: {@see ProcessarDepositoAsaas}.
 */
class ProcessarCobrancaAsaas
{
    public function __construct(
        private ?AsaasClient $client = null,
        private ConcederSaldoService $conceder = new ConcederSaldoService,
        private ?CarteiraCartoes $carteira = null,
    ) {
        $this->client ??= AsaasClient::recebimento();
        $this->carteira ??= app(CarteiraCartoes::class);
    }

    /** @param  bool  $avisar  falso na carga inicial da conciliação: cobrança antiga não vira e-mail novo. */
    public function execute(string $cobrancaId, bool $avisar = true): ?MercadoPagoPayment
    {
        $cobranca = $this->client->cobranca($cobrancaId);
        $assinaturaId = (string) ($cobranca['subscription'] ?? '');

        if ($assinaturaId === '') {
            // Avulsa: depósito de saldo nosso (ou cobrança alheia, que o depósito ignora).
            return app(ProcessarDepositoAsaas::class)->execute($cobranca, $avisar);
        }

        $status = self::status($cobranca);
        $recibo = null;
        $remover = [];

        $pagamento = DB::transaction(function () use ($cobrancaId, $cobranca, $assinaturaId, $status, &$recibo, &$remover) {
            $sub = AccountSubscription::lockForUpdate()->where('asaas_subscription_id', $assinaturaId)->first();
            $primeira = false;

            if ($sub === null) {
                $assinatura = $this->client->assinatura($assinaturaId);
                $pedido = ReferenciaAssinatura::ler($assinatura['externalReference'] ?? null);

                if ($status === MercadoPagoPayment::STATUS_OVERDUE && $pedido !== null) {
                    $remover[] = $assinaturaId; // checkout abandonado
                }

                if ($status !== MercadoPagoPayment::STATUS_APPROVED || $pedido === null) {
                    return null;
                }

                [$sub, $asaasAntiga] = $this->vincular($assinaturaId, $pedido, $cobranca, $assinatura) ?? [null, null];
                if ($sub === null) {
                    return null;
                }
                if ($asaasAntiga !== null) {
                    $remover[] = $asaasAntiga;
                }
                $primeira = true;
            }

            $pagamento = MercadoPagoPayment::lockForUpdate()->firstOrNew(['mp_payment_id' => $cobrancaId]);
            $statusAnterior = $pagamento->exists ? $pagamento->status : null;
            if (! $pagamento->exists) {
                $pagamento->fill([
                    'user_id' => $sub->user_id,
                    'gateway' => MercadoPagoPayment::GATEWAY_ASAAS,
                    'account_subscription_id' => $sub->id,
                    'tipo' => 'subscription',
                    'pacote' => $sub->plan->codigo ?? 'assinatura',
                    'valor' => (float) ($cobranca['value'] ?? 0),
                    'creditos' => 0, // o saldo incluso é do scheduler / da ativação, não da cobrança
                    'idempotency_key' => 'asaas-'.$cobrancaId,
                ]);
            }
            if ($status === MercadoPagoPayment::STATUS_APPROVED && $statusAnterior !== MercadoPagoPayment::STATUS_APPROVED
                && $pagamento->credited_at === null && AssinaturaFicha::ehPlanoFicha($sub->plan)) {
                $pagamento->credited_at = now();
            }
            $pagamento->fill([
                'status' => $status,
                'status_detail' => (string) ($cobranca['status'] ?? ''),
                'payment_method' => self::meio($cobranca['billingType'] ?? null),
                'payload' => $cobranca,
            ])->save();

            if ($status === MercadoPagoPayment::STATUS_APPROVED) {
                $renova = self::renovaEm($cobranca, $sub->ciclo);
                $sub->update([
                    'status' => AccountSubscription::STATUS_ATIVA,
                    'iniciada_em' => $sub->iniciada_em ?? now(),
                    'renova_em' => $renova !== null && ($sub->renova_em === null || $renova->gt($sub->renova_em)) ? $renova : $sub->renova_em,
                ]);

                if ($primeira) {
                    $this->conceder->conceder($sub, primeiraComoCompra: true);
                }

                // Mensalidade paga no cartão: o cartão entra na carteira e a assinatura fica marcada nele.
                $cartao = $this->carteira->registrarDaCobranca((int) $sub->user_id, $cobranca, CartaoSalvo::ORIGEM_ASSINATURA);
                if ($cartao !== null && $sub->cartao_salvo_id !== $cartao->id) {
                    $sub->update(['cartao_salvo_id' => $cartao->id]);
                }

                if ($statusAnterior !== MercadoPagoPayment::STATUS_APPROVED) {
                    $recibo = ['tipo' => 'paga', 'sub' => $sub->fresh(['plan', 'user']), 'valor' => (float) $pagamento->valor];
                }
            } elseif ($status === MercadoPagoPayment::STATUS_OVERDUE && $sub->status === AccountSubscription::STATUS_ATIVA) {
                $sub->update(['status' => AccountSubscription::STATUS_INADIMPLENTE]);

                if ($statusAnterior !== MercadoPagoPayment::STATUS_OVERDUE) {
                    $recibo = ['tipo' => 'vencida', 'sub' => $sub->fresh(['plan', 'user'])];
                }
            } elseif (in_array($status, [MercadoPagoPayment::STATUS_REFUNDED, MercadoPagoPayment::STATUS_CHARGED_BACK], true)) {
                Log::warning('Cobrança de assinatura Asaas estornada ou contestada', [
                    'cobranca' => $cobrancaId, 'assinatura' => $assinaturaId, 'status' => $cobranca['status'] ?? null,
                ]);
            }

            return $pagamento;
        });

        $this->depoisDoCommit($remover, $avisar ? $recibo : null);
        $this->carteira->depoisDoCommit();

        return $pagamento;
    }

    /**
     * Assina a conta do pedido no plano pago. A troca de plano mora aqui também: a linha é a mesma
     * (UNIQUE user_id), a proration do ciclo em curso fica marcada para a concessão, e a assinatura
     * antiga do Asaas sai depois do commit.
     *
     * @param  array{user_id: int, plano: string, ciclo: string, oferta?: ?string}  $pedido
     * @param  array<string, mixed>  $cobranca
     * @return array{0: AccountSubscription, 1: ?string}|null
     */
    private function vincular(string $assinaturaId, array $pedido, array $cobranca, array $assinatura): ?array
    {
        $user = User::find($pedido['user_id']);
        $plan = SubscriptionPlan::where('codigo', $pedido['plano'])->first();
        // Oferta exclusiva: o preço é o do perfil negociado, não o do catálogo.
        $perfil = ($pedido['oferta'] ?? null) !== null ? config('ofertas.'.$pedido['oferta']) : null;
        $centavos = ($pedido['oferta'] ?? null) !== null
            ? (is_array($perfil) ? (int) round(((float) $perfil['mensalidade']) * 100) : null)
            : $plan?->precoCentavos($pedido['ciclo']);

        // Fatura aberta antes do reajuste e paga depois. O contrato consultado no Asaas
        // precisa confirmar o valor antigo para o mesmo ciclo.
        if ($plan?->codigo === 'integrador' && $perfil === null) {
            $anual = $pedido['ciclo'] === 'anual';
            $anterior = $anual ? 116400 : 9700;
            if (($assinatura['cycle'] ?? null) === ($anual ? 'YEARLY' : 'MONTHLY')
                && (int) round(((float) ($assinatura['value'] ?? 0)) * 100) === $anterior) {
                $centavos = $anterior;
            }
        }

        if ($user === null || $plan === null || (int) round(((float) ($cobranca['value'] ?? 0)) * 100) !== $centavos) {
            Log::error('Cobrança paga de assinatura Asaas NÃO vinculada: conta, plano ou valor não confere', [
                'assinatura' => $assinaturaId, 'pedido' => $pedido, 'valor' => $cobranca['value'] ?? null, 'esperado_centavos' => $centavos,
            ]);

            return null;
        }

        $atual = AccountSubscription::lockForUpdate()->where('user_id', $user->id)->first();
        $viva = in_array($atual?->status, [AccountSubscription::STATUS_ATIVA, AccountSubscription::STATUS_INADIMPLENTE], true);
        // Trocar só o ciclo mantém o saldo contratado; outro plano inicia outro contrato.
        $mesmoContrato = $atual?->subscription_plan_id === $plan->id
            && ($viva || $atual?->status === AccountSubscription::STATUS_PENDENTE);

        $fracao = $viva ? $atual->fracaoCicloRestante() : 0.0;

        $asaasAntiga = $atual?->asaas_subscription_id !== $assinaturaId ? $atual?->asaas_subscription_id : null;

        // Oferta: as condições do perfil por cima do acordo que já existia (exceções por fonte
        // negociadas ficam), sem prazo — o pagamento encerra o piloto. Mesma regra do link do MP.
        $acordo = [];
        if (is_array($perfil)) {
            $condicoes = AcordoComercial::condicoesDaOferta($pedido['oferta']);
            $anterior = $atual?->plan?->codigo === SubscriptionPlan::CODIGO_PERSONALIZADO ? ($atual->acordo_personalizado ?? []) : [];
            $acordo = ['acordo_personalizado' => array_replace($anterior, $condicoes, [
                'beneficios' => array_replace($anterior['beneficios'] ?? [], $condicoes['beneficios'] ?? []),
                'fontes' => array_replace($anterior['fontes'] ?? [], $condicoes['fontes'] ?? []),
                'mensalidade_centavos' => $centavos,
                'duracao_meses' => null,
                'termina_em' => null,
                'cobranca' => 'asaas',
            ])];
        }

        $sub = AccountSubscription::updateOrCreate(['user_id' => $user->id], $acordo + [
            'subscription_plan_id' => $plan->id,
            'saldo_mensal_contratado' => $mesmoContrato ? $atual->saldoMensalDevido() : (float) $plan->creditos_inclusos,
            'status' => AccountSubscription::STATUS_PENDENTE,
            'ciclo' => $pedido['ciclo'],
            'mp_preapproval_id' => null,
            'asaas_subscription_id' => $assinaturaId,
            'proration_pendente' => $fracao > 0 ? [
                'fracao_restante' => $fracao,
                'origem_plano_id' => $atual->subscription_plan_id,
                'trocado_em' => now()->toIso8601String(),
            ] : null,
        ]);

        return [$sub, $asaasAntiga];
    }

    /**
     * @param  list<string>  $remover
     * @param  array<string, mixed>|null  $recibo
     */
    private function depoisDoCommit(array $remover, ?array $recibo): void
    {
        foreach ($remover as $id) {
            try {
                $this->client->removerAssinatura($id);
            } catch (Throwable $e) {
                report($e);
            }
        }

        $user = $recibo === null ? null : $recibo['sub']?->user;
        if ($user === null) {
            return;
        }

        $plano = $recibo['sub']->plan->nome ?? 'assinatura';
        if (\App\Services\Ficha\AssinaturaFicha::ehPlanoFicha($recibo['sub']->plan)) {
            $user->notify(new \App\Notifications\Ficha\AssinaturaFichaNotification($recibo['tipo'], $plano, (float) ($recibo['valor'] ?? 0),
                $recibo['sub']->renova_em?->timezone('America/Sao_Paulo')->format('d/m/Y')));

            return;
        }
        $user->notify($recibo['tipo'] === 'paga'
            ? new AssinaturaRenovadaNotification($plano, $recibo['valor'], $recibo['sub']->renova_em?->format('d/m/Y'))
            : new AssinaturaPagamentoFalhouNotification($plano));
    }

    /** Status do Asaas → o vocabulário da tabela (`approved` é o que os relatórios contam como receita). */
    public static function status(array $cobranca): string
    {
        if (! empty($cobranca['deleted'])) {
            return MercadoPagoPayment::STATUS_CANCELLED;
        }

        return match ($cobranca['status'] ?? '') {
            // Pix e boleto chegam a RECEIVED; cartão para em CONFIRMED por 32 dias até cair.
            'RECEIVED', 'CONFIRMED', 'RECEIVED_IN_CASH' => MercadoPagoPayment::STATUS_APPROVED,
            'OVERDUE' => MercadoPagoPayment::STATUS_OVERDUE,
            'REFUNDED', 'REFUND_REQUESTED', 'REFUND_IN_PROGRESS' => MercadoPagoPayment::STATUS_REFUNDED,
            'CHARGEBACK_REQUESTED', 'CHARGEBACK_DISPUTE', 'AWAITING_CHARGEBACK_REVERSAL' => MercadoPagoPayment::STATUS_CHARGED_BACK,
            default => MercadoPagoPayment::STATUS_PENDING,
        };
    }

    public static function meio(?string $billingType): ?string
    {
        return match ($billingType) {
            'PIX' => 'pix',
            'BOLETO' => 'boleto',
            'CREDIT_CARD' => 'credit_card',
            'DEBIT_CARD' => 'debit_card',
            null, '' => null,
            default => strtolower($billingType),
        };
    }

    /** O ciclo pago vai do vencimento ao vencimento seguinte — reprocessar dá a mesma data. */
    private static function renovaEm(array $cobranca, ?string $ciclo): ?Carbon
    {
        if (empty($cobranca['dueDate'])) {
            return null;
        }

        $vencimento = Carbon::parse($cobranca['dueDate']);

        return $ciclo === 'anual' ? $vencimento->addYearNoOverflow() : $vencimento->addMonthNoOverflow();
    }
}
