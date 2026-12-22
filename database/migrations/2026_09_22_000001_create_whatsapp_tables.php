<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Cadastro, comunicação e atendimento. */
return new class extends Migration
{
    public function up(): void
    {
        // Cadastro e relacionamento.
        Schema::create('cadastro_opcoes', function (Blueprint $table) {
            $table->id();
            $table->string('tipo', 20);
            $table->string('persona', 20)->nullable();
            $table->string('slug', 40);
            $table->string('label', 120);
            $table->string('ajuda')->nullable();
            $table->string('destino', 120)->nullable();
            $table->smallInteger('ordem')->default(0);
            $table->boolean('ativo')->default(true);
            $table->timestamps();
            $table->string('intencao', 20)->nullable();

            $table->unique(['tipo', 'persona', 'slug']);
            $table->index(['tipo', 'ativo']);
        });

        Schema::create('signup_funil_diario', function (Blueprint $table) {
            $table->id();
            $table->date('dia');
            $table->smallInteger('etapa');
            $table->string('persona', 20);
            $table->integer('total')->default(0);
            $table->timestamps();

            $table->unique(['dia', 'etapa', 'persona']);
            $table->index('dia');
        });

        Schema::create('eventos_uso', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('visitante_id', 36)->nullable();
            $table->string('sessao_id', 64)->nullable();
            $table->string('tipo', 40);
            $table->string('tela', 120)->nullable();
            $table->integer('duracao_ms')->nullable();
            $table->jsonb('contexto')->nullable();
            $table->timestamp('criado_em');

            $table->index('sessao_id');
            $table->index(['tipo', 'criado_em']);
            $table->index(['user_id', 'criado_em']);
            $table->index(['visitante_id', 'criado_em']);
        });

        Schema::create('landing_leads', function (Blueprint $table) {
            $table->id();
            $table->string('email');
            $table->string('origem')->default('banner_contato');
            $table->string('user_agent', 500)->nullable();
            $table->ipAddress('ip')->nullable();
            $table->timestamp('converted_at')->nullable();
            $table->timestamps();

            $table->index('email');
        });

        Schema::create('contatos_marketing', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('autor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('canal', 20);
            $table->string('resultado', 20)->default('pendente');
            $table->text('anotacao')->nullable();
            $table->timestamp('contatado_em');
            $table->timestamps();
            $table->timestamp('proximo_contato_em')->nullable();

            $table->index('proximo_contato_em');
            $table->index(['user_id', 'contatado_em']);
        });

        Schema::create('novidades', function (Blueprint $table) {
            $table->id();
            $table->string('titulo', 150);
            $table->string('resumo');
            $table->text('conteudo')->nullable();
            $table->string('tipo', 20)->default('novidade');
            $table->string('url')->nullable();
            $table->timestamp('publicado_em')->nullable();
            $table->foreignId('criado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index('publicado_em');
        });

        Schema::create('novidade_leituras', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('novidade_id')->constrained('novidades')->cascadeOnDelete();
            $table->timestamp('lido_em');

            $table->unique(['user_id', 'novidade_id']);
        });

        // Atendimento pelo WhatsApp.
        Schema::create('whatsapp_agentes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->boolean('ativo')->default(true);
            $table->foreignId('concedido_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique('user_id');
        });

        Schema::create('whatsapp_conversas', function (Blueprint $table) {
            $table->id();
            $table->string('instance', 100);
            $table->string('remote_jid', 60);
            $table->string('telefone_e164', 20)->nullable();
            $table->string('nome_perfil')->nullable();
            $table->text('foto_perfil_url')->nullable();
            $table->foreignId('cliente_id')->nullable()->constrained('clientes')->nullOnDelete();
            $table->foreignId('participante_id')->nullable()->constrained('participantes')->nullOnDelete();
            $table->foreignId('atribuido_a')->nullable()->constrained('users')->nullOnDelete();
            $table->string('canal', 20)->default('comercial');
            $table->string('status', 20)->default('aberta');
            $table->text('ultima_mensagem_preview')->nullable();
            $table->timestamp('ultima_mensagem_em')->nullable();
            $table->smallInteger('nao_lidas')->default(0);
            $table->timestamps();
            $table->string('apelido', 120)->nullable();
            $table->text('notas')->nullable();
            $table->foreignId('lead_user_id')->nullable()
                ->constrained('users', indexName: 'whatsapp_conversas_lead_user_id_fkey')->nullOnDelete();

            $table->unique(['instance', 'remote_jid']);
            $table->index('atribuido_a');
            $table->index('lead_user_id');
            $table->index('status');
            $table->index('telefone_e164');
            $table->index('ultima_mensagem_em');
        });

        Schema::create('whatsapp_mensagens', function (Blueprint $table) {
            $table->id();
            $table->foreignId('whatsapp_conversa_id')->constrained('whatsapp_conversas')->cascadeOnDelete();
            $table->string('remote_message_id', 100)->nullable();
            $table->string('direcao', 10);
            $table->boolean('from_me')->default(false);
            $table->string('tipo', 20)->default('text');
            $table->text('corpo')->nullable();
            $table->text('media_url')->nullable();
            $table->foreignId('enviada_por')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status_entrega', 20)->nullable();
            $table->jsonb('payload')->nullable();
            $table->timestamp('entregue_em')->nullable();
            $table->timestamp('lida_em')->nullable();
            $table->timestamps();

            $table->unique(
                ['whatsapp_conversa_id', 'remote_message_id'],
                'whatsapp_mensagens_whatsapp_conversa_id_remote_message_id_uniqu',
            );
            $table->index('direcao');
        });

        Schema::create('whatsapp_respostas_rapidas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->cascadeOnDelete();
            $table->string('atalho', 60);
            $table->text('corpo');
            $table->smallInteger('ordem')->default(0);
            $table->timestamps();

            $table->index('user_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('whatsapp_respostas_rapidas');
        Schema::dropIfExists('whatsapp_mensagens');
        Schema::dropIfExists('whatsapp_conversas');
        Schema::dropIfExists('whatsapp_agentes');
        Schema::dropIfExists('novidade_leituras');
        Schema::dropIfExists('novidades');
        Schema::dropIfExists('contatos_marketing');
        Schema::dropIfExists('landing_leads');
        Schema::dropIfExists('eventos_uso');
        Schema::dropIfExists('signup_funil_diario');
        Schema::dropIfExists('cadastro_opcoes');
    }
};
