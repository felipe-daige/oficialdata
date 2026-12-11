<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A parte de `efd_importacoes`/`efd_notas` saiu com a área fiscal (10/12/2026).

        // Cria tabela alertas (idempotente)
        if (! Schema::hasTable('alertas')) {
            Schema::create('alertas', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->foreignId('cliente_id')->nullable()->constrained('clientes')->nullOnDelete();
                $table->foreignId('participante_id')->nullable()->constrained('participantes')->nullOnDelete();
                $table->unsignedBigInteger('importacao_id')->nullable();
                $table->string('tipo', 50);
                $table->string('categoria', 30);
                $table->string('severidade', 10);
                $table->string('titulo', 255);
                $table->text('descricao');
                $table->integer('total_afetados')->default(0);
                // Materialidade: valor fiscal em risco do alerta (0 quando não monetário).
                // Permite KPI "R$ em risco" e ordenação por risco sem parsear o jsonb `detalhes`.
                $table->decimal('valor_risco', 15, 2)->default(0);
                // Prazo/vencimento do alerta (certidão vencendo, SPED do mês). Null = sem prazo.
                $table->date('vence_em')->nullable();
                $table->jsonb('detalhes')->nullable();
                $table->string('status', 20)->default('ativo');
                $table->smallInteger('prioridade')->default(0);
                $table->text('notas')->nullable();
                $table->timestamp('notificado_em')->nullable();
                $table->timestamp('visto_em')->nullable();
                $table->timestamp('resolvido_em')->nullable();
                $table->string('hash', 64);
                $table->timestamps();

                $table->index(['user_id', 'status']);
                $table->index(['user_id', 'categoria']);
                $table->index(['user_id', 'severidade']);
                $table->index('cliente_id');
                $table->unique(['user_id', 'hash']);
            });
        }

        // Colunas de materialidade e prazo em bancos onde `alertas` já existia (idempotente).
        if (Schema::hasTable('alertas') && ! Schema::hasColumn('alertas', 'valor_risco')) {
            Schema::table('alertas', function (Blueprint $table) {
                $table->decimal('valor_risco', 15, 2)->default(0);
            });
        }
        if (Schema::hasTable('alertas') && ! Schema::hasColumn('alertas', 'vence_em')) {
            Schema::table('alertas', function (Blueprint $table) {
                $table->date('vence_em')->nullable();
            });
        }

        // Auditoria de alertas: 1 linha por transição de status (append-only).
        // user_id null = evento do sistema (auto-resolve/reativação no recalcular).
        // ator_nome é snapshot (sobrevive à exclusão do usuário). Idempotente.
        if (! Schema::hasTable('alerta_auditorias')) {
            Schema::create('alerta_auditorias', function (Blueprint $table) {
                $table->id();
                $table->foreignId('alerta_id')->constrained('alertas')->cascadeOnDelete();
                $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('acao', 20);            // criado, resolvido, ignorado, visto, reaberto, auto_resolvido, reativado
                $table->string('de_status', 20)->nullable();
                $table->string('para_status', 20)->nullable();
                $table->string('ator_nome', 120)->nullable(); // snapshot; null/"Sistema" = automático
                $table->text('notas')->nullable();
                $table->timestamp('created_at')->nullable();

                $table->index(['alerta_id', 'created_at']);
                $table->index(['user_id', 'created_at']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('alerta_auditorias');
        Schema::dropIfExists('alertas');
    }
};
