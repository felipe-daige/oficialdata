<?php

use App\Support\Monitoramento\PlanoCatalog;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Planos, lotes e histórico do monitoramento. */
return new class extends Migration
{
    public function up(): void
    {
        // Planos e assinaturas de monitoramento. O campo custo_creditos guarda o preço em reais.
        Schema::create('monitoramento_planos', function (Blueprint $table) {
            $table->id();
            $table->string('codigo');
            $table->string('nome');
            $table->text('descricao');
            $table->json('consultas_incluidas');
            $table->jsonb('etapas')->nullable();
            $table->decimal('custo_creditos', 14, 2);
            $table->boolean('is_gratuito')->default(false);
            $table->boolean('is_active')->default(true);
            $table->integer('ordem')->default(0);
            $table->timestamps();

            $table->unique('codigo');
        });

        DB::table('monitoramento_planos')->insertOrIgnore(
            array_map(function (array $plano) {
                return array_merge($plano, [
                    'consultas_incluidas' => json_encode($plano['consultas_incluidas'], JSON_UNESCAPED_UNICODE),
                    'etapas' => json_encode($plano['etapas'], JSON_UNESCAPED_UNICODE),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }, PlanoCatalog::definitions())
        );

        Schema::create('monitoramento_assinaturas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('participante_id')->nullable()->constrained('participantes')->cascadeOnDelete();
            $table->foreignId('plano_id')->nullable()->constrained('monitoramento_planos');
            $table->enum('status', ['ativo', 'pausado', 'cancelado'])->default('ativo');
            $table->integer('frequencia_dias')->default(30);
            $table->timestamp('proxima_execucao_em')->nullable();
            $table->timestamp('ultima_execucao_em')->nullable();
            $table->timestamps();
            $table->foreignId('cliente_id')->nullable()
                ->constrained('clientes', indexName: 'monitoramento_assinaturas_cliente_id_fkey')->cascadeOnDelete();
            $table->foreignId('grupo_id')->nullable()
                ->constrained('participantes_grupos', indexName: 'monitoramento_assinaturas_grupo_id_fkey')
                ->cascadeOnDelete();
            $table->string('pausada_motivo')->nullable();
            $table->jsonb('fontes')->nullable();
            $table->text('sensivel_finalidade')->nullable();
            $table->string('sensivel_base_legal')->nullable();
            $table->timestamp('sensivel_declarado_em')->nullable();
            $table->string('modo', 20)->default('frequencia');
            $table->timestamp('tentativas_desde')->nullable();

            $table->unique(['participante_id', 'plano_id']);
        });
        DB::unprepared(<<<'SQL'
            CREATE UNIQUE INDEX monitoramento_assinaturas_cliente_id_plano_id_unique
                ON monitoramento_assinaturas (cliente_id, plano_id);
            CREATE UNIQUE INDEX monitoramento_assinaturas_grupo_id_plano_id_unique
                ON monitoramento_assinaturas (grupo_id, plano_id);
            SQL);

        // Lotes e consultas vinculadas às assinaturas.
        Schema::create('consulta_lotes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('cliente_id')->nullable()->constrained('clientes')->nullOnDelete();
            $table->foreignId('plano_id')->nullable()->constrained('monitoramento_planos')->restrictOnDelete();
            $table->string('status', 20)->default('pendente');
            $table->integer('total_participantes');
            $table->decimal('creditos_cobrados', 14, 2)->default(DB::raw('0'));
            $table->string('tab_id', 36)->nullable();
            $table->jsonb('resultado_resumo')->nullable();
            $table->string('error_code', 50)->nullable();
            $table->text('error_message')->nullable();
            $table->timestamp('processado_em')->nullable();
            $table->timestamps();
            $table->jsonb('fontes_selecionadas')->nullable();
            $table->text('sensivel_finalidade')->nullable();
            $table->string('sensivel_base_legal')->nullable();
            $table->timestamp('sensivel_declarado_em')->precision(null)->nullable();
            $table->string('origem', 20)->nullable()->default(DB::raw('NULL::character varying'));

            $table->index('origem');
            $table->index('tab_id');
            $table->index(['user_id', 'status']);
        });

        Schema::create('consulta_lote_participantes', function (Blueprint $table) {
            $table->foreignId('consulta_lote_id')->constrained('consulta_lotes')->cascadeOnDelete();
            $table->foreignId('participante_id')->constrained('participantes')->cascadeOnDelete();
            $table->timestamp('created_at')->useCurrent();

            $table->primary(['consulta_lote_id', 'participante_id']);
        });

        Schema::create('monitoramento_consultas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('participante_id')->nullable()->constrained('participantes')->cascadeOnDelete();
            $table->foreignId('plano_id')->nullable()->constrained('monitoramento_planos');
            $table->foreignId('assinatura_id')->nullable()
                ->constrained('monitoramento_assinaturas')->nullOnDelete();
            $table->enum('tipo', ['assinatura', 'avulso']);
            $table->enum('status', ['pendente', 'processando', 'sucesso', 'erro'])->default('pendente');
            $table->json('resultado')->nullable();
            $table->enum('situacao_geral', ['regular', 'atencao', 'irregular'])->nullable();
            $table->boolean('tem_pendencias')->default(false);
            $table->date('proxima_validade')->nullable();
            $table->decimal('creditos_cobrados', 14, 2)->default(DB::raw('0'));
            $table->string('error_code')->nullable();
            $table->text('error_message')->nullable();
            $table->timestamp('executado_em')->nullable();
            $table->timestamps();
            $table->foreignId('cliente_id')->nullable()
                ->constrained('clientes', indexName: 'monitoramento_consultas_cliente_id_fkey')->cascadeOnDelete();
            $table->foreignId('parent_consulta_id')->nullable()
                ->constrained('monitoramento_consultas', indexName: 'monitoramento_consultas_parent_consulta_id_fkey')
                ->nullOnDelete();
            $table->foreignId('consulta_lote_id')->nullable()
                ->constrained('consulta_lotes', indexName: 'monitoramento_consultas_consulta_lote_id_fkey')
                ->nullOnDelete();
            $table->foreignId('grupo_id')->nullable()
                ->constrained('participantes_grupos', indexName: 'monitoramento_consultas_grupo_id_fkey')
                ->cascadeOnDelete();

            $table->index('consulta_lote_id', 'monitoramento_consultas_lote_idx');
            $table->index('parent_consulta_id', 'monitoramento_consultas_parent_idx');
            $table->index('proxima_validade');
            $table->index('situacao_geral');
            $table->index('tem_pendencias');
        });

        // Uma leitura por pessoa e ocorrência, inclusive para vencimentos sem alerta na Central.
        Schema::create('monitoramento_leituras', function (Blueprint $table) {
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('assinatura_id')->constrained('monitoramento_assinaturas')->cascadeOnDelete();
            $table->string('mudanca', 64);
            $table->timestamp('visto_em');
            $table->jsonb('vencimento')->nullable();
            $table->primary(['user_id', 'assinatura_id', 'mudanca']);
            $table->index('assinatura_id');
        });

        // Alertas e histórico das execuções.
        Schema::create('alertas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('cliente_id')->nullable()->constrained('clientes')->nullOnDelete();
            $table->foreignId('participante_id')->nullable()->constrained('participantes')->nullOnDelete();
            $table->bigInteger('importacao_id')->nullable();
            $table->string('tipo', 50);
            $table->string('categoria', 30);
            $table->string('severidade', 10);
            $table->string('titulo');
            $table->text('descricao');
            $table->integer('total_afetados')->default(0);
            $table->jsonb('detalhes')->nullable();
            $table->string('status', 20)->default('ativo');
            $table->smallInteger('prioridade')->default(0);
            $table->text('notas')->nullable();
            $table->timestamp('notificado_em')->nullable();
            $table->timestamp('visto_em')->nullable();
            $table->timestamp('resolvido_em')->nullable();
            $table->string('hash', 64);
            $table->timestamps();
            $table->decimal('valor_risco', 15, 2)->default(0);
            $table->date('vence_em')->nullable();

            $table->unique(['user_id', 'hash']);
            $table->index('cliente_id');
            $table->index(['user_id', 'categoria']);
            $table->index(['user_id', 'severidade']);
            $table->index(['user_id', 'status']);
        });

        Schema::create('alerta_auditorias', function (Blueprint $table) {
            $table->id();
            $table->foreignId('alerta_id')->constrained('alertas')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('acao', 20);
            $table->string('de_status', 20)->nullable();
            $table->string('para_status', 20)->nullable();
            $table->string('ator_nome', 120)->nullable();
            $table->text('notas')->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index(['alerta_id', 'created_at']);
            $table->index(['user_id', 'created_at']);
        });

        // O tipo determina se alvo_id aponta para um processo, uma parte ou uma OAB.
        Schema::create('monitoramento_execucoes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('tipo', 16);
            $table->bigInteger('alvo_id');
            $table->string('alvo_rotulo')->nullable();
            $table->string('fonte_chave', 100)->nullable();
            $table->string('desfecho', 32);
            $table->integer('novidades')->default(0);
            $table->jsonb('detalhes')->nullable();
            $table->timestamp('created_at');
            $table->decimal('valor_cobrado', 10, 2)->nullable();
            $table->decimal('valor_estornado', 10, 2)->default(0);
            $table->string('cobranca', 24)->nullable();
            $table->integer('duracao_ms')->nullable();
            $table->decimal('custo_provedor', 10, 4)->nullable();

            $table->index('created_at');
            $table->index(['tipo', 'alvo_id']);
            $table->index(['user_id', 'created_at']);
        });

        Schema::create('monitoramento_encerramentos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('tipo', 16);
            $table->bigInteger('alvo_id');
            $table->string('alvo_rotulo')->nullable();
            $table->timestamp('iniciado_em')->nullable();
            $table->timestamp('encerrado_em');
            $table->bigInteger('encerrado_por')->nullable();

            $table->index(['tipo', 'alvo_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('monitoramento_encerramentos');
        Schema::dropIfExists('monitoramento_execucoes');
        Schema::dropIfExists('alerta_auditorias');
        Schema::dropIfExists('alertas');
        Schema::dropIfExists('monitoramento_leituras');
        Schema::dropIfExists('monitoramento_consultas');
        Schema::dropIfExists('consulta_lote_participantes');
        Schema::dropIfExists('consulta_lotes');
        Schema::dropIfExists('monitoramento_assinaturas');
        Schema::dropIfExists('monitoramento_planos');
    }
};
