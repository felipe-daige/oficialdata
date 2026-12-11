<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // Update FK column name in participantes
        Schema::table('participantes', function (Blueprint $table) {
            $table->renameColumn('importacao_participante_id', 'importacao_sped_id');
        });

        // A tabela de importações SPED saiu com a área fiscal (10/12/2026); fica só o nome da
        // coluna de vínculo em `participantes`.
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Rename FK column back in participantes
        Schema::table('participantes', function (Blueprint $table) {
            $table->renameColumn('importacao_sped_id', 'importacao_participante_id');
        });
    }
};
