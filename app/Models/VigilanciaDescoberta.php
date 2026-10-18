<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Achado desta execução, com parte, origem e grau; nunca inferido de IDs globais da conta. */
class VigilanciaDescoberta extends Model
{
    protected $table = 'vigilancia_descobertas';

    protected $guarded = ['id'];

    protected $casts = [
        'linha_de_base' => 'boolean', 'grau' => 'integer', 'evidencia' => 'array',
        'detectada_em' => 'datetime', 'alertada_em' => 'datetime',
    ];

    public function execucao(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(VigilanciaExecucao::class, 'execucao_id');
    }
}
