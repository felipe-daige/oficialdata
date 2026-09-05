<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Idempotência da API pública — §3.2 de docs/plataforma/api/padrao-de-implementacao.md.
 *
 * 🔴 Guarda a resposta da primeira chamada INCLUSIVE quando ela falha. Guardar só o sucesso é o
 * pior desenho possível: o cliente que tomou `500` retenta, a chave não acha nada, e o pedido é
 * protocolado (e pago) de novo — exatamente o cenário que a idempotência existe para impedir.
 *
 * A linha nasce ANTES da execução, com `corpo` nulo. É esse estado que distingue "chamada em
 * voo" (segunda chamada concorrente recebe 409) de "já respondida" (segunda chamada recebe a
 * mesma resposta).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('api_idempotencias', function (Blueprint $table) {
            $table->id();

            // Escopo é (conta, endpoint, chave): a chave de um cliente nunca alcança o pedido de
            // outro, e a mesma chave em endpoints diferentes são pedidos diferentes.
            $table->foreignId('account_id')->constrained('accounts')->cascadeOnDelete();
            $table->string('endpoint', 120);
            $table->string('chave', 255);

            // Impressão do payload da PRIMEIRA chamada. Mesma chave com payload diferente é 422,
            // nunca pedido novo: atender o payload novo sob a chave velha é como um bug de retry
            // do cliente vira cobrança errada.
            $table->string('payload_hash', 64);

            $table->unsignedSmallInteger('status_http')->nullable();

            // 🔴 TEXTO, não `jsonb`. O replay tem de devolver a resposta como ela saiu: `jsonb`
            // normaliza o número (`0.0` vira `0`) e reordena as chaves, e o cliente que comparou
            // as duas respostas veria diferença onde não houve execução nenhuma. Aqui não se
            // consulta o conteúdo — só se devolve.
            $table->text('corpo')->nullable();

            // Quando esta chave deixa de valer. Fora da janela é pedido NOVO — e é o que permite
            // o mesmo alvo ser repesquisado legitimamente amanhã.
            $table->timestamp('expira_em')->index();
            $table->timestamps();

            $table->unique(['account_id', 'endpoint', 'chave']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('api_idempotencias');
    }
};
