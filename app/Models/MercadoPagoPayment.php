<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Pagamento via Mercado Pago (Fase 1 — fundação de pagamentos + pacote avulso).
 *
 * Estados: pending -> approved (libera saldo) | rejected | cancelled; depois de approved pode virar
 * refunded ou charged_back, e aí o saldo comprado sai da conta (`ProcessarPagamentoMercadoPago`).
 * Idempotência: UNIQUE em mp_payment_id + idempotency_key; o timestamp de processamento trava liberação dupla.
 *
 * ⚠️ Nome legado: desde 2026-10-15 guarda também as cobranças de assinatura do Asaas (`gateway =
 * asaas`, `mp_payment_id` = `pay_…`), porque os relatórios de receita só leem esta tabela.
 */
class MercadoPagoPayment extends Model
{
    public const STATUS_PENDING = 'pending';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_REJECTED = 'rejected';

    public const STATUS_CANCELLED = 'cancelled';

    public const STATUS_REFUNDED = 'refunded';

    public const STATUS_CHARGED_BACK = 'charged_back';

    /** Cobrança do Asaas que passou do vencimento sem pagamento (boleto/Pix não pago, cartão recusado). */
    public const STATUS_OVERDUE = 'overdue';

    public const GATEWAY_MERCADOPAGO = 'mercadopago';

    public const GATEWAY_ASAAS = 'asaas';

    protected $fillable = [
        'user_id',
        'tipo',
        'gateway',
        'account_subscription_id',
        'pacote',
        'mp_payment_id',
        'mp_preference_id',
        'status',
        'status_detail',
        'payment_method',
        'valor',
        'creditos',
        'idempotency_key',
        'credited_at',
        'payload',
    ];

    protected $casts = [
        'valor' => 'decimal:2',
        'creditos' => 'float',
        'credited_at' => 'datetime',
        'payload' => 'array',
    ];

    /** Nome do gateway para recibo, extrato e aviso ao admin. */
    public function gatewayNome(): string
    {
        return $this->gateway === self::GATEWAY_ASAAS ? 'Asaas' : 'Mercado Pago';
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function accountSubscription(): BelongsTo
    {
        return $this->belongsTo(AccountSubscription::class);
    }

    public function isApproved(): bool
    {
        return $this->status === self::STATUS_APPROVED;
    }

    /**
     * Já liberou saldo? (guard de idempotência da liberação).
     */
    public function jaCreditado(): bool
    {
        return $this->credited_at !== null;
    }
}
