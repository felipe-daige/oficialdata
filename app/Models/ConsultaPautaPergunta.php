<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Item de pauta: aponta para uma chave de pergunta (string livre, aceita {uf}). */
class ConsultaPautaPergunta extends Model
{
    protected $table = 'consulta_pauta_perguntas';

    public $timestamps = false;

    public $incrementing = false; // tabela sem id

    protected $fillable = ['pauta_id', 'pergunta_chave', 'ordem'];
}
