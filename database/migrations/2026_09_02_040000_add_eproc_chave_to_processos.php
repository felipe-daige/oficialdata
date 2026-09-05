<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Chave de acesso do eproc, fornecida pelo PRÓPRIO cliente.
 *
 * 🔴 A porta pública do eproc mostra os 10 últimos eventos e nada mais — medido em 2026-09-02 no
 * `4001147-48.2025.8.26.0347`: 10 de 71 eventos, oito meses invisíveis entre a distribuição e o
 * ato mais antigo visível. O "listar todos os eventos" leva à tela de login, e o hash daquele link
 * é derivado do processo (não da sessão), então não há brecha técnica a explorar.
 *
 * O caminho que resta é o do próprio tribunal: quem é PARTE recebe uma chave que abre o processo
 * inteiro na consulta pública, sem login. Guardá-la é o cliente nos autorizando a ler o que ele já
 * pode ler.
 *
 * ⚠️ **É credencial, e por isso vai `encrypted`**, não em texto puro. Ela abre o processo inteiro
 * para quem a tiver — incluindo quem lesse um dump do banco. O cast fica no modelo.
 *
 * ⚠️ Coluna por PROCESSO e não por usuário: a chave é emitida por feito, não por pessoa.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('processos', function (Blueprint $tabela) {
            $tabela->text('eproc_chave')->nullable()->after('extras');
        });
    }

    public function down(): void
    {
        Schema::table('processos', function (Blueprint $tabela) {
            $tabela->dropColumn('eproc_chave');
        });
    }
};
