<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Marco de saldo conferido na origem. O saldo corrente NÃO mora aqui — é derivado
 * ({@see \App\Services\Provedores\SaldoProvedorService}).
 */
class ProvedorSaldo extends Model
{
    public const TIPO_RECARGA = 'recarga';

    public const TIPO_CONFERENCIA = 'conferencia';

    public const TIPO_AJUSTE = 'ajuste';

    protected $fillable = [
        'provedor', 'saldo_reais', 'tipo', 'divergencia_reais',
        'registrado_por_user_id', 'observacao', 'referencia_em',
    ];

    protected function casts(): array
    {
        return [
            'saldo_reais' => 'decimal:2',
            'divergencia_reais' => 'decimal:2',
            'referencia_em' => 'datetime',
        ];
    }

    public function registradoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'registrado_por_user_id');
    }

    /** O marco mais recente de um provedor — o ponto de partida do cálculo. */
    public static function ultimoDe(string $provedor): ?self
    {
        return static::where('provedor', $provedor)->latest('referencia_em')->first();
    }
}
