<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ProcessoAvisoPreferencia extends Model
{
    protected $table = 'processo_aviso_preferencias';

    protected $primaryKey = 'user_id';

    public $incrementing = false;

    protected $fillable = ['user_id', 'ativo', 'whatsapp_optin', 'diario_hora', 'silencio_inicio', 'silencio_fim'];

    protected $casts = ['ativo' => 'boolean', 'whatsapp_optin' => 'boolean'];
}
