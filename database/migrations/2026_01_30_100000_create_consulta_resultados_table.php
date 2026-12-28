<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Consultas, certidões e serviços de integração. */
return new class extends Migration
{
    public function up(): void
    {
        // Consultas, certidões e pendências.
        // A unicidade é por lote e alvo, com índices parciais para cada tipo de alvo.
        Schema::create('consulta_resultados', function (Blueprint $table) {
            $table->id();
            $table->foreignId('consulta_lote_id')->constrained('consulta_lotes')->cascadeOnDelete();
            $table->foreignId('participante_id')->nullable()->constrained('participantes')->nullOnDelete();
            $table->foreignId('cliente_id')->nullable()->constrained('clientes')->nullOnDelete();
            $table->jsonb('resultado_dados')->nullable();
            $table->string('status', 20)->default('pendente');
            $table->text('error_message')->nullable();
            $table->timestamp('consultado_em')->nullable();
            $table->timestamps();
            $table->string('alvo_tipo', 20)->nullable();
            $table->string('alvo_documento', 14)->nullable();

            $table->index('alvo_documento');
            $table->index(['consulta_lote_id', 'status']);
        });
        DB::unprepared(<<<'SQL'
            CREATE UNIQUE INDEX consulta_resultados_lote_cliente_uq
                ON consulta_resultados (consulta_lote_id, cliente_id)
                WHERE cliente_id IS NOT NULL;
            CREATE UNIQUE INDEX consulta_resultados_lote_participante_uq
                ON consulta_resultados (consulta_lote_id, participante_id)
                WHERE participante_id IS NOT NULL;
            SQL);

        Schema::create('consulta_pendencias', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')
                ->constrained('users', indexName: 'consulta_pendencias_user_id_fkey')->cascadeOnDelete();
            $table->string('tipo', 30)->default('consulta_cnpj');
            $table->bigInteger('referencia_id')->nullable();
            $table->string('fonte', 40);
            $table->string('alvo_tipo', 20)->nullable();
            $table->bigInteger('alvo_id')->nullable();
            $table->string('alvo_documento', 20)->nullable();
            $table->string('status', 20)->default('aguardando');
            $table->smallInteger('tentativas')->default(DB::raw('0'));
            $table->timestamp('proximo_reteste_em')->precision(null)->nullable();
            $table->timestamp('expira_em')->precision(null)->nullable();
            $table->decimal('valor_retido', 12, 2)->default(DB::raw('0'));
            $table->integer('ultimo_codigo')->nullable();
            $table->text('ultima_mensagem')->nullable();
            $table->text('motivo_encerramento')->nullable();
            $table->timestamp('encerrada_em')->precision(null)->nullable();
            $table->timestamp('notificada_em')->precision(null)->nullable();
            $table->timestamp('created_at')->precision(null)->nullable();
            $table->timestamp('updated_at')->precision(null)->nullable();

            $table->index('fonte');
            $table->index(['status', 'proximo_reteste_em']);
            $table->index(['user_id', 'status']);
        });
        DB::unprepared(<<<'SQL'
            CREATE UNIQUE INDEX consulta_pendencias_unica
                ON consulta_pendencias (referencia_id, alvo_tipo, alvo_id, fonte);
            SQL);

        Schema::create('certidoes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')
                ->constrained('users', indexName: 'certidoes_user_id_fkey')->cascadeOnDelete();
            $table->foreignId('cliente_id')->nullable()
                ->constrained('clientes', indexName: 'certidoes_cliente_id_fkey')->nullOnDelete();
            $table->foreignId('participante_id')->nullable()
                ->constrained('participantes', indexName: 'certidoes_participante_id_fkey')->nullOnDelete();
            $table->string('alvo_tipo', 20);
            $table->string('alvo_documento', 14);
            $table->string('tipo', 40);
            $table->string('orgao', 160)->nullable();
            $table->string('status', 40);
            $table->string('certidao_codigo', 120)->nullable();
            $table->date('emitida_em')->nullable();
            $table->date('valida_ate')->nullable();
            $table->string('validade_origem', 20)->nullable();
            $table->string('arquivo_path')->nullable();
            $table->foreignId('consulta_lote_id')->nullable()
                ->constrained('consulta_lotes', indexName: 'certidoes_consulta_lote_id_fkey')->nullOnDelete();
            $table->timestamp('created_at')->precision(null)->nullable();
            $table->timestamp('updated_at')->precision(null)->nullable();

            $table->unique(['user_id', 'alvo_tipo', 'alvo_documento', 'tipo']);
            $table->index(['user_id', 'valida_ate']);
        });

        Schema::create('certidao_pedidos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')
                ->constrained('users', indexName: 'certidao_pedidos_user_id_fkey')->cascadeOnDelete();
            $table->foreignId('cliente_id')->nullable()
                ->constrained('clientes', indexName: 'certidao_pedidos_cliente_id_fkey')->nullOnDelete();
            $table->foreignId('participante_id')->nullable()
                ->constrained('participantes', indexName: 'certidao_pedidos_participante_id_fkey')->nullOnDelete();
            $table->string('alvo_tipo', 20);
            $table->string('alvo_documento', 14);
            $table->string('tipo', 40);
            $table->string('slug_obter', 80)->nullable();
            $table->string('estado', 20)->default('solicitada');
            $table->jsonb('correlacao')->nullable();
            $table->smallInteger('tentativas')->default(DB::raw('0'));
            $table->timestamp('proxima_verificacao_em')->precision(null)->nullable();
            $table->string('status_certidao', 40)->nullable();
            $table->string('certidao_codigo', 120)->nullable();
            $table->string('arquivo_path')->nullable();
            $table->text('erro')->nullable();
            $table->foreignId('consulta_lote_id')->nullable()
                ->constrained('consulta_lotes', indexName: 'certidao_pedidos_consulta_lote_id_fkey')->nullOnDelete();
            $table->timestamp('solicitado_em')->precision(null)->nullable();
            $table->timestamp('concluido_em')->precision(null)->nullable();
            $table->timestamp('created_at')->precision(null)->nullable();
            $table->timestamp('updated_at')->precision(null)->nullable();
            $table->smallInteger('tentativas_tecnicas')->default(DB::raw('0'));
            $table->jsonb('resultado_bloco')->nullable();
            $table->string('entrega', 20)->default('protocolo');
            $table->json('alvo_contexto')->nullable();
            $table->timestamp('entregue_apos_estorno_em')->nullable();

            $table->index(['estado', 'proxima_verificacao_em'], 'certidao_pedidos_estado_prox_idx');
            $table->index(['user_id', 'alvo_documento', 'tipo'], 'certidao_pedidos_user_doc_tipo_idx');
        });

        Schema::create('certidao_emails_quarentena', function (Blueprint $table) {
            $table->id();
            $table->string('message_id')->nullable();
            $table->string('remetente')->nullable();
            $table->string('assunto', 500)->nullable();
            $table->text('resumo')->nullable();
            $table->string('anexo_path')->nullable();
            $table->string('motivo', 60);
            $table->timestamp('recebido_em')->precision(null)->nullable();
            $table->timestamp('resolvido_em')->precision(null)->nullable();
            $table->foreignId('resolvido_pedido_id')->nullable()
                ->constrained('certidao_pedidos', indexName: 'certidao_emails_quarentena_resolvido_pedido_id_fkey')
                ->nullOnDelete();
            $table->timestamp('created_at')->precision(null)->nullable();
            $table->timestamp('updated_at')->precision(null)->nullable();

            $table->unique('message_id', 'certidao_emails_quarentena_message_id_key');
            $table->index(['motivo', 'resolvido_em'], 'ceq_motivo_res');
        });

        Schema::create('consulta_publica_remocoes', function (Blueprint $table) {
            $table->id();
            $table->string('cnpj', 14);
            $table->string('nome_socio');
            $table->string('nome_canonico');
            $table->string('solicitante_nome');
            $table->string('solicitante_email');
            $table->string('relacao', 20);
            $table->text('mensagem')->nullable();
            $table->string('status', 20)->default('pendente');
            $table->text('resposta')->nullable();
            $table->foreignId('decidido_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decidido_em')->nullable();
            $table->ipAddress('ip')->nullable();
            $table->string('user_agent', 500)->nullable();
            $table->timestamps();

            $table->index(['cnpj', 'status']);
            $table->index('status');
        });

        // Kits e pautas.
        Schema::create('consulta_kits', function (Blueprint $table) {
            $table->id();
            $table->string('nome', 120);
            $table->string('slug', 60);
            $table->string('descricao')->nullable();
            $table->jsonb('fontes');
            $table->decimal('desconto_percentual', 5, 2)->default(DB::raw('0'));
            $table->boolean('ativo')->default(true);
            $table->integer('ordem')->default(0);
            $table->timestamp('created_at')->precision(null)->nullable();
            $table->timestamp('updated_at')->precision(null)->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users')->cascadeOnDelete();
            $table->boolean('sistema')->default(false);
            $table->decimal('preco_fixo', 8, 2)->nullable();
            $table->string('publico', 20)->default('todos');
            $table->bigInteger('pauta_id')->nullable();
            $table->timestamp('fontes_em')->nullable();

            $table->unique('slug', 'consulta_kits_slug_key');
            $table->index('pauta_id');
            $table->index(['user_id', 'ativo']);
        });

        Schema::create('consulta_kit_usuarios', function (Blueprint $table) {
            $table->id();
            $table->foreignId('kit_id')
                ->constrained('consulta_kits', indexName: 'consulta_kit_usuarios_kit_id_fkey')->cascadeOnDelete();
            $table->foreignId('user_id')
                ->constrained('users', indexName: 'consulta_kit_usuarios_user_id_fkey')->cascadeOnDelete();
            $table->timestamp('created_at')->precision(null)->nullable();
            $table->timestamp('updated_at')->precision(null)->nullable();

            $table->unique(['kit_id', 'user_id'], 'consulta_kit_usuarios_kit_user_unique');
        });

        Schema::create('consulta_perguntas', function (Blueprint $table) {
            $table->id();
            $table->string('chave', 80);
            $table->string('rotulo', 120);
            $table->string('texto');
            $table->string('eixo', 40);
            $table->string('tipo_pessoa', 2)->nullable();
            $table->string('uf', 2)->nullable();
            $table->jsonb('fontes')->default('[]');
            $table->jsonb('padrao')->default('[]');
            $table->string('cobertura', 20);
            $table->text('resposta')->nullable();
            $table->integer('ordem')->default(0);
            $table->boolean('ativo')->default(true);
            $table->timestamps();
        });
        DB::statement('CREATE UNIQUE INDEX consulta_perguntas_chave_unique ON consulta_perguntas (chave)');

        Schema::create('consulta_pautas', function (Blueprint $table) {
            $table->id();
            $table->string('chave', 60);
            $table->string('rotulo', 120);
            $table->string('texto')->nullable();
            $table->string('tipo_pessoa', 2)->nullable();
            $table->integer('ordem')->default(0);
            $table->boolean('ativo')->default(true);
            $table->timestamps();
        });
        DB::statement('CREATE UNIQUE INDEX consulta_pautas_chave_unique ON consulta_pautas (chave)');

        Schema::create('consulta_pauta_perguntas', function (Blueprint $table) {
            $table->foreignId('pauta_id')
                ->constrained('consulta_pautas', indexName: 'consulta_pauta_perguntas_pauta_id_fkey')
                ->cascadeOnDelete();
            $table->string('pergunta_chave', 80);
            $table->integer('ordem')->default(0);

            $table->index(['pauta_id', 'ordem']);
        });

        // Fontes, provedores e integrações.
        DB::unprepared(<<<'SQL'
            CREATE TABLE fonte_chamadas (
                id bigserial PRIMARY KEY,
                provedor varchar(40) NOT NULL,
                slug varchar(120) NOT NULL,
                fonte_chave varchar(80),
                status varchar(30),
                code integer,
                duracao_ms integer NOT NULL,
                consulta_lote_id bigint,
                origem varchar(30),
                created_at timestamp(0) NOT NULL,
                CONSTRAINT fonte_chamadas_duracao_ms_check CHECK (duracao_ms >= 0)
            );
            CREATE INDEX fonte_chamadas_consulta_lote_id_index ON fonte_chamadas (consulta_lote_id);
            CREATE INDEX fonte_chamadas_fonte_chave_created_at_index ON fonte_chamadas (fonte_chave, created_at);
            SQL);

        Schema::create('fonte_saude_eventos', function (Blueprint $table) {
            $table->id();
            $table->string('chave');
            $table->string('tipo', 12);
            $table->string('status_de', 20)->nullable();
            $table->string('status_para', 20)->nullable();
            $table->integer('codigo')->nullable();
            $table->boolean('billable')->nullable();
            $table->string('alvo_hash', 16)->nullable();
            $table->string('alvo_mascarado', 20)->nullable();
            $table->text('motivo')->nullable();
            $table->timestamp('created_at')->precision(null)->nullable();

            $table->index(['chave', 'created_at']);
            $table->index('chave');
            $table->index(['tipo', 'created_at']);
        });

        Schema::create('fonte_precos', function (Blueprint $table) {
            $table->id();
            $table->string('chave', 40);
            $table->decimal('preco', 8, 2);
            $table->boolean('ativo')->default(true);
            $table->timestamps();

            $table->unique('chave', 'fonte_precos_chave_key');
        });

        Schema::create('provedor_pedidos_represados', function (Blueprint $table) {
            $table->id();
            $table->string('provedor', 40);
            $table->string('operacao', 80);
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('referencia_tipo', 40)->nullable();
            $table->bigInteger('referencia_id')->nullable();
            $table->json('payload');
            $table->string('descricao')->nullable();
            $table->decimal('custo_estimado', 10, 2)->default(0);
            $table->string('status', 20)->default('aguardando_credito');
            $table->smallInteger('tentativas')->default(0);
            $table->integer('ultimo_codigo')->nullable();
            $table->text('ultima_mensagem')->nullable();
            $table->string('numero_pedido', 60)->nullable();
            $table->timestamp('processado_em')->nullable();
            $table->timestamp('notificado_usuario_em')->nullable();
            $table->timestamps();

            $table->index(['provedor', 'status']);
            $table->index(['referencia_tipo', 'referencia_id']);
            $table->index(['user_id', 'status']);
        });

        Schema::create('provedor_custos', function (Blueprint $table) {
            $table->id();
            $table->string('provedor', 40);
            $table->string('slug', 120);
            $table->string('fonte_chave', 80)->nullable();
            $table->decimal('custo_reais', 10, 4);
            $table->boolean('billable')->nullable();
            $table->integer('code')->nullable();
            $table->string('status', 30)->nullable();
            $table->foreignId('account_id')->nullable()->constrained('accounts')->nullOnDelete();
            $table->bigInteger('consulta_lote_id')->nullable();
            $table->string('origem', 30)->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->decimal('preco_cliente_reais', 10, 4)->nullable();

            $table->index('consulta_lote_id');
            $table->index(['fonte_chave', 'created_at']);
            $table->index(['provedor', 'created_at']);
        });

        Schema::create('provedor_saldos', function (Blueprint $table) {
            $table->id();
            $table->string('provedor', 40);
            $table->decimal('saldo_reais', 10, 2);
            $table->string('tipo', 20)->default('conferencia');
            $table->decimal('divergencia_reais', 10, 2)->nullable();
            $table->foreignId('registrado_por_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('observacao')->nullable();
            $table->timestamp('referencia_em');
            $table->timestamps();
            $table->timestamp('valido_ate')->nullable();

            $table->index(['provedor', 'referencia_em']);
        });

        Schema::create('integracao_statuses', function (Blueprint $table) {
            $table->id();
            $table->string('chave');
            $table->string('nome');
            $table->string('grupo', 20);
            $table->smallInteger('ordem')->default(0);
            $table->string('status', 20)->default('operacional');
            $table->text('mensagem')->nullable();
            $table->foreignId('atualizado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->string('origem', 10)->default('auto');
            $table->text('motivo_auto')->nullable();
            $table->timestamp('detectado_em')->precision(null)->nullable();
            $table->timestamp('fixado_ate')->precision(null)->nullable();
            $table->jsonb('limiares')->nullable();
            $table->string('familia', 40)->nullable();
            $table->date('previsao_disponibilidade_em')->nullable();

            $table->unique('chave');
            $table->index('familia');
            $table->index('grupo');
            $table->index('status');
        });

        Schema::create('sollos_faturamento_diario', function (Blueprint $table) {
            $table->date('dia_utc');
            $table->decimal('total_reais', 12, 2);

            $table->primary('dia_utc');
        });

        Schema::create('api_idempotencias', function (Blueprint $table) {
            $table->id();
            $table->foreignId('account_id')->constrained('accounts')->cascadeOnDelete();
            $table->string('endpoint', 120);
            $table->string('chave');
            $table->string('payload_hash', 64);
            $table->smallInteger('status_http')->nullable();
            $table->text('corpo')->nullable();
            $table->timestamp('expira_em');
            $table->timestamps();

            $table->unique(['account_id', 'endpoint', 'chave']);
            $table->index('expira_em');
        });

        Schema::create('suporte_atendimentos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('titular_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('consulta_lote_id')->nullable()->constrained('consulta_lotes')->nullOnDelete();
            $table->string('categoria', 32);
            $table->string('assunto', 150);
            $table->string('status', 24)->default('em_andamento');
            $table->foreignId('resolvido_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('resolvido_em')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'status', 'id']);
            $table->index(['status', 'id']);
        });
        Schema::create('suporte_mensagens', function (Blueprint $table) {
            $table->id();
            $table->foreignId('atendimento_id')->constrained('suporte_atendimentos')->cascadeOnDelete();
            $table->foreignId('autor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->boolean('equipe')->default(false);
            $table->text('texto');
            $table->string('anexo')->nullable();
            $table->string('anexo_nome')->nullable();
            $table->timestamps();
            $table->index(['atendimento_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('suporte_mensagens');
        Schema::dropIfExists('suporte_atendimentos');
        Schema::dropIfExists('api_idempotencias');
        Schema::dropIfExists('sollos_faturamento_diario');
        Schema::dropIfExists('integracao_statuses');
        Schema::dropIfExists('provedor_saldos');
        Schema::dropIfExists('provedor_custos');
        Schema::dropIfExists('provedor_pedidos_represados');
        Schema::dropIfExists('fonte_precos');
        Schema::dropIfExists('fonte_saude_eventos');
        Schema::dropIfExists('fonte_chamadas');
        Schema::dropIfExists('consulta_pauta_perguntas');
        Schema::dropIfExists('consulta_pautas');
        Schema::dropIfExists('consulta_perguntas');
        Schema::dropIfExists('consulta_kit_usuarios');
        Schema::dropIfExists('consulta_kits');
        Schema::dropIfExists('consulta_publica_remocoes');
        Schema::dropIfExists('certidao_emails_quarentena');
        Schema::dropIfExists('certidao_pedidos');
        Schema::dropIfExists('certidoes');
        Schema::dropIfExists('consulta_pendencias');
        Schema::dropIfExists('consulta_resultados');
    }
};
