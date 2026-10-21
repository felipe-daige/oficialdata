<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AccountSubscription extends Model
{
    public const STATUS_PENDENTE = 'pendente';

    public const STATUS_ATIVA = 'ativa';

    public const STATUS_INADIMPLENTE = 'inadimplente';

    public const STATUS_CANCELADA = 'cancelada';

    protected $table = 'account_subscriptions';

    protected $fillable = [
        'user_id', 'subscription_plan_id', 'status', 'ciclo', 'iniciada_em', 'saldo_mensal_contratado',
        'renova_em', 'cancela_em', 'creditos_inclusos_saldo', 'limite_consumo_automatico', 'assentos_extras',
        'espaco_extra_pacotes', 'oabs_extras', 'mp_preapproval_id', 'asaas_subscription_id', 'proximo_grant_em', 'ultimo_grant_em',
        'proration_pendente', 'acordo_personalizado', 'cartao_salvo_id',
    ];

    protected $casts = [
        'saldo_mensal_contratado' => 'float',
        'iniciada_em' => 'datetime',
        'renova_em' => 'datetime',
        'cancela_em' => 'datetime',
        'creditos_inclusos_saldo' => 'float',
        'limite_consumo_automatico' => 'float',
        'assentos_extras' => 'integer',
        'espaco_extra_pacotes' => 'integer',
        'oabs_extras' => 'integer',
        'proximo_grant_em' => 'datetime',
        'ultimo_grant_em' => 'datetime',
        'proration_pendente' => 'array',
        'acordo_personalizado' => 'array',
    ];

    /**
     * Saldo mensal que ESTA assinatura tem direito a receber, em R$.
     *
     * 🔴 Vale o CONTRATADO quando ele existe. A escada de 2026-09-14 baixou o saldo incluso em
     * três tiers (Equipe 160→100, Escritório 270→200, Corporativo 750→400), e quem já assinava
     * tinha visto o número antigo — reduzir no meio do contrato é downgrade unilateral. Quem
     * assina depois da mudança não tem valor gravado e cai no plano, que é o correto.
     *
     * ⚠️ A distinção entre `0.00` e `null` é deliberada: zero é a decisão de que esta assinatura
     * não recebe saldo; nulo é "não foi gravado". `??` trata os dois corretamente; um `?:` ou um
     * `empty()` devolveria o saldo do plano a quem foi zerado de propósito.
     */
    public function saldoMensalDevido(): float
    {
        return round((float) ($this->saldo_mensal_contratado ?? $this->plan?->creditos_inclusos ?? 0), 2);
    }

    /**
     * Fração [0..1] do ciclo de concessão corrente ainda NÃO consumida agora — o marker da troca de
     * plano (`proration_pendente`), em qualquer gateway. Janela = último grant → próximo grant
     * (cadência mensal, mensal E anual). Clampa nas bordas.
     */
    public function fracaoCicloRestante(): float
    {
        $inicio = $this->ultimo_grant_em ?? $this->iniciada_em;
        if ($inicio === null) {
            return 0.0; // nunca concedido → não há incluso pra proratear
        }

        $inicio = \Illuminate\Support\Carbon::parse($inicio);
        $fim = $this->proximo_grant_em
            ? \Illuminate\Support\Carbon::parse($this->proximo_grant_em)
            : $inicio->copy()->addMonthNoOverflow();

        $total = $inicio->diffInSeconds($fim);
        if ($total <= 0) {
            return 0.0;
        }

        $restante = now()->diffInSeconds($fim, false); // negativo se já venceu

        return max(0.0, min(1.0, $restante / $total));
    }

    protected static function booted(): void
    {
        // Assinar de novo (outra assinatura no gateway, outro plano) desfaz o cancelamento agendado:
        // a cobrança voltou a existir. Mora aqui para valer em todo escritor (checkout, webhook, admin).
        static::saving(function (self $sub) {
            if ($sub->exists && $sub->cancela_em !== null && ! $sub->isDirty('cancela_em')
                && $sub->isDirty(['subscription_plan_id', 'asaas_subscription_id', 'mp_preapproval_id'])) {
                $sub->cancela_em = null;
            }
        });
    }

    /**
     * Cancelamento pelo cliente (Termos de Uso, 2026-10-16): com período pago pela frente (`ativa` e
     * `renova_em` no futuro) os benefícios seguem até lá e `assinatura:encerrar-canceladas` encerra;
     * sem ele (pendente de pagamento, sem data), encerra agora. A cobrança recorrente sai do gateway
     * antes, em quem chama.
     */
    public function cancelarNoFimDoPeriodo(): void
    {
        if ($this->status === self::STATUS_ATIVA && $this->renova_em?->isFuture()) {
            $this->update(['cancela_em' => $this->renova_em]);

            return;
        }

        $this->update(['status' => self::STATUS_CANCELADA, 'cancela_em' => null]);
    }

    /** Cancelada pelo cliente, ainda dentro do período pago. */
    public function cancelamentoAgendado(): bool
    {
        return $this->status === self::STATUS_ATIVA && $this->cancela_em?->isFuture() === true;
    }

    /** A concessão administrativa vale no intervalo [início, fim). */
    public function vigente(): bool
    {
        if ($this->status !== self::STATUS_ATIVA) {
            return false;
        }

        if ($this->cancela_em !== null && ! $this->cancela_em->isFuture()) {
            return false;
        }

        if ($this->plan?->codigo !== SubscriptionPlan::CODIGO_PERSONALIZADO) {
            return true;
        }

        $fim = $this->acordo_personalizado['termina_em'] ?? null;

        return (! $this->iniciada_em || $this->iniciada_em->lte(now()))
            && ($fim === null || now()->lt(\Illuminate\Support\Carbon::parse($fim)));
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(SubscriptionPlan::class, 'subscription_plan_id');
    }

    /** Cartão salvo que paga esta assinatura no Asaas; nulo = boleto/Pix/fatura. */
    public function cartaoSalvo(): BelongsTo
    {
        return $this->belongsTo(CartaoSalvo::class);
    }

    public function pagamentos(): HasMany
    {
        return $this->hasMany(MercadoPagoPayment::class);
    }
}
