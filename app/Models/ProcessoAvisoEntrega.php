<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProcessoAvisoEntrega extends Model
{
    protected $table = 'processo_aviso_entregas';

    protected $fillable = [
        'evento_id', 'user_id', 'canal', 'frequencia', 'estado', 'disponivel_em',
        'enfileirado_em', 'aceito_em', 'tentativas', 'erro', 'grupo_chave', 'regra_aplicada',
    ];

    protected $casts = [
        'disponivel_em' => 'datetime', 'enfileirado_em' => 'datetime',
        'aceito_em' => 'datetime', 'regra_aplicada' => 'array',
    ];

    public function evento(): BelongsTo
    {
        return $this->belongsTo(ProcessoAvisoEvento::class, 'evento_id');
    }
}
