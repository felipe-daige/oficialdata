<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class IndiceEconomicoCache extends Model
{
    protected $table = 'indices_economicos_cache';

    protected $fillable = ['indice', 'mes_referencia', 'valor', 'coletado_em'];

    protected $casts = [
        'mes_referencia' => 'date',
        'valor' => 'float',
        'coletado_em' => 'datetime',
    ];
}
