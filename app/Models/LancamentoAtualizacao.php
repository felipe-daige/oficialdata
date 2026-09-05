<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Lançamento de um atualização de débito judicial (débito, crédito, custas, despesas).
 * Ver docs/produtos/calculos/atualizacao-judicial.md.
 *
 * `valor_cents` é INTEIRO em centavos. Nunca converter para float aqui — a
 * conversão para reais acontece só na borda de exibição (Dinheiro::brl($c/100)).
 */
class LancamentoAtualizacao extends Model
{
    use HasFactory;

    protected $table = 'lancamentos_atualizacao';

    /** Tipos que rendem juros; custas e despesas apenas corrigem. */
    public const TIPOS = ['debito', 'credito', 'custas', 'despesas'];

    protected $fillable = [
        'calculo_atualizacao_id', 'tipo', 'descricao',
        'valor_cents', 'data', 'data_inicio_juros', 'ordem',
    ];

    protected $casts = [
        'data' => 'date',
        'data_inicio_juros' => 'date',
        'valor_cents' => 'integer',
        'ordem' => 'integer',
    ];

    public function calculo(): BelongsTo
    {
        return $this->belongsTo(CalculoAtualizacao::class, 'calculo_atualizacao_id');
    }
}
