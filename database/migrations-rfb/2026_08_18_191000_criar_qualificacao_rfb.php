<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tabela de domínio das qualificações de sócio (`49` = Sócio-Administrador, e outras ~60).
 *
 * Vem do próprio `Qualificacoes.zip` da RFB (menos de 1 KB) em vez de virar `match` no código: é
 * tabela de domínio da origem, muda quando a origem muda, e traduzir "49" na tela é a diferença
 * entre um relatório legível e uma planilha de códigos.
 */
return new class extends Migration
{
    protected $connection = 'rfb';

    public function up(): void
    {
        Schema::connection('rfb')->create('rfb_qualificacao', function (Blueprint $t) {
            $t->char('codigo', 2)->primary();
            $t->text('descricao');
        });
    }

    public function down(): void
    {
        Schema::connection('rfb')->dropIfExists('rfb_qualificacao');
    }
};
