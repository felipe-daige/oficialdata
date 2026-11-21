<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProcessoAvisoEvento extends Model
{
    protected $table = 'processo_aviso_eventos';

    protected $fillable = ['processo_id', 'origem_tipo', 'origem_id', 'alerta_id', 'categoria', 'tier', 'detectado_em'];

    protected $casts = ['detectado_em' => 'datetime'];

    public function processo(): BelongsTo
    {
        return $this->belongsTo(Processo::class);
    }
}
