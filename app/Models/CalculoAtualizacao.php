<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Atualização de débito judicial salvo. Ver docs/produtos/calculos/atualizacao-judicial.md.
 *
 * NÃO usa global scope de tenant (o jusdock usava o trait PertenceAoTenant).
 * Este repo não tem `tenant_id` nem um único addGlobalScope: o escopo é
 * explícito por `user_id` em cada query, e o scope doUsuario() abaixo é o
 * atalho canônico. O controller sempre o aplica.
 */
class CalculoAtualizacao extends Model
{
    use HasFactory;

    protected $table = 'calculos_atualizacao';

    protected $fillable = [
        'cliente_id', 'titulo', 'numero_processo', 'descricao_causa',
        'parte_autora', 'parte_re', 'observacoes',
        'valor_causa_base_cents', 'data_base',
        'regime', 'indice_correcao', 'data_correcao', 'juros_taxa_mensal', 'juros_composto', 'fases',
        'multa_pct', 'multa_sobre_juros', 'honorarios_sobre_multa',
        'tipo_sucumbenciais', 'pct_sucumbenciais', 'sucumbenciais_fixo_cents',
        'tipo_contratados', 'pct_contratados', 'contratados_fixo_cents',
        'pct_cumprimento',
    ];

    /**
     * `user_id` fica FORA do fillable de propósito: quem define o dono é o
     * controller a partir do usuário autenticado, nunca o payload da request
     * (senão um `user_id` forjado no corpo criaria cálculo em conta alheia).
     */
    protected $casts = [
        'rascunho' => 'array',
        'revisao' => 'integer',
        // Fora do fillable: sobe sozinha quando um cálculo já concluído muda de conta (PDF "Versão N").
        'versao' => 'integer',
        'data_base' => 'date',
        'data_correcao' => 'date',
        'valor_causa_base_cents' => 'integer',
        'juros_taxa_mensal' => 'float',
        'juros_composto' => 'boolean',
        'fases' => 'array',
        'multa_pct' => 'float',
        'multa_sobre_juros' => 'boolean',
        'honorarios_sobre_multa' => 'boolean',
        'pct_sucumbenciais' => 'float',
        'sucumbenciais_fixo_cents' => 'integer',
        'pct_contratados' => 'float',
        'contratados_fixo_cents' => 'integer',
        'pct_cumprimento' => 'float',
        // Fora do fillable de propósito: é o controller que decide gravar ou ZERAR (salvar pelo
        // modo avançado apaga as respostas — o cálculo deixou de caber no assistente).
        'respostas_assistente' => 'array',
    ];

    /** @param  Builder<self>  $query */
    public function scopeDoUsuario(Builder $query, int $userId): Builder
    {
        return $query->where('calculos_atualizacao.user_id', $userId);
    }

    public function cliente(): BelongsTo
    {
        return $this->belongsTo(Cliente::class);
    }

    public function lancamentos(): HasMany
    {
        return $this->hasMany(LancamentoAtualizacao::class)->orderBy('ordem');
    }
}
