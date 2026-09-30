<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DjenComunicacao extends Model
{
    protected $table = 'djen_comunicacoes';

    protected $fillable = ['oab_monitorada_id', 'processo_id', 'djen_id', 'data_disponibilizacao', 'sigla_tribunal',
        'tipo', 'orgao', 'texto', 'link', 'status', 'cancelada_em', 'motivo_cancelamento'];

    protected $casts = ['data_disponibilizacao' => 'date', 'cancelada_em' => 'datetime'];

    public function processo(): BelongsTo
    {
        return $this->belongsTo(Processo::class)->withoutGlobalScopes();
    }
}
