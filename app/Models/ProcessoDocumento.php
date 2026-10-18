<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Identidade da parte no processo; independente da pasta de apresentação em `processos`. */
class ProcessoDocumento extends Model
{
    protected $table = 'processo_documentos';

    protected $guarded = ['id'];

    protected $casts = [
        'evidencias' => 'array', 'primeira_deteccao_em' => 'datetime', 'ultima_deteccao_em' => 'datetime',
    ];
}
