<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SaldoTransacao extends Model
{
    protected $table = 'credit_transactions';

    protected $fillable = [
        'user_id',
        'amount',
        'balance_after',
        'type',
        'description',
        'source_type',
        'source_id',
        'actor_user_id',
        'valor_promocional',
        'saldo_promocional_apos',
        'valor_campanha',
    ];

    protected $casts = [
        'amount' => 'float',
        'balance_after' => 'float',
        'valor_promocional' => 'float',
        'saldo_promocional_apos' => 'float',
        'valor_campanha' => 'float',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    /** Quem apertou o botão — pode diferir de `user`, que é o dono da conta (dono do caixa). */
    public function ator()
    {
        return $this->belongsTo(User::class, 'actor_user_id');
    }

    public function source()
    {
        return $this->morphTo();
    }
}
