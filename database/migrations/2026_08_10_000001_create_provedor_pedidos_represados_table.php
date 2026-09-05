<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fila de pedidos REPRESADOS por falta de crédito na conta da OficialData em um provedor externo.
 *
 * Por que não reusar `consulta_pendencias`: lá o dinheiro do CLIENTE já saiu, a origem é que não
 * entregou, e a cura é automática (escada de reteste). Aqui é o oposto — a origem está de pé, quem
 * está sem saldo somos NÓS, e nenhuma quantidade de reteste resolve: só um humano colocando crédito.
 * Retestar sozinho contra um provedor sem saldo só queima chamada paga (cada `matric/pedido` custa
 * R$ 0,28 mesmo devolvendo "sem saldo"), então esta fila **não tem reteste automático** por desenho.
 *
 * Genérica por provedor desde o primeiro dia: o RI Digital é o caso que forçou a fila, mas a mesma
 * situação existe na InfoSimples e em qualquer provedor pré-pago. `provedor` + `operacao` mantêm o
 * payload opaco para a fila — quem sabe reexecutar é o executor registrado para aquele provedor.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('provedor_pedidos_represados', function (Blueprint $table) {
            $table->id();

            // Chave do provedor (ex.: `ri_digital`, `infosimples`) e a operação a reexecutar
            // (ex.: `registradores/matric/pedido`). O par decide qual executor processa a linha.
            $table->string('provedor', 40);
            $table->string('operacao', 80);

            $table->foreignId('user_id')->constrained()->cascadeOnDelete();

            // Amarra opcional ao objeto que originou o pedido (resultado de consulta, certidão...),
            // para a tela do usuário conseguir mostrar o estado no lugar certo.
            $table->string('referencia_tipo', 40)->nullable();
            $table->unsignedBigInteger('referencia_id')->nullable();

            // Params da reexecução, **sem credencial** — login e senha vêm da config na hora de
            // rodar. Guardar segredo aqui transformaria a tabela em alvo.
            $table->json('payload');

            // Rótulo legível do que o usuário pediu ("Matrícula 123.456 — 1º RI São Paulo/SP"),
            // para o admin e o cliente entenderem a fila sem decifrar o payload.
            $table->string('descricao')->nullable();

            // Quanto se espera gastar de emolumento ao processar. É o número que o admin soma para
            // saber quanto precisa depositar no portal antes de apertar o botão.
            $table->decimal('custo_estimado', 10, 2)->default(0);

            $table->string('status', 20)->default('aguardando_credito');
            $table->unsignedSmallInteger('tentativas')->default(0);

            $table->integer('ultimo_codigo')->nullable();
            $table->text('ultima_mensagem')->nullable();

            // Protocolo devolvido pelo provedor quando o pedido finalmente sai. Preenchido = o
            // emolumento JÁ foi pago; é a trava contra protocolar duas vezes o mesmo pedido.
            $table->string('numero_pedido', 60)->nullable();

            $table->timestamp('processado_em')->nullable();
            $table->timestamp('notificado_usuario_em')->nullable();
            $table->timestamps();

            $table->index(['provedor', 'status']);
            $table->index(['user_id', 'status']);
            $table->index(['referencia_tipo', 'referencia_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('provedor_pedidos_represados');
    }
};
