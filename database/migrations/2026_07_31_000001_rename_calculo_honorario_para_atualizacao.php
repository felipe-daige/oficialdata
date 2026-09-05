<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

/**
 * Renomeia o esquema do "Cálculo Judicial" para "Atualização de Débito Judicial".
 * Ver docs/produtos/calculos/atualizacao-judicial.md.
 *
 * Motivo: o nome antigo prometia honorários como se fosse o produto da tela,
 * quando honorário ali é um percentual DERIVADO do valor atualizado. Com a
 * calculadora de honorários própria entrando, "cálculo de honorário" vira nome
 * ambíguo entre as duas telas.
 *
 * Forward-only de propósito: as migrações 2026_07_28_000002/000003 ficam com os
 * nomes originais (já rodaram em produção e estão registradas em `migrations`;
 * reescrevê-las quebraria qualquer banco que já as aplicou). Este rename vale
 * tanto para banco existente quanto para instalação nova.
 *
 * As tabelas estavam VAZIAS quando isto rodou — nenhum dado a migrar, só nomes.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::rename('calculos_honorario', 'calculos_atualizacao');
        Schema::rename('lancamentos_causa', 'lancamentos_atualizacao');

        Schema::table('lancamentos_atualizacao', function ($table) {
            $table->renameColumn('calculo_honorario_id', 'calculo_atualizacao_id');
        });
    }

    public function down(): void
    {
        Schema::table('lancamentos_atualizacao', function ($table) {
            $table->renameColumn('calculo_atualizacao_id', 'calculo_honorario_id');
        });

        Schema::rename('lancamentos_atualizacao', 'lancamentos_causa');
        Schema::rename('calculos_atualizacao', 'calculos_honorario');
    }
};
