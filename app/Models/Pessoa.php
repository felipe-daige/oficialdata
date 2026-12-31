<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Ficha única de um CPF ou CNPJ na conta. O banco a preenche a partir de clientes e participantes. */
class Pessoa extends Model
{
    protected $table = 'pessoas';

    public $timestamps = false;

    /** Cifrado no banco e fora de qualquer resposta: quem mostra é a ficha. */
    protected $hidden = ['identificacao'];

    protected function casts(): array
    {
        return [
            'perfil' => 'array',
            'cadastro' => 'array',
            // RG, filiação e estado civil, cifrados: ver App\Services\Investigacao\IdentificacaoDaPessoa.
            'identificacao' => 'encrypted:array',
            'propria' => 'boolean',
        ];
    }
}
