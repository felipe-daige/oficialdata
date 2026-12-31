<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Ficha única de um CPF ou CNPJ na conta. O banco a preenche a partir de clientes e participantes. */
class Pessoa extends Model
{
    protected $table = 'pessoas';

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'perfil' => 'array',
            'cadastro' => 'array',
            'propria' => 'boolean',
        ];
    }
}
