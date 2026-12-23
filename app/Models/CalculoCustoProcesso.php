<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Cálculo de custo de processo salvo. Ver docs/produtos/calculos/custo-processo.md.
 *
 * Mesmo contrato de tenancy do CalculoAtualizacao: este repo não tem global
 * scope nem `tenant_id`; o escopo é explícito por `user_id` em cada query, e
 * doUsuario() é o atalho canônico que o controller sempre aplica.
 */
class CalculoCustoProcesso extends Model
{
    use HasFactory;

    protected $table = 'calculos_custo_processo';

    protected $fillable = [
        'cliente_id', 'titulo', 'numero_processo', 'descricao', 'observacoes',
        'duracao_meses', 'dias_uteis_mes', 'semanas_mes',
        'total_cents', 'total_reembolsavel_cents',
    ];

    /**
     * `user_id` fica FORA do fillable de propósito: quem define o dono é o
     * controller a partir do usuário autenticado, nunca o payload da request.
     */
    protected $casts = [
        'rascunho' => 'array',
        'revisao' => 'integer',
        // Fora do fillable: sobe sozinha quando um cálculo já concluído muda de conta (PDF "Versão N").
        'versao' => 'integer',
        'duracao_meses' => 'integer',
        'dias_uteis_mes' => 'integer',
        'semanas_mes' => 'float',
        'total_cents' => 'integer',
        'total_reembolsavel_cents' => 'integer',
    ];

    /** @param  Builder<self>  $query */
    public function scopeDoUsuario(Builder $query, int $userId): Builder
    {
        return $query->where('calculos_custo_processo.user_id', $userId);
    }

    public function cliente(): BelongsTo
    {
        return $this->belongsTo(Cliente::class);
    }

    public function itens(): HasMany
    {
        return $this->hasMany(ItemCustoProcesso::class, 'calculo_custo_processo_id')->orderBy('ordem');
    }

    /** Custo que de fato sai do bolso: o reembolsável volta do cliente. */
    public function custoLiquidoCents(): int
    {
        return (int) $this->total_cents - (int) $this->total_reembolsavel_cents;
    }
}
