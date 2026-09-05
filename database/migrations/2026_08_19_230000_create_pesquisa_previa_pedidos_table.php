<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * O registro NOSSO de um pedido de Pesquisa Prévia no ONR.
 *
 * 🔴 Existe por um motivo medido, não por completude: em 2026-08-19, dois pedidos saíram do saldo
 * (R$ 15,24) e o nosso lado não tinha onde guardar `protocolo`, `slug` e `cobranca_uuid` — os ids
 * viviam só no retorno da chamada, e um erro no pagamento os levava junto. Sem esta tabela não há
 * reconciliação possível: não dá para procurar o que não se sabe que existe.
 *
 * A linha nasce ANTES do dinheiro sair (estado `criado`, que no portal é "Aguardando pagamento" e
 * não custa nada) e é atualizada a cada passo. `cobranca_uuid` é único porque o portal também trata
 * assim: uma pesquisa tem UMA cobrança, e a segunda tentativa de criar devolve 400.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pesquisa_previa_pedidos', function (Blueprint $tabela) {
            $tabela->id();

            $tabela->foreignId('user_id')->constrained()->cascadeOnDelete();
            // Quem pediu do nosso lado (participante, lote, alvo…). Solto de propósito: a mesma
            // pesquisa serve a Busca de Bens e ao pedido avulso, e amarrar a uma delas engessaria.
            $tabela->string('referencia_tipo', 40)->nullable();
            $tabela->unsignedBigInteger('referencia_id')->nullable();

            $tabela->string('documento', 14);
            $tabela->string('nome')->nullable();
            $tabela->string('uf', 2);
            $tabela->unsignedTinyInteger('finalidade')->default(2);

            /**
             * criado    — existe no portal, NADA foi pago (recuperável, vence em 5 dias)
             * pago      — saldo debitado e cobrança quitada
             * respondido/vazio — a origem respondeu (com ou sem ocorrência)
             * falha     — erro sem dinheiro fora
             * divergente— 🔴 dinheiro fora e cobrança/pedido não confere: caso de chamado, nunca de retry
             */
            $tabela->string('estado', 20)->default('criado')->index();

            $tabela->string('protocolo', 40)->nullable()->index();
            $tabela->uuid('pesquisa_slug')->nullable()->index();
            $tabela->uuid('cobranca_uuid')->nullable()->unique();

            $tabela->decimal('valor_orcado', 10, 2)->nullable();
            $tabela->decimal('valor_pago', 10, 2)->nullable();
            // Saldo dos dois lados do pagamento: é a única prova de débito que não depende do
            // status que o portal devolve — que já mentiu (422 com débito).
            $tabela->decimal('saldo_antes', 10, 2)->nullable();
            $tabela->decimal('saldo_depois', 10, 2)->nullable();

            $tabela->string('status_pagamento', 30)->nullable();
            $tabela->string('status_pesquisa', 30)->nullable();

            $tabela->json('resultado')->nullable();
            $tabela->json('erro')->nullable();

            $tabela->timestamp('pago_em')->nullable();
            $tabela->timestamp('respondido_em')->nullable();
            $tabela->timestamp('conferido_em')->nullable();
            $tabela->timestamps();

            // A varredura da reconciliação lê por estado + idade; o índice é o que a mantém barata.
            $tabela->index(['estado', 'conferido_em']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pesquisa_previa_pedidos');
    }
};
