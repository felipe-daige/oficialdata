<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class ProcessosMigrarPastasCommand extends Command
{
    protected $signature = 'processos:migrar-pastas {--aplicar : Renomeia a estrutura existente, preservando os registros}';

    protected $description = 'Confere e migra os nomes de pastas do acervo sem recriar tabelas';

    public function handle(): int
    {
        foreach (['processo_gavetas', 'processo_pastas', 'processo_gaveta_itens', 'processo_pasta_itens', 'processo_colagens'] as $tabela) {
            $this->line($tabela.': '.(Schema::hasTable($tabela) ? DB::table($tabela)->count().' registros' : 'ausente'));
        }

        if (! $this->option('aplicar')) {
            $this->info('Prévia somente. Use --aplicar para renomear tabelas, colunas, índices e constraints em transação.');

            return self::SUCCESS;
        }

        $this->migrarNomesPastasProcessos();
        $this->info('Estrutura de pastas migrada; registros e vínculos preservados.');

        return self::SUCCESS;
    }

    private function migrarNomesPastasProcessos(): void
    {
        DB::transaction(function () {
            DB::statement("SET LOCAL lock_timeout = '5s'");
            $tabelas = ['processo_gavetas' => 'processo_pastas', 'processo_gaveta_itens' => 'processo_pasta_itens'];
            foreach ($tabelas as $antiga => $nova) {
                if (Schema::hasTable($antiga) && Schema::hasTable($nova)) {
                    throw new \RuntimeException("As tabelas {$antiga} e {$nova} coexistem; migração interrompida sem alterar dados.");
                }
            }
            foreach ($tabelas as $antiga => $nova) {
                if (Schema::hasTable($antiga)) {
                    Schema::rename($antiga, $nova);
                }
            }
            foreach (['processo_pasta_itens', 'processo_colagens'] as $tabela) {
                foreach (['gaveta_id' => 'pasta_id', 'gaveta_nome' => 'pasta_nome'] as $antiga => $nova) {
                    if (Schema::hasColumn($tabela, $antiga)) {
                        if (Schema::hasColumn($tabela, $nova)) {
                            throw new \RuntimeException("Colunas conflitantes em {$tabela}; migração revertida.");
                        }
                        Schema::table($tabela, fn (Blueprint $table) => $table->renameColumn($antiga, $nova));
                    }
                }
            }

            // As FKs mantêm os vínculos ao renomear uma tabela. Ajustamos também os nomes
            // das restrições e dos índices independentes para coincidir com a instalação nova.
            $grammar = DB::connection()->getQueryGrammar();
            $quote = fn (string $nome) => $grammar->wrap($nome);
            $restricoes = DB::select(<<<'SQL'
                SELECT c.relname AS tabela, con.conname AS nome
                FROM pg_constraint con
                JOIN pg_class c ON c.oid = con.conrelid
                WHERE c.relnamespace = current_schema()::regnamespace
                  AND c.relname IN ('processo_pastas', 'processo_pasta_itens', 'processo_colagens')
                  AND con.conname LIKE '%gaveta%'
                SQL);
            foreach ($restricoes as $item) {
                $nova = str_replace('gaveta', 'pasta', $item->nome);
                DB::statement('ALTER TABLE '.$quote($item->tabela).' RENAME CONSTRAINT '.$quote($item->nome).' TO '.$quote($nova));
            }

            $indices = DB::select(<<<'SQL'
                SELECT indexname AS nome
                FROM pg_indexes
                WHERE schemaname = current_schema()
                  AND tablename IN ('processo_pastas', 'processo_pasta_itens', 'processo_colagens')
                  AND indexname LIKE '%gaveta%'
                SQL);
            foreach ($indices as $item) {
                $novo = str_replace('gaveta', 'pasta', $item->nome);
                DB::statement('ALTER INDEX '.$quote($item->nome).' RENAME TO '.$quote($novo));
            }

            DB::statement('ALTER SEQUENCE IF EXISTS processo_gavetas_id_seq RENAME TO processo_pastas_id_seq');
        });
    }
}
