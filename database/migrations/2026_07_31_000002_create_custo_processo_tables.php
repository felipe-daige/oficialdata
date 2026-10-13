<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Cálculo de Custo de Processo: quanto o escritório GASTA para tocar um processo
 * ao longo de um período. Calculadora irmã — e independente — da Atualização de
 * Débito Judicial (calculos_atualizacao), que responde outra pergunta (quanto
 * vale hoje um valor de outra data). Ver docs/produtos/calculos/custo-processo.md.
 *
 * Princípio do schema, cravado por decisão de produto: a calculadora NÃO infere
 * nada sobre o escritório. Não há taxa de ocupação, não há rateio automático de
 * overhead por hora faturável, não há custo-hora derivado de encargos. O usuário
 * informa quanto custa cada coisa; a tabela só guarda o que ele digitou e o motor
 * multiplica pelo tempo. Por isso `valor_unit_cents` é entrada, nunca derivado.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('calculos_custo_processo', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('cliente_id')->nullable()->constrained('clientes')->nullOnDelete();

            $table->jsonb('rascunho')->nullable();
            $table->uuid('chave_rascunho')->nullable();
            $table->unsignedInteger('revisao')->default(0);
            $table->unique(['user_id', 'chave_rascunho']);

            $table->string('titulo');
            $table->string('numero_processo')->nullable();
            $table->text('descricao')->nullable();
            $table->text('observacoes')->nullable();

            // Período do processo. Toda linha de custo é multiplicada por ele
            // (ou por um recorte dele, via mes_inicio/meses do item).
            $table->unsignedInteger('duracao_meses')->default(12);

            // Multiplicadores de tempo EDITÁVEIS e visíveis na tela. Escondidos,
            // o total não bate com a conta de cabeça do usuário e ele perde a
            // confiança no número — 21 e 4,33 são default, não regra.
            $table->unsignedSmallInteger('dias_uteis_mes')->default(21);
            $table->decimal('semanas_mes', 5, 2)->default(4.33);

            // Snapshot dos totais para a listagem não precisar rodar o motor por
            // linha. Aqui isso é seguro (o cálculo é aritmética pura, sem fonte
            // externa); a irmã não faz isso porque depende de série de índice.
            $table->unsignedBigInteger('total_cents')->default(0);
            $table->unsignedBigInteger('total_reembolsavel_cents')->default(0);

            $table->timestamps();
            $table->index(['user_id', 'updated_at']);
            $table->index(['user_id', 'cliente_id']);
        });

        Schema::create('itens_custo_processo', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('calculo_custo_processo_id')
                ->constrained('calculos_custo_processo')
                ->cascadeOnDelete();

            // equipe | escritorio | deslocamento | judicial | outros
            $table->string('categoria');
            $table->string('descricao');

            // hora | recorrente | avulso — decide QUAIS campos abaixo valem:
            //   hora       → quantidade (pessoas) × horas × frequencia × meses
            //   recorrente → quantidade × valor mensal × meses
            //   avulso     → quantidade × valor
            $table->string('tipo');

            $table->decimal('quantidade', 10, 2)->default(1);
            $table->decimal('horas', 10, 2)->default(0);
            $table->string('frequencia')->nullable(); // dia | semana | mes | total

            $table->unsignedBigInteger('valor_unit_cents')->default(0);

            // Recorte do período. `meses` null = vai até o fim do processo. Sem
            // isso o perito de 2 meses seria cobrado pelos 48 do processo.
            $table->unsignedInteger('mes_inicio')->default(1);
            $table->unsignedInteger('meses')->nullable();

            // Único ponto onde o usuário diz quanto DESTE custo é deste processo
            // (o aluguel não é 100% de um caso só). É botão que ele gira, não
            // inferência da calculadora.
            $table->decimal('alocacao_pct', 5, 2)->default(100);

            // Custas adiantadas saem do caixa mas voltam: separar custo real de
            // caixa que sai é coluna, não cálculo à parte.
            $table->boolean('reembolsavel')->default(false);

            $table->unsignedInteger('ordem')->default(0);

            $table->timestamps();
            $table->index(['calculo_custo_processo_id', 'ordem']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('itens_custo_processo');
        Schema::dropIfExists('calculos_custo_processo');
    }
};
