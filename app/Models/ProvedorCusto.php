<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Consumo pago ou despesa manual de provedor. É o NOSSO dinheiro saindo — não o do cliente.
 *
 * Append-only, como toda trilha de dinheiro: sem `updated_at`, e linha que muda depois não é
 * trilha. Ver a migration para o motivo de o ledger começar vazio.
 */
class ProvedorCusto extends Model
{
    public const UPDATED_AT = null;

    /** Origens conhecidas. String livre no banco de propósito: feature nova não precisa de migration. */
    public const ORIGEM_CONSULTA = 'consulta';

    public const ORIGEM_MONITORAMENTO = 'monitoramento';

    /** Vigilância de parte (processo novo de uma pessoa ou empresa vigiada). */
    public const ORIGEM_VIGILANCIA = 'vigilancia_parte';

    public const ORIGEM_CLEARANCE = 'clearance';

    public const ORIGEM_CERTIDAO = 'certidao';

    public const ORIGEM_SMOKE = 'smoke';

    public const ORIGEM_MANUAL = 'manual';

    protected $fillable = [
        'provedor', 'slug', 'fonte_chave', 'custo_reais', 'preco_cliente_reais', 'billable',
        'code', 'status', 'account_id', 'consulta_lote_id', 'origem', 'created_at',
    ];

    protected function casts(): array
    {
        return [
            'custo_reais' => 'decimal:4',
            'preco_cliente_reais' => 'decimal:4',
            'billable' => 'boolean',
            'code' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    public function conta(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'account_id');
    }

    /** Total gasto com um provedor a partir de um instante. É a conta que deriva o saldo. */
    public static function totalDesde(string $provedor, \DateTimeInterface $desde): float
    {
        return (float) static::query()
            ->where('provedor', $provedor)
            ->where('created_at', '>=', $desde)
            ->sum('custo_reais');
    }
}
