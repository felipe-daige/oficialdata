<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class VigilanciaExecucao extends Model
{
    protected $table = 'vigilancia_execucoes';

    protected $guarded = ['id'];

    protected $casts = ['iniciada_em' => 'datetime', 'finalizada_em' => 'datetime', 'acervos' => 'array'];
}
