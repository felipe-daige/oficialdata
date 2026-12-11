<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Área fiscal apagada em 10/12/2026: esta migration criava/alterava tabela fiscal e virou
        // vazia para o histórico de `migrations` da produção continuar batendo. Dados em backup.
    }

    public function down(): void
    {
        // Área fiscal apagada em 10/12/2026: esta migration criava/alterava tabela fiscal e virou
        // vazia para o histórico de `migrations` da produção continuar batendo. Dados em backup.
    }
};
