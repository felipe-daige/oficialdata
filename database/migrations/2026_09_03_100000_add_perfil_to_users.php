<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * O terceiro perfil: quem trabalha NA OficialData sem operar a plataforma.
 *
 * Até aqui o acesso era binário — `users.is_admin` ou cliente. Marketing não cabe em nenhum dos
 * dois: precisa ver quem acabou de se cadastrar para conversar, e não pode chegar perto de saldo,
 * crédito, impersonação ou do que o cliente consultou.
 *
 * 🔴 Coluna NOVA em vez de mais um booleano ao lado do `is_admin`: dois booleanos independentes
 * admitem o estado "admin e marketing ao mesmo tempo", que ninguém sabe resolver na tela. `perfil`
 * é o eixo do FUNCIONÁRIO ('cliente' | 'marketing'); `is_admin` continua sendo o operador e vence
 * sempre (admin enxerga o painel de marketing por herança, o contrário nunca).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('perfil', 20)->default('cliente')->index();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('perfil');
        });
    }
};
