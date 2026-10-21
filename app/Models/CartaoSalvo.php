<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Cartão salvo do usuário no Asaas (cartão salvo único, 2026-10-21). Nasce de um pagamento no cartão
 * na página do Asaas — é dele que sai o `creditCardToken` — e serve à recarga automática, ao depósito
 * e à assinatura. UM ativo por usuário (índice único parcial); os anteriores ficam `inativo` com o
 * motivo. O número do cartão nunca passa por nós.
 *
 * Contrato: docs/provedores/asaas/cartao-salvo.md. Quem registra, troca e remove:
 * {@see \App\Services\Pagamentos\CarteiraCartoes}.
 */
class CartaoSalvo extends Model
{
    public const STATUS_ATIVO = 'ativo';

    public const STATUS_INATIVO = 'inativo';

    public const ORIGEM_DEPOSITO = 'deposito';

    public const ORIGEM_RECARGA = 'recarga';

    public const ORIGEM_ASSINATURA = 'assinatura';

    public const MOTIVO_TROCADO = 'trocado';

    public const MOTIVO_REMOVIDO = 'removido';

    protected $table = 'cartoes_salvos';

    protected $fillable = [
        'user_id', 'gateway', 'asaas_customer_id', 'asaas_card_token', 'bandeira', 'final',
        'status', 'origem', 'motivo_inativacao', 'ativado_em', 'inativado_em', 'ultimo_erro', 'ultimo_erro_em',
    ];

    /** O token cobra o cartão sem CVV: nunca vai para JSON, tela nem log de modelo. */
    protected $hidden = ['asaas_card_token'];

    protected $casts = [
        'asaas_card_token' => 'encrypted',
        'ativado_em' => 'datetime',
        'inativado_em' => 'datetime',
        'ultimo_erro_em' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @param  Builder<self>  $query */
    public function scopeAtivo(Builder $query): void
    {
        $query->where('status', self::STATUS_ATIVO);
    }

    public function estaAtivo(): bool
    {
        return $this->status === self::STATUS_ATIVO;
    }

    /** "Mastercard •••• 9686" — o que a tela mostra no lugar do número. */
    public function rotulo(): string
    {
        return trim(($this->bandeira ?: 'Cartão').($this->final ? ' •••• '.$this->final : ''));
    }
}
