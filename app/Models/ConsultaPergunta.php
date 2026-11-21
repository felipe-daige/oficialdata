<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Pergunta de negócio do catálogo ("tem como pagar?"): aponta para as fontes que a respondem.
 * `padrao` é o subconjunto marcado por padrão e exclui o que é caro. `cobertura = sem_entrega`
 * declara que a pergunta existe e hoje não entrega, em vez de sumir.
 *
 * Spec: docs/plataforma/camada-consultas/perguntas-fase-2-curadoria.md.
 */
class ConsultaPergunta extends Model
{
    protected $table = 'consulta_perguntas';

    protected $fillable = [
        'chave', 'rotulo', 'texto', 'eixo', 'tipo_pessoa', 'uf', 'fontes', 'padrao',
        'cobertura', 'resposta', 'ordem', 'ativo',
    ];

    protected function casts(): array
    {
        return [
            'fontes' => 'array',
            'padrao' => 'array',
            'ativo' => 'boolean',
        ];
    }

    public function scopeAtivas($query)
    {
        return $query->where('ativo', true)->orderBy('ordem')->orderBy('chave');
    }
}
