<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Marcos de saldo do NOSSO caixa em cada provedor — o ponto de partida a partir do qual o gasto é
 * descontado.
 *
 * Existe porque os dois provedores que consomem caixa nosso se comportam de formas OPOSTAS:
 *
 * - **RI Digital (ONR)**: o saldo é LIDO no portal ({@see \App\Services\Rpa\SaldoOnr}) — cada
 *   leitura custa uma corrida de browser, então tem cache curto, mas é a verdade.
 * - **InfoSimples**: **não existe endpoint de saldo**. A resposta traz o custo da chamada
 *   (`header.price`) e nada sobre o que sobrou. Só dá para DERIVAR: saldo informado no marco menos
 *   o que gastamos desde ele.
 *
 * Por isso a tabela guarda um MARCO, não um saldo corrente. Saldo corrente numa coluna viraria
 * mentira silenciosa no dia em que alguém recarregasse pelo painel do provedor e ninguém contasse
 * ao sistema. Marco + soma do ledger deixa explícito o quanto a estimativa é velha, e a tela mostra
 * "conferido há X dias" em vez de fingir precisão.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('provedor_saldos', function (Blueprint $table) {
            $table->id();

            $table->string('provedor', 40);

            // O valor CONFERIDO na origem no instante do marco — recarga ou conferência manual.
            $table->decimal('saldo_reais', 10, 2);

            // `recarga` (depositei) | `conferencia` (fui ver quanto tinha) | `ajuste` (correção)
            // | `mensalidade` (paguei a assinatura do mês).
            // A distinção importa: uma conferência que bate com a estimativa valida o ledger; uma
            // que diverge é sinal de gasto não contabilizado — chamada por fora, ou preço real
            // diferente do que a resposta declarou.
            $table->string('tipo', 20)->default('conferencia');

            // Diferença entre o estimado e o conferido no momento do marco. É o termômetro da
            // confiança no ledger; guardado para não se perder no recálculo.
            $table->decimal('divergencia_reais', 10, 2)->nullable();

            // Até quando o pagamento cobre — só a linha de `mensalidade` preenche. Provedor
            // cobrado por assinatura não tem saldo a derivar: a pergunta dele não é "quanto
            // ainda temos", é "até quando podemos consultar" (lote 629, 2026-09-13).
            $table->timestamp('valido_ate')->nullable();

            $table->foreignId('registrado_por_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('observacao')->nullable();

            // Quando o saldo valia esse valor NA ORIGEM — não é o `created_at`. Permite registrar
            // hoje uma recarga feita ontem sem que o gasto do intervalo seja contado duas vezes.
            $table->timestamp('referencia_em');
            $table->timestamps();

            // A consulta quente é sempre "qual o marco mais recente deste provedor".
            $table->index(['provedor', 'referencia_em']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('provedor_saldos');
    }
};
