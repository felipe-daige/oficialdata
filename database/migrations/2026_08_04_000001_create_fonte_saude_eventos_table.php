<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Trilha da saúde das fontes (docs/plataforma/camada-consultas/saude-fontes.md).
 *
 * Existe porque o log de aplicação não responde as perguntas que o operador faz: "o que derrubou
 * esta fonte?", "quanto tempo ela ficou fora este mês?", "isto é instabilidade nova ou crônica?".
 * Sem esta tabela o admin vê um status vermelho e nenhuma evidência — e a conversa com a InfoSimples
 * vira opinião contra opinião.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fonte_saude_eventos', function (Blueprint $table) {
            $table->id();
            $table->string('chave')->index();
            // 'falha' = uma chamada que votou · 'transicao' = o status publicado mudou.
            $table->string('tipo', 12);
            $table->string('status_de', 20)->nullable();
            $table->string('status_para', 20)->nullable();
            $table->integer('codigo')->nullable();
            $table->boolean('billable')->nullable();
            // O documento do alvo é dado pessoal e aqui só serve para o operador reconhecer o
            // padrão ("é sempre o mesmo CNPJ?"): guarda-se o hash de dedup e uma máscara curta.
            $table->string('alvo_hash', 16)->nullable();
            $table->string('alvo_mascarado', 20)->nullable();
            $table->text('motivo')->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index(['chave', 'created_at']);
            $table->index(['tipo', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fonte_saude_eventos');
    }
};
