<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Teor do ato como COLUNA, e não concatenado no `texto`.
 *
 * 🔴 `ProcessoMovimentacao::hashDe($data, $texto)` é a identidade da movimentação. O teor do eproc
 * chega por uma requisição SEPARADA (`acessar_documento_publico`), que pode falhar. Concatená-lo no
 * `texto` faria o mesmo ato nascer com hash diferente conforme a busca do documento tivesse dado
 * certo — e o processo ganharia a linha duplicada, uma com teor e outra sem, sem erro nenhum.
 *
 * Com coluna própria a identidade fica no que o tribunal publicou (data + descrição) e o teor vira
 * enriquecimento: chega depois, atualiza a linha existente, e some sem levar o ato junto.
 *
 * O e-SAJ continua trazendo o teor DENTRO do texto (é assim que o portal publica) — esta coluna
 * não o substitui, atende a origem que entrega o documento à parte.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('processo_movimentacoes', function (Blueprint $tabela) {
            $tabela->text('teor')->nullable()->after('texto');
        });
    }

    public function down(): void
    {
        Schema::table('processo_movimentacoes', function (Blueprint $tabela) {
            $tabela->dropColumn('teor');
        });
    }
};
