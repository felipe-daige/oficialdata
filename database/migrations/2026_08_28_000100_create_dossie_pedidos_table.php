<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * O pedido de dossiê — porque gerar deixou de caber numa requisição.
 *
 * 🔴 Medido no caso 20: 9 s de montagem e render, mais o pacote. Não é tempo de HTTP, e o dossiê
 * com imagens de fachada chega a 10 s só nas fotos. A fila também é o que permite subir o
 * `memory_limit` só deste trabalho, em vez de afrouxar o do container inteiro.
 *
 * A linha guarda o RESULTADO, não só o estado: caminho do arquivo, hash do documento, páginas e
 * bytes. É o que deixa a tela reoferecer o download sem regerar — e regerar custaria dinheiro de
 * novo, no caso de quem paga por dossiê.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dossie_pedidos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('investigacao_id')->constrained('investigacoes')->cascadeOnDelete();
            $table->string('status', 20)->default('fila');
            // Opções do pedido: imagens de endereço, leitura assistida, pacote .zip. Ficam aqui
            // porque mudam o custo e o conteúdo — e um pedido antigo tem de continuar dizendo o
            // que foi pedido naquele dia.
            $table->jsonb('opcoes')->default('{}');
            $table->string('arquivo_path')->nullable();
            $table->string('hash_doc', 32)->nullable();
            $table->unsignedInteger('paginas')->nullable();
            $table->unsignedBigInteger('bytes')->nullable();
            // Quanto foi cobrado por ESTE pedido. Zero é resposta válida (plano com dossiê
            // incluso) e é diferente de `null`, que é "ainda não se decidiu".
            $table->decimal('custo_reais', 10, 2)->nullable();
            $table->text('erro')->nullable();
            $table->timestamp('iniciado_em')->nullable();
            $table->timestamp('concluido_em')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'status']);
            $table->index(['investigacao_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dossie_pedidos');
    }
};
