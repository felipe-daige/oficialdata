<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Um evento da trilha de saúde de uma fonte. Ver docs/plataforma/camada-consultas/saude-fontes.md.
 * Somente escrita+leitura: nunca é editado, e a poda é por idade (`saude:podar-eventos`).
 */
class FonteSaudeEvento extends Model
{
    public const TIPO_FALHA = 'falha';

    public const TIPO_TRANSICAO = 'transicao';

    /** Teste de porta pedido à mão (resultado, consumo e quem pediu no `motivo`). Não vota no breaker. */
    public const TIPO_VERIFICACAO = 'verificacao';

    protected $table = 'fonte_saude_eventos';

    /** A tabela só tem `created_at` — evento não é atualizado. */
    public const UPDATED_AT = null;

    protected $fillable = [
        'chave', 'tipo', 'status_de', 'status_para', 'codigo',
        'billable', 'alvo_hash', 'alvo_mascarado', 'motivo',
    ];

    protected $casts = [
        'billable' => 'boolean',
        'created_at' => 'datetime',
    ];

    public function scopeDaFonte(Builder $q, string $chave): Builder
    {
        return $q->where('chave', $chave);
    }

    public function scopeTransicoes(Builder $q): Builder
    {
        return $q->where('tipo', self::TIPO_TRANSICAO);
    }

    public function scopeFalhas(Builder $q): Builder
    {
        return $q->where('tipo', self::TIPO_FALHA);
    }
}
