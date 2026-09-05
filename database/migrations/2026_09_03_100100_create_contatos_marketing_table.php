<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * O registro de que alguém JÁ falou com este cliente novo.
 *
 * O painel de marketing não envia mensagem: o botão abre o WhatsApp (wa.me) ou o cliente de
 * e-mail da própria pessoa. O que o sistema guarda é o resultado dessa conversa — sem isso a
 * lista de "clientes novos" não tem como parar de oferecer quem já foi abordado ontem, e dois
 * cadastros por dia viram dois contatos duplicados por semana.
 *
 * 🔴 `anotacao` é texto de trabalho interno, não histórico do cliente: não aparece em lugar
 * nenhum fora do painel de marketing e do admin.
 *
 * `autor_id` é nullOnDelete de propósito — desligar quem fez o contato não pode apagar a memória
 * de que o contato aconteceu.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('contatos_marketing', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('autor_id')->nullable()->constrained('users')->nullOnDelete();
            // whatsapp | email | telefone | outro — canal por onde a conversa aconteceu.
            $table->string('canal', 20);
            // pendente | respondeu | sem_resposta | agendado | convertido | descartado
            $table->string('resultado', 20)->default('pendente');
            $table->text('anotacao')->nullable();
            $table->timestamp('contatado_em');
            $table->timestamps();

            // A consulta quente é "qual foi o último contato deste cliente".
            $table->index(['user_id', 'contatado_em']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('contatos_marketing');
    }
};
