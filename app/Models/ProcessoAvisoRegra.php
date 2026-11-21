<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ProcessoAvisoRegra extends Model
{
    protected $table = 'processo_aviso_regras';

    protected $fillable = ['user_id', 'escopo', 'escopo_id', 'categoria', 'canal', 'frequencia'];
}
