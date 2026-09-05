<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Linha de custo de um cálculo de custo de processo.
 * Ver docs/produtos/calculos/custo-processo.md.
 *
 * `valor_unit_cents` é INTEIRO em centavos e é SEMPRE entrada do usuário —
 * R$/hora no tipo `hora`, R$/mês no `recorrente`, R$/unidade no `avulso`.
 * A calculadora não deriva custo-hora a partir de salário e encargos: isso
 * exigiria supor aproveitamento de tempo do escritório, que não é competência
 * dela. Conversão para reais acontece só na borda de exibição.
 */
class ItemCustoProcesso extends Model
{
    use HasFactory;

    protected $table = 'itens_custo_processo';

    public const CATEGORIAS = ['equipe', 'escritorio', 'deslocamento', 'judicial', 'outros'];

    public const TIPOS = ['hora', 'recorrente', 'avulso'];

    /** Só vale no tipo `hora`: em quantas unidades de tempo as horas se repetem. */
    public const FREQUENCIAS = ['dia', 'semana', 'mes', 'total'];

    protected $fillable = [
        'calculo_custo_processo_id', 'categoria', 'descricao', 'tipo',
        'quantidade', 'horas', 'frequencia', 'valor_unit_cents',
        'mes_inicio', 'meses', 'alocacao_pct', 'reembolsavel', 'ordem',
    ];

    protected $casts = [
        'quantidade' => 'float',
        'horas' => 'float',
        'valor_unit_cents' => 'integer',
        'mes_inicio' => 'integer',
        'meses' => 'integer',
        'alocacao_pct' => 'float',
        'reembolsavel' => 'boolean',
        'ordem' => 'integer',
    ];

    public function calculo(): BelongsTo
    {
        return $this->belongsTo(CalculoCustoProcesso::class, 'calculo_custo_processo_id');
    }
}
