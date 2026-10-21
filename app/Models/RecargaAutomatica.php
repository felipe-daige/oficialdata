<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Recarga automática por saldo baixo: quando o saldo cai abaixo de `limite_creditos`, cobra `valor`
 * no cartão salvo no Asaas (`asaas_card_token`). Linhas `gateway = mercadopago` e `gatilho = tempo`
 * são legado de antes de 2026-10-20 (MP removido): nunca cobram. Ver
 * docs/provedores/asaas/recarga-automatica.md.
 */
class RecargaAutomatica extends Model
{
    public const STATUS_PENDENTE = 'pendente';

    public const STATUS_ATIVA = 'ativa';

    public const STATUS_INADIMPLENTE = 'inadimplente';

    public const STATUS_CANCELADA = 'cancelada';

    public const GATILHO_TEMPO = 'tempo';

    public const GATILHO_SALDO = 'saldo';

    /** Legado (até 2026-10-20): cartão no vault do Mercado Pago, que não cobra mais. */
    public const GATEWAY_MERCADOPAGO = 'mercadopago';

    /** Cartão vindo da 1ª recarga paga na fatura (`creditCardToken`, preso ao `asaas_customer_id`). */
    public const GATEWAY_ASAAS = 'asaas';

    protected $table = 'recarga_automaticas';

    protected $fillable = [
        'user_id', 'pacote', 'creditos', 'valor', 'frequencia_meses',
        'status', 'mp_preapproval_id', 'ultima_cobranca_em',
        'gatilho', 'limite_creditos', 'mp_customer_id', 'mp_card_id',
        'gateway', 'asaas_customer_id', 'asaas_card_token',
        'cartao_bandeira', 'cartao_final', 'cartao_validade',
        'cobranca_em_andamento', 'ultima_tentativa_em', 'cartao_salvo_id',
    ];

    /** O token cobra o cartão sem CVV: nunca vai para JSON nem para log de modelo. */
    protected $hidden = ['asaas_card_token'];

    protected $casts = [
        'creditos' => 'float',
        'valor' => 'decimal:2',
        'frequencia_meses' => 'integer',
        'limite_creditos' => 'float',
        'cobranca_em_andamento' => 'boolean',
        'ultima_cobranca_em' => 'datetime',
        'ultima_tentativa_em' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** O cartão da carteira que esta recarga cobra (as colunas `asaas_*` da linha espelham ele). */
    public function cartaoSalvo(): BelongsTo
    {
        return $this->belongsTo(CartaoSalvo::class);
    }

    public function ehSaldo(): bool
    {
        return $this->gatilho === self::GATILHO_SALDO;
    }

    public function ehTempo(): bool
    {
        return $this->gatilho === self::GATILHO_TEMPO;
    }

    public function noAsaas(): bool
    {
        return $this->gateway === self::GATEWAY_ASAAS;
    }
}
