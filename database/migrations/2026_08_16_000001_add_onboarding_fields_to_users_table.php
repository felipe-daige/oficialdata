<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Campos do cadastro em fases (/criar-conta), 2026-08-16.
 *
 * O questionário antigo nasceu no funil fiscal: `faturamento_anual` (faixas de regime
 * tributário) e `desafio_principal` (dores contábeis) eram obrigatórios para todo mundo.
 * Com advocacia e imobiliária vendendo produto próprio, quem não é contador respondia
 * chute — dado sujo na origem. Estas três colunas separam o que é de cada vertical:
 *
 * - `persona_outro`        área digitada por quem escolhe "outra área"; é como a próxima
 *                          vertical aparece com dado real em vez de palpite.
 * - `volume_consultas_mes` faixa de uso esperada. Serve às cinco personas e é o único
 *                          sinal do cadastro que prevê recarga.
 * - `objetivo_inicial`     o que o titular quer fazer primeiro. Vocabulário por persona
 *                          (config/cadastro.php) e destino pós-cadastro.
 *
 * `desafio_principal` / `desafio_secundario` continuam na tabela e no admin: saíram do
 * formulário, não do histórico de quem já respondeu.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('persona_outro', 120)->nullable()->after('persona');
            $table->string('volume_consultas_mes', 20)->nullable()->after('faturamento_anual');
            $table->string('objetivo_inicial', 40)->nullable()->after('volume_consultas_mes');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['persona_outro', 'volume_consultas_mes', 'objetivo_inicial']);
        });
    }
};
