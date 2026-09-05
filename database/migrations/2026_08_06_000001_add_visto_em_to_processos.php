<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * `visto_em`: a última vez que o USUÁRIO abriu este processo.
 *
 * O badge "N novas" do acervo contava movimentação com `notificada_em IS NULL` — que o notificador
 * preenche na própria varredura das 6h. Na prática o contador zerava HORAS antes do digest das 18h
 * chegar ao e-mail: o usuário clicava "Ver os processos" e via uma listagem idêntica à de ontem.
 * Medido em produção: 411 movimentações, 0 com `notificada_em` nulo.
 *
 * "Avisado" e "visto" são fatos diferentes e precisam de colunas diferentes. `notificada_em`
 * continua sendo a dedup entre canais (não repetir e-mail); `visto_em` é o que a TELA usa.
 *
 * Backfill no INÍCIO DO DIA, e não em `now()`:
 *  - sem backfill nenhum, todo processo do acervo estrearia o badge com a trilha histórica
 *    inteira (178 movimentações num só, no smoke do TRT) — ruído que ensina o usuário a ignorar
 *    justamente o marcador que existe para chamar atenção;
 *  - com `now()`, a varredura das 6h de HOJE entraria já marcada como lida, e o primeiro dia da
 *    correção engoliria exatamente as novidades cujo digest o usuário tem na caixa de entrada.
 *
 * Meia-noite de hoje é a única fronteira que satisfaz as duas: o dia corrente aparece, o
 * histórico não.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('processos', function (Blueprint $table) {
            $table->timestamp('visto_em')->nullable()->after('ultima_verificacao_em');
        });

        DB::table('processos')->update(['visto_em' => now()->startOfDay()]);
    }

    public function down(): void
    {
        Schema::table('processos', function (Blueprint $table) {
            $table->dropColumn('visto_em');
        });
    }
};
