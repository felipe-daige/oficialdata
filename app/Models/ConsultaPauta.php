<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Pauta por intenção ("futuro sócio"): lista ordenada de CHAVES DE PERGUNTA, nunca de fonte.
 * A chave pode levar o token {uf} (ex.: processos_{uf}).
 */
class ConsultaPauta extends Model
{
    protected $table = 'consulta_pautas';

    protected $fillable = ['chave', 'rotulo', 'texto', 'tipo_pessoa', 'ordem', 'ativo'];

    protected function casts(): array
    {
        return ['ativo' => 'boolean'];
    }

    public function perguntas()
    {
        return $this->hasMany(ConsultaPautaPergunta::class, 'pauta_id')->orderBy('ordem');
    }

    public function scopeAtivas($query)
    {
        return $query->where('ativo', true)->orderBy('ordem');
    }
}
