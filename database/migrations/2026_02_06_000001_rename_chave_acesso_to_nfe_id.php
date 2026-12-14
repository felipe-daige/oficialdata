<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Plano B fase 1 (consolidado 2026-05-05; migration realinhada 2026-05-21).
 *
 * Histórico: este arquivo era apenas rename `chave_acesso → nfe_id` em
 * xml_notas e priv_cpf_operacoes. O rename de xml_notas foi descartado e a
 * coluna voltou a se chamar `chave_acesso`. Os demais ALTERs do Plano B
 * (renames `emit_cnpj/dest_cnpj/numero_nota`, novas colunas tipadas) foram
 * aplicados via ALTER TABLE manual em produção e estavam ausentes desta
 * migration — banco de teste ficou divergente. Aqui consolidamos.
 */
return new class extends Migration
{
    public function up(): void
    {
        // priv_cpf_operacoes: mantém rename original
        if (Schema::hasColumn('priv_cpf_operacoes', 'chave_acesso')) {
            Schema::table('priv_cpf_operacoes', fn (Blueprint $t) => $t->renameColumn('chave_acesso', 'nfe_id'));
        }

        // A parte de `xml_notas`/`xml_notas_itens` saiu com a área fiscal (10/12/2026).
    }

    public function down(): void
    {
        if (Schema::hasColumn('priv_cpf_operacoes', 'nfe_id')) {
            Schema::table('priv_cpf_operacoes', fn (Blueprint $t) => $t->renameColumn('nfe_id', 'chave_acesso'));
        }
    }
};
