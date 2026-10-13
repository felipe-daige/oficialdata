<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Atualização de débito judicial (correção monetária + juros + multa + honorários).
 * Portado do jusdock; ver docs/produtos/calculos/atualizacao-judicial.md.
 *
 * Divergências deliberadas do schema de origem:
 * - `tenant_id` → `user_id`. Aqui não existe tenancy por global scope; a chave é
 *   users.id filtrada explicitamente, com AccountContext apresentando o owner
 *   aos fluxos de /app. Trazer o trait PertenceAoTenant do jusdock vazaria ou
 *   travaria — não há `tenant_id` em lugar nenhum deste banco.
 * - `processo_id` → `cliente_id`. Não existe model Processo aqui; o vínculo é
 *   com o cliente atendido, e continua OPCIONAL (cálculo avulso é válido).
 *   O número do processo segue em `numero_processo`, texto livre.
 * - As 8 migrations incrementais do jusdock entram colapsadas no schema final.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('calculos_honorario', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('cliente_id')->nullable()->constrained('clientes')->nullOnDelete();

            $table->jsonb('rascunho')->nullable();
            $table->uuid('chave_rascunho')->nullable();
            $table->unsignedInteger('revisao')->default(0);
            $table->unique(['user_id', 'chave_rascunho']);

            $table->string('titulo');
            $table->string('numero_processo')->nullable();
            $table->text('descricao_causa')->nullable();
            $table->string('parte_autora')->nullable();
            $table->string('parte_re')->nullable();
            $table->text('observacoes')->nullable();

            // Valor único da tela simples. Quando há lançamentos, eles mandam;
            // este campo vira o débito único de compatibilidade (ver montarMemoria).
            $table->unsignedBigInteger('valor_causa_base_cents')->default(0);
            $table->date('data_base')->nullable();

            // Regime de correção + parâmetros escalares (1 fase implícita).
            $table->string('regime')->nullable();          // taxa_legal | tema810 | selic_pura | ipca_puro | personalizado
            $table->string('indice_correcao')->nullable(); // ipca | ipcae | selic | tr | ...
            $table->date('data_correcao')->nullable();     // "corrigir até"
            $table->decimal('juros_taxa_mensal', 5, 2)->nullable();
            $table->boolean('juros_composto')->default(false);
            // Timeline do regime personalizado. jsonb: consultado por conteúdo em
            // auditoria de cálculo; a 1ª fase tem data_inicio null (aberta).
            $table->jsonb('fases')->nullable();

            $table->decimal('multa_pct', 5, 2)->nullable();
            $table->boolean('multa_sobre_juros')->default(true);
            $table->boolean('honorarios_sobre_multa')->default(false);

            // Sucumbenciais e contratados são INDEPENDENTES — nunca um entra na
            // base do outro. Cada um é percentual OU fixo.
            $table->string('tipo_sucumbenciais')->default('percentual');
            $table->decimal('pct_sucumbenciais', 5, 2)->nullable();
            $table->unsignedBigInteger('sucumbenciais_fixo_cents')->nullable();
            $table->string('tipo_contratados')->default('percentual');
            $table->decimal('pct_contratados', 5, 2)->nullable();
            $table->unsignedBigInteger('contratados_fixo_cents')->nullable();

            // Honorários do cumprimento de sentença (art. 523 §1º CPC) — terceira verba,
            // independente das duas acima. Ver docs/produtos/calculos/assistente.md.
            $table->decimal('pct_cumprimento', 5, 2)->nullable();

            // Respostas do assistente em etapas ({versao, fluxo, etapa, respostas}). Null = cálculo
            // montado (ou editado) no modo avançado, que reabre no editor completo.
            $table->jsonb('respostas_assistente')->nullable();

            $table->timestamps();
            $table->index(['user_id', 'updated_at']);
            $table->index(['user_id', 'cliente_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('calculos_honorario');
    }
};
