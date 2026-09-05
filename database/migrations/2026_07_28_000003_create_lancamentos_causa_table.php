<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Lançamentos de um atualização de débito judicial: débitos, créditos, custas e despesas.
 * Ver docs/produtos/calculos/atualizacao-judicial.md.
 *
 * Regras que o schema reflete:
 * - `valor_cents` é INTEIRO em centavos, nunca float — precisão é o ponto da
 *   feature (dinheiro em processo judicial).
 * - `data` é a data-base da CORREÇÃO; `data_inicio_juros` é quando os juros
 *   passam a correr (citação, evento danoso). São independentes: no golden do
 *   dano moral a correção começa em 06/11/2024 e os juros em 17/10/2023.
 * - `custas`/`despesas` só corrigem, não rendem juros (ver MotorAtualizacaoJudicial).
 * - `user_id` redundante com o do cálculo pai, mas presente para permitir o
 *   filtro por tenant direto na tabela filha sem join — o padrão do repo é
 *   escopar explicitamente por user_id em toda query.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lancamentos_causa', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('calculo_honorario_id')->constrained('calculos_honorario')->cascadeOnDelete();

            $table->string('tipo'); // debito | credito | custas | despesas
            $table->string('descricao')->nullable();
            $table->unsignedBigInteger('valor_cents')->default(0);
            $table->date('data')->nullable();
            $table->date('data_inicio_juros')->nullable();
            $table->unsignedInteger('ordem')->default(0);

            $table->timestamps();
            $table->index(['calculo_honorario_id', 'ordem']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lancamentos_causa');
    }
};
