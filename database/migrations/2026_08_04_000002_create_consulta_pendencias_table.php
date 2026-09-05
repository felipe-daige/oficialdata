<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fila de consultas PENDURADAS: a origem não entregou, o provedor não faturou, e o sistema vai
 * retestar sozinho até conseguir (ou desistir e estornar). Spec: docs/plataforma/camada-consultas/saude-fontes.md.
 *
 * O nome é `consulta_pendencias` e não `pendencias` para não colidir com `admin_pendencias`
 * (tarefas do operador) — são coisas diferentes que dariam no mesmo nome curto.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('consulta_pendencias', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();

            // `tipo` + `referencia_id` = morph leve para a feature dona (consulta CNPJ hoje;
            // processos/vigilância/clearance depois). Cada tipo tem um PendenciaHandler.
            $table->string('tipo', 30)->default('consulta_cnpj');
            $table->unsignedBigInteger('referencia_id')->nullable();

            $table->string('fonte', 40)->index();
            $table->string('alvo_tipo', 20)->nullable();   // participante | cliente
            $table->unsignedBigInteger('alvo_id')->nullable();
            $table->string('alvo_documento', 20)->nullable();

            $table->string('status', 20)->default('aguardando');
            $table->unsignedSmallInteger('tentativas')->default(0);
            $table->timestamp('proximo_reteste_em')->nullable();
            // Prazo duro (~63,6 h) contado desde a PRIMEIRA falha: congelar a sonda sob breaker
            // aberto não pode esticar o prazo do cliente.
            $table->timestamp('expira_em')->nullable();

            // Dinheiro RETIDO (R$): o valor que já foi cobrado e não foi estornado porque o
            // sistema ainda vai tentar entregar. Vira cobrança definitiva no `200` ou estorno na
            // falha conclusiva — nunca os dois.
            $table->decimal('valor_retido', 12, 2)->default(0);

            $table->integer('ultimo_codigo')->nullable();
            $table->text('ultima_mensagem')->nullable();
            $table->text('motivo_encerramento')->nullable();
            $table->timestamp('encerrada_em')->nullable();
            $table->timestamp('notificada_em')->nullable();

            $table->timestamps();

            $table->index(['status', 'proximo_reteste_em']);
            $table->index(['user_id', 'status']);
            // Uma pendência por (lote, alvo, fonte): o retry do job não pode duplicar retenção.
            $table->unique(['referencia_id', 'alvo_tipo', 'alvo_id', 'fonte'], 'consulta_pendencias_unica');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('consulta_pendencias');
    }
};
