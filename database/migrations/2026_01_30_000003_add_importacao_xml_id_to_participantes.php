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
        Schema::table('participantes', function (Blueprint $table) {
            // Sem FK desde 10/12/2026: a tabela de importações XML saiu com a área fiscal e a
            // coluna ficou só como marca de origem do participante.
            $table->unsignedBigInteger('importacao_xml_id')
                ->nullable()
                ->after('importacao_sped_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('participantes', function (Blueprint $table) {
            $table->dropColumn('importacao_xml_id');
        });
    }
};
