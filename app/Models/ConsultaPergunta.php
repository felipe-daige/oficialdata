<?php

namespace App\Models;

use App\Support\Consultas\FontesRetiradas;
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

    // As perguntas são editáveis e o seeder preserva as existentes. Oculta o item antigo
    // também na edição do painel, sem converter uma marcação anterior em uma compra mais cara.
    public function getFontesAttribute($value): array
    {
        return FontesRetiradas::filtrar((array) $this->castAttribute('fontes', $value));
    }

    public function getPadraoAttribute($value): array
    {
        return FontesRetiradas::filtrar((array) $this->castAttribute('padrao', $value));
    }

    public function scopeAtivas($query)
    {
        return $query->where('ativo', true)->orderBy('ordem')->orderBy('chave');
    }
}
