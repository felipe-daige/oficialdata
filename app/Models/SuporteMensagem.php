<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SuporteMensagem extends Model
{
    protected $table = 'suporte_mensagens';

    protected $fillable = ['autor_id', 'equipe', 'texto', 'anexo', 'anexo_nome'];

    protected $casts = ['equipe' => 'boolean'];
}
