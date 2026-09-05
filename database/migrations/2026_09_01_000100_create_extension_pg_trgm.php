<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Busca aproximada do seletor "Quem consultar" (App\Support\BuscaAlvos): `word_similarity`
 * deixa "inpaza" achar INPASA em vez de devolver lista vazia.
 *
 * Sem índice de propósito: a comparação é sobre `unaccent(lower(coluna))` e `unaccent` não é
 * IMMUTABLE, então índice de expressão nem seria aceito. O caminho aproximado só roda quando a
 * busca exata não achou NINGUÉM — varredura rara, sobre a carteira de um único usuário.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('CREATE EXTENSION IF NOT EXISTS pg_trgm');
    }

    public function down(): void
    {
        // A extensão fica: derrubá-la quebraria qualquer outra busca que já a use.
    }
};
