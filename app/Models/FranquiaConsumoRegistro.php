<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class FranquiaConsumoRegistro extends Model
{
    protected $table = 'franquia_consumos';

    public const UPDATED_AT = null;

    protected $fillable = [
        'account_id', 'eixo', 'unidades', 'fonte_chave', 'alvo_chave', 'consulta_lote_id',
        'estornado_em', 'created_at',
    ];

    protected $casts = [
        'unidades' => 'integer',
        'estornado_em' => 'datetime',
        'created_at' => 'datetime',
    ];
}
