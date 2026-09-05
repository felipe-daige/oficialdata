<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Monitoramento de fonte SENSÍVEL (LGPD art. 11) passa a ser permitido — e o que o destrava é a
 * declaração de finalidade viajar junto com a assinatura.
 *
 * A trava existia porque o safeguard do `executarFontes` exige finalidade declarada A CADA
 * consulta e um disparo agendado não tem humano digitando. Congelando aqui a declaração feita na
 * contratação (o mesmo texto, a mesma base legal, com a data), cada ciclo carimba o lote com ela —
 * a trilha de auditoria continua existindo por execução, que é o que o art. 6º, I e III pedem.
 *
 * As três colunas repetem de propósito os nomes de `consulta_lotes`: é o mesmo dado, e o disparo
 * do ciclo copia de uma para a outra.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('monitoramento_assinaturas', function (Blueprint $table) {
            $table->text('sensivel_finalidade')->nullable();
            $table->string('sensivel_base_legal')->nullable();
            $table->timestamp('sensivel_declarado_em')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('monitoramento_assinaturas', function (Blueprint $table) {
            $table->dropColumn(['sensivel_finalidade', 'sensivel_base_legal', 'sensivel_declarado_em']);
        });
    }
};
