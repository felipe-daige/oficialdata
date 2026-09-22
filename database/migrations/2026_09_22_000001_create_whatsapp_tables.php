<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('whatsapp_conversas', function (Blueprint $table) {
            $table->id();

            $table->string('instance', 100);
            $table->string('remote_jid', 60);
            // Nullable: contato com privacidade @lid ativada (WhatsApp oculta o número até de
            // quem já conversa com ele) não tem telefone algum disponível — só remote_jid, nome
            // e histórico. Descoberto no backfill de 2026-09-22: 4 dos 5 chats da instância eram
            // @lid.
            $table->string('telefone_e164', 20)->nullable();
            $table->string('nome_perfil', 255)->nullable();
            $table->text('foto_perfil_url')->nullable();

            // Preenchidos À MÃO pelo agente. O apelido vence o `nome_perfil` na tela: contato que
            // chega sem nome, sem foto e sem gêmeo na agenda (`@lid` puro) não tem identificação
            // possível por API — quem está com o aparelho vê o número no app e anota aqui.
            $table->string('apelido', 120)->nullable();
            $table->text('notas')->nullable();

            $table->foreignId('cliente_id')->nullable()->constrained('clientes')->nullOnDelete();
            $table->foreignId('participante_id')->nullable()->constrained('participantes')->nullOnDelete();
            // O LEAD do marketing (`users`), que é outro eixo: `clientes`/`participantes` são o
            // cadastro que o cliente gerencia DENTRO do produto, e lead é quem se inscreveu no
            // site e ainda está sendo trabalhado. A mesma pessoa pode ser os dois.
            $table->foreignId('lead_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('atribuido_a')->nullable()->constrained('users')->nullOnDelete();

            $table->string('canal', 20)->default('comercial');
            $table->string('status', 20)->default('aberta');

            $table->text('ultima_mensagem_preview')->nullable();
            $table->timestamp('ultima_mensagem_em')->nullable();
            $table->unsignedSmallInteger('nao_lidas')->default(0);

            $table->timestamps();

            $table->unique(['instance', 'remote_jid']);
            $table->index('telefone_e164');
            $table->index('status');
            $table->index('atribuido_a');
            $table->index('ultima_mensagem_em');
            $table->index('lead_user_id');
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

            $table->unique(['whatsapp_conversa_id', 'remote_message_id']);
            $table->index('direcao');
        });

        Schema::create('whatsapp_agentes', function (Blueprint $table) {
            $table->id();

            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->boolean('ativo')->default(true);
            $table->foreignId('concedido_por')->nullable()->constrained('users')->nullOnDelete();

            $table->timestamps();

            $table->unique('user_id');
        });

        Schema::create('whatsapp_respostas_rapidas', function (Blueprint $table) {
            $table->id();

            // null = global (todo agente vê); preenchido = pessoal, só do dono.
            $table->foreignId('user_id')->nullable()->constrained('users')->cascadeOnDelete();

            $table->string('atalho', 60);
            $table->text('corpo');
            $table->unsignedSmallInteger('ordem')->default(0);

            $table->timestamps();

            $table->index('user_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('whatsapp_respostas_rapidas');
        Schema::dropIfExists('whatsapp_agentes');
        Schema::dropIfExists('whatsapp_mensagens');
        Schema::dropIfExists('whatsapp_conversas');
    }
};
