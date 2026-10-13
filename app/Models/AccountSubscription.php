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
        'renova_em', 'creditos_inclusos_saldo', 'limite_consumo_automatico', 'assentos_extras',
        'espaco_extra_pacotes', 'oabs_extras', 'mp_preapproval_id', 'proximo_grant_em', 'ultimo_grant_em',
        'proration_pendente', 'acordo_personalizado',
    ];

    protected $casts = [
        'saldo_mensal_contratado' => 'float',
        'iniciada_em' => 'datetime',
        'renova_em' => 'datetime',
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

    /** A concessão administrativa vale no intervalo [início, fim). */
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

    public function vigente(): bool
    {
        if ($this->status !== self::STATUS_ATIVA) {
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

    public function pagamentos(): HasMany
    {
        return $this->hasMany(MercadoPagoPayment::class);
    }
}
