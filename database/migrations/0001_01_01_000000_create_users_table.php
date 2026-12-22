<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Autenticação, infraestrutura, contas e colaboração. */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('CREATE EXTENSION IF NOT EXISTS pg_trgm');
        DB::statement('CREATE EXTENSION IF NOT EXISTS unaccent');

        // Usuários e autenticação. No PostgreSQL, precision(null) mantém as frações
        // de segundo de timestamp. O padrão do Blueprint é timestamp(0).
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('sobrenome');
            $table->string('telefone');
            $table->string('email');
            $table->timestamp('email_verified_at')->nullable();
            $table->string('pending_email')->nullable();
            $table->string('password');
            $table->string('remember_token', 100)->nullable();
            $table->decimal('credits', 12, 2)->default(0);
            $table->string('empresa')->nullable();
            $table->string('cargo')->nullable();
            $table->string('cnpj', 14)->nullable();
            $table->string('faturamento_anual')->nullable();
            $table->string('desafio_principal')->nullable();
            $table->timestamp('terms_accepted_at')->nullable();
            $table->boolean('marketing_opt_in')->default(false);
            $table->timestamp('marketing_opt_in_at')->nullable();
            $table->timestamp('deletion_requested_at')->nullable();
            $table->string('terms_version')->nullable();
            $table->string('privacy_version')->nullable();
            $table->timestamp('anonimizado_em')->nullable();
            $table->boolean('is_admin')->default(false);
            $table->boolean('trial_used')->default(false);
            $table->timestamp('trial_started_at')->nullable();
            $table->timestamp('trial_expires_at')->nullable();
            $table->decimal('trial_credits_granted', 12, 2)->default(0);
            $table->decimal('trial_credits_remaining', 12, 2)->default(0);
            $table->decimal('trial_credits_expired', 12, 2)->default(0);
            $table->string('trial_source')->nullable();
            $table->boolean('alertas_operacionais')->default(true);
            $table->boolean('alertas_monitoramento')->default(true);
            $table->boolean('resumo_periodico')->default(true);
            $table->string('alertas_severidade_minima')->default('media');
            $table->string('resumo_frequencia')->default('semanal');
            $table->timestamp('ultimo_resumo_em')->nullable();
            $table->jsonb('dashboard_prefs')->nullable();
            $table->timestamps();
            $table->timestamp('bloqueado_em')->nullable();
            $table->string('desafio_secundario', 100)->nullable();
            $table->string('persona', 20)->nullable();
            $table->string('cpf', 11)->nullable();
            $table->string('agenda_token', 64)->nullable();
            $table->timestamp('agenda_token_em')->nullable();
            $table->string('alertas_monitoramento_cadencia', 10)->default('imediato');
            $table->timestamp('ultimo_resumo_monitoramento_em')->nullable();
            $table->timestamp('ultimo_relatorio_vigilancia_em')->nullable();
            $table->string('persona_outro', 120)->nullable();
            $table->string('volume_consultas_mes', 20)->nullable();
            $table->string('objetivo_inicial', 40)->nullable();
            $table->string('alertas_certidao_antecedencia', 20)->nullable();
            $table->string('alertas_certidao_pos_vencimento', 20)->nullable();
            $table->string('perfil', 20)->default('cliente');
            $table->boolean('email_consulta_concluida')->default(false);
            $table->boolean('password_change_required')->default(false);
            $table->string('oab_numero', 10)->nullable();
            $table->char('oab_uf', 2)->nullable();
            $table->string('origem_cadastro', 20)->nullable();
            $table->jsonb('origem_utm')->nullable();
            $table->timestamp('bonus_expira_em')->nullable();
            $table->boolean('whatsapp_avisos')->default(true);
            $table->boolean('avisos_admin_email')->default(true);
            // O padrão numérico 0 tem expressão de catálogo distinta de '0'::numeric.
            $table->decimal('credito_campanha_restante', 10, 2)->default(DB::raw('0'));
            $table->timestamp('credito_campanha_expira_em')->precision(null)->nullable();
            $table->decimal('credito_campanha_concedido', 10, 2)->default(DB::raw('0'));
            $table->decimal('credito_campanha_expirado', 10, 2)->default(DB::raw('0'));
            $table->decimal('credito_campanha_estornado', 10, 2)->default(DB::raw('0'));
            $table->timestamp('telefone_verificado_em')->precision(null)->nullable();
            $table->timestamp('exige_celular_em')->precision(null)->nullable();
            $table->timestamp('suspeita_em')->precision(null)->nullable();
            $table->string('suspeita_motivo', 500)->nullable();
            $table->bigInteger('suspeita_por')->nullable();

            $table->unique('agenda_token');
            $table->unique('email');
            $table->index('perfil');
        });

        Schema::create('password_reset_tokens', function (Blueprint $table) {
            $table->string('email');
            $table->string('token');
            $table->timestamp('created_at')->nullable();

            $table->primary('email');
        });

        Schema::create('sessions', function (Blueprint $table) {
            $table->string('id');
            $table->bigInteger('user_id')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->text('payload');
            $table->integer('last_activity');

            $table->primary('id');
            $table->index('last_activity');
            $table->index('user_id');
        });

        Schema::create('personal_access_tokens', function (Blueprint $table) {
            $table->id();
            $table->string('tokenable_type');
            $table->bigInteger('tokenable_id');
            $table->text('name');
            $table->string('token', 64);
            $table->text('abilities')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
            $table->string('prefixo', 24)->nullable();
            $table->string('ultimos4', 4)->nullable();
            $table->foreignId('criado_por_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('token_cifrado')->nullable();

            $table->unique('token');
            $table->index('expires_at');
            $table->index(['tokenable_type', 'tokenable_id']);
        });

        Schema::create('consent_logs', function (Blueprint $table) {
            $table->id();
            $table->bigInteger('user_id');
            $table->string('tipo');
            $table->string('acao');
            $table->boolean('valor')->nullable();
            $table->string('versao')->nullable();
            $table->string('ip', 64)->nullable();
            $table->string('user_agent', 500)->nullable();
            $table->timestamp('created_at')->precision(null)->nullable();

            $table->index('user_id');
        });

        Schema::create('usuario_estados', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('estado', 40);
            $table->timestamp('entrou_em');
            $table->timestamp('saiu_em')->nullable();
            $table->jsonb('motivo')->nullable();
            $table->integer('prioridade')->default(0);
            $table->timestamps();

            $table->index(['estado', 'saiu_em']);
            $table->index(['user_id', 'saiu_em']);
        });
        DB::unprepared(<<<'SQL'
            CREATE UNIQUE INDEX usuario_estados_um_aberto_por_usuario
                ON usuario_estados (user_id)
                WHERE saiu_em IS NULL;
            SQL);

        // As duas cópias do esquema de referência são vazias e não herdam chaves nem padrões.
        DB::unprepared(<<<'SQL'
            CREATE TABLE users_deletado_543_backup AS
            SELECT
                id, name, sobrenome, telefone, email, email_verified_at, pending_email, password,
                remember_token, credits, empresa, cargo, cnpj, faturamento_anual, desafio_principal,
                terms_accepted_at, marketing_opt_in, marketing_opt_in_at, deletion_requested_at,
                terms_version, privacy_version, anonimizado_em, is_admin, trial_used, trial_started_at,
                trial_expires_at, trial_credits_granted, trial_credits_remaining, trial_credits_expired,
                trial_source, alertas_operacionais, alertas_monitoramento, resumo_periodico,
                alertas_severidade_minima, resumo_frequencia, ultimo_resumo_em, dashboard_prefs, created_at,
                updated_at, bloqueado_em, desafio_secundario, persona, cpf, agenda_token, agenda_token_em,
                alertas_monitoramento_cadencia, ultimo_resumo_monitoramento_em,
                ultimo_relatorio_vigilancia_em, persona_outro, volume_consultas_mes, objetivo_inicial
            FROM users WITH NO DATA;
            SQL);

        DB::unprepared(<<<'SQL'
            CREATE TABLE users_trial_backup_20260820 AS
            SELECT
                id, email, trial_started_at, trial_expires_at, trial_credits_remaining, credits,
                NULL::timestamptz AS backup_em
            FROM users WITH NO DATA;
            SQL);

        // Cache e filas.
        Schema::create('cache', function (Blueprint $table) {
            $table->string('key');
            $table->text('value');
            $table->integer('expiration');

            $table->primary('key');
        });

        Schema::create('cache_locks', function (Blueprint $table) {
            $table->string('key');
            $table->string('owner');
            $table->integer('expiration');

            $table->primary('key');
        });

        Schema::create('jobs', function (Blueprint $table) {
            $table->id();
            $table->string('queue');
            $table->text('payload');
            $table->smallInteger('attempts');
            $table->integer('reserved_at')->nullable();
            $table->integer('available_at');
            $table->integer('created_at');

            $table->index('queue');
        });

        Schema::create('job_batches', function (Blueprint $table) {
            $table->string('id');
            $table->string('name');
            $table->integer('total_jobs');
            $table->integer('pending_jobs');
            $table->integer('failed_jobs');
            $table->text('failed_job_ids');
            $table->text('options')->nullable();
            $table->integer('cancelled_at')->nullable();
            $table->integer('created_at');
            $table->integer('finished_at')->nullable();

            $table->primary('id');
        });

        Schema::create('failed_jobs', function (Blueprint $table) {
            $table->id();
            $table->string('uuid');
            $table->text('connection');
            $table->text('queue');
            $table->text('payload');
            $table->text('exception');
            $table->timestamp('failed_at')->useCurrent();

            $table->unique('uuid');
        });

        // Contas, equipe e administração.
        Schema::create('accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('owner_user_id')->constrained('users')->cascadeOnDelete();
            $table->string('nome');
            $table->timestamps();
            $table->string('webhook_url', 500)->nullable()->default(DB::raw('NULL::character varying'));
            $table->string('webhook_segredo', 80)->nullable()->default(DB::raw('NULL::character varying'));
            $table->timestamp('api_liberada_em')->precision(null)->nullable();
            $table->foreignId('api_liberada_por')->nullable()
                ->constrained('users', indexName: 'accounts_api_liberada_por_fkey')->nullOnDelete();
            $table->jsonb('fontes_sensiveis_liberadas')->nullable();
            $table->timestamp('api_pedida_em')->precision(null)->nullable();
            $table->foreignId('api_pedida_por')->nullable()
                ->constrained('users', indexName: 'accounts_api_pedida_por_fkey')->nullOnDelete();
            $table->timestamp('assistente_liberado_em')->nullable();
            $table->foreignId('assistente_liberado_por')->nullable()
                ->constrained('users', indexName: 'accounts_assistente_liberado_por_fkey')->nullOnDelete();

            $table->unique('owner_user_id');
        });

        Schema::create('account_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('account_id')->constrained('accounts')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('papel')->default('leitura');
            $table->jsonb('permissoes')->nullable();
            $table->foreignId('convidado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('entrou_em')->nullable();
            $table->timestamps();
            $table->decimal('cota_reais', 12, 2)->nullable();
            $table->timestamp('cota_definida_em')->nullable();

            $table->unique('user_id');
            $table->index(['account_id', 'papel']);
        });

        Schema::create('account_invitations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('account_id')->constrained('accounts')->cascadeOnDelete();
            $table->string('email');
            $table->string('papel')->default('leitura');
            $table->jsonb('permissoes')->nullable();
            $table->string('token_hash', 64);
            $table->foreignId('convidado_por')->constrained('users')->cascadeOnDelete();
            $table->timestamp('expira_em');
            $table->timestamp('aceito_em')->nullable();
            $table->timestamp('revogado_em')->nullable();
            $table->timestamps();

            $table->unique('token_hash');
            $table->index(['account_id', 'aceito_em', 'revogado_em']);
            $table->index(['account_id', 'email']);
        });

        Schema::create('account_activity_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('account_id')->constrained('accounts')->cascadeOnDelete();
            $table->foreignId('actor_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('acao');
            $table->string('subject_type')->nullable();
            $table->bigInteger('subject_id')->nullable();
            $table->jsonb('detalhes')->nullable();
            $table->string('ip', 64)->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index(['account_id', 'acao', 'created_at']);
            $table->index(['account_id', 'actor_user_id', 'created_at']);
            $table->index(['account_id', 'created_at']);
        });

        Schema::create('admin_action_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('admin_user_id')
                ->constrained('users', indexName: 'admin_action_logs_admin_user_id_fkey')->cascadeOnDelete();
            $table->foreignId('target_user_id')->nullable()
                ->constrained('users', indexName: 'admin_action_logs_target_user_id_fkey')->nullOnDelete();
            $table->string('acao');
            $table->text('motivo');
            $table->jsonb('detalhe')->nullable();
            $table->string('ip', 45)->nullable();
            $table->timestamp('created_at')->precision(null)->nullable();

            $table->index('created_at');
            $table->index(['target_user_id', 'created_at']);
        });

        Schema::create('admin_pendencias', function (Blueprint $table) {
            $table->id();
            $table->string('titulo');
            $table->text('nota')->nullable();
            $table->date('lembrar_em')->nullable();
            $table->string('status', 20)->default('aberta');
            $table->foreignId('criado_por')->nullable()->constrained('users')->cascadeOnDelete();
            $table->foreignId('resolvido_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('resolvido_em')->nullable();
            $table->timestamps();
            $table->string('chave', 120)->nullable();
            $table->jsonb('dados')->nullable();

            $table->unique('chave');
            $table->index('lembrar_em');
            $table->index('status');
        });

        // Colaboração.
        $this->instalarColaboracao();
    }

    public function instalarColaboracao(): void
    {
        if (! Schema::hasTable('colaboracao_assuntos')) {
            Schema::create('colaboracao_assuntos', function (Blueprint $table) {
                $table->id();
                $table->foreignId('account_id')->constrained('accounts')->cascadeOnDelete();
                $table->foreignId('criado_por')->nullable()->constrained('users')->nullOnDelete();
                $table->string('tipo', 20); // conversa ou tarefa
                $table->string('titulo', 200);
                $table->text('descricao')->nullable();
                $table->string('origem_tipo', 30)->nullable();
                $table->unsignedBigInteger('origem_id')->nullable();
                $table->string('origem_modulo', 30)->nullable();
                $table->foreignId('responsavel_id')->nullable()->constrained('users')->nullOnDelete();
                $table->date('prazo')->nullable();
                $table->string('prioridade', 20)->default('normal');
                $table->string('status', 20)->default('pendente');
                $table->timestamp('concluido_em')->nullable();
                $table->timestamps();
                $this->colunasDoChat($table);
                $table->index(['account_id', 'tipo', 'status']);
                $table->index(['account_id', 'origem_tipo', 'origem_id']);
                $table->index(['account_id', 'responsavel_id', 'prazo']);
            });
        }
        if (! Schema::hasTable('colaboracao_registros')) {
            Schema::create('colaboracao_registros', function (Blueprint $table) {
                $table->id();
                $table->foreignId('assunto_id')->constrained('colaboracao_assuntos')->cascadeOnDelete();
                $table->foreignId('autor_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('tipo', 30);
                $table->text('texto');
                $table->jsonb('dados')->nullable();
                $table->timestamps();
                $table->index(['assunto_id', 'id']);
            });
        }
        if (! Schema::hasTable('colaboracao_avisos')) {
            Schema::create('colaboracao_avisos', function (Blueprint $table) {
                $table->id();
                $table->foreignId('assunto_id')->constrained('colaboracao_assuntos')->cascadeOnDelete();
                $table->foreignId('registro_id')->constrained('colaboracao_registros')->cascadeOnDelete();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->timestamp('lido_em')->nullable();
                $table->timestamps();
                $table->unique(['registro_id', 'user_id']);
                $table->index(['user_id', 'lido_em']);
            });
        }
    }

    /** A instalação em contas anteriores ao chat usa a mesma definição. */
    public function colunasDoChat(Blueprint $table): void
    {
        $table->string('chat_chave', 100)->nullable();
        $table->foreignId('chat_destinatario_id')->nullable()->constrained('users')->nullOnDelete();
        $table->unique(['account_id', 'chat_chave']);
    }

    public function down(): void
    {
        Schema::dropIfExists('colaboracao_avisos');
        Schema::dropIfExists('colaboracao_registros');
        Schema::dropIfExists('colaboracao_assuntos');
        Schema::dropIfExists('admin_pendencias');
        Schema::dropIfExists('admin_action_logs');
        Schema::dropIfExists('account_activity_logs');
        Schema::dropIfExists('account_invitations');
        Schema::dropIfExists('account_members');
        Schema::dropIfExists('accounts');
        Schema::dropIfExists('failed_jobs');
        Schema::dropIfExists('job_batches');
        Schema::dropIfExists('jobs');
        Schema::dropIfExists('cache_locks');
        Schema::dropIfExists('cache');
        Schema::dropIfExists('users_trial_backup_20260820');
        Schema::dropIfExists('users_deletado_543_backup');
        Schema::dropIfExists('usuario_estados');
        Schema::dropIfExists('consent_logs');
        Schema::dropIfExists('personal_access_tokens');
        Schema::dropIfExists('sessions');
        Schema::dropIfExists('password_reset_tokens');
        Schema::dropIfExists('users');
    }
};
