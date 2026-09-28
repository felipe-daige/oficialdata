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
 *
 * Cadastro enxuto (2026-09-28) — mesmo formulário, 4 colunas a mais:
 * - `oab_numero` / `oab_uf`  inscrição do advogado; opcional. Pré-marca a persona advogado e é
 *                            a chave da futura 1ª consulta por OAB.
 * - `origem_cadastro`        o que a pessoa respondeu em "Como nos conheceu?" (config/cadastro.php).
 *                            É também o marcador de "conta criada pelo formulário público".
 * - `origem_utm`             UTM/referrer do primeiro toque, sem perguntar (App\Support\Cadastro\OrigemUtm).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('persona_outro', 120)->nullable()->after('persona');
            $table->string('volume_consultas_mes', 20)->nullable()->after('faturamento_anual');
            $table->string('objetivo_inicial', 40)->nullable()->after('volume_consultas_mes');
            $table->string('oab_numero', 10)->nullable()->after('cpf');
            $table->char('oab_uf', 2)->nullable()->after('oab_numero');
            $table->string('origem_cadastro', 20)->nullable()->after('objetivo_inicial');
            $table->jsonb('origem_utm')->nullable()->after('origem_cadastro');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['persona_outro', 'volume_consultas_mes', 'objetivo_inicial', 'oab_numero', 'oab_uf', 'origem_cadastro', 'origem_utm']);
        });
    }
};
