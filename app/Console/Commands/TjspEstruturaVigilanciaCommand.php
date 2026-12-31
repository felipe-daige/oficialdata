<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Instalação opcional da descoberta TJSP em uma base já migrada. */
class TjspEstruturaVigilanciaCommand extends Command
{
    protected $signature = 'tjsp:estrutura-vigilancia {--aplicar : instala somente o delta aditivo, após conferir a prévia}';

    protected $description = 'Inspeciona ou instala o estado persistido da descoberta TJSP sem ativar o motor ou enviar alertas';

    public function handle(): int
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            $this->error('Delta preparado para PostgreSQL.');

            return self::FAILURE;
        }
        $this->line('Banco efetivo: '.DB::selectOne('select current_database() as nome')->nome);
        $colunas = ['inicio_vigilancia_em', 'tjsp_ultima_tentativa_em', 'tjsp_ultima_valida_em', 'tjsp_ultima_completa_em'];
        $tabelas = ['vigilancia_execucoes', 'processo_documentos', 'vigilancia_descobertas', 'eproc_distribuicao_coletas'];
        foreach ($colunas as $coluna) {
            $this->line('vigilancias_parte.'.$coluna.': '.(Schema::hasColumn('vigilancias_parte', $coluna) ? 'existente' : 'adicionar timestamp nullable'));
        }
        foreach ($tabelas as $tabela) {
            $this->line($tabela.': '.(Schema::hasTable($tabela) ? 'existente' : 'criar para descoberta TJSP'));
        }
        $this->line('Nenhuma coluna existente é reescrita; nenhum dado é removido. Gates e fontes comerciais preservados.');
        if (! $this->option('aplicar')) {
            return self::SUCCESS;
        }
        DB::transaction(function () use ($colunas) {
            DB::statement("SET LOCAL lock_timeout = '2s'");
            DB::select('select pg_advisory_xact_lock(hashtextextended(?, 0))', ['schema:descoberta-tjsp']);
            $this->prepararDescobertaTjsp($colunas);
        });
        $this->info('Delta aplicado; motor e envio continuam dependendo dos gates próprios.');

        return self::SUCCESS;
    }

    private function prepararDescobertaTjsp(array $colunas): void
    {
        if (! Schema::hasTable('eproc_distribuicao_coletas')) {
            Schema::create('eproc_distribuicao_coletas', function (Blueprint $table) {
                $table->id();
                $table->string('tribunal', 5)->default('8.26');
                $table->unsignedTinyInteger('grau');
                $table->date('dia');
                $table->string('status', 24)->default('prevista');
                $table->unsignedInteger('tentativas')->default(0);
                $table->unsignedInteger('total_declarado')->nullable();
                $table->unsignedInteger('total_gravado')->nullable();
                $table->unsignedInteger('partes_gravadas')->nullable();
                $table->string('sha256', 64)->nullable();
                $table->text('motivo')->nullable();
                $table->timestamp('iniciada_em')->nullable();
                $table->timestamp('finalizada_em')->nullable();
                $table->timestamp('ultima_completa_em')->nullable();
                $table->timestamps();
                $table->string('base', 4)->default('');
                $table->unique(['tribunal', 'grau', 'base', 'dia']);
            });
        }
        foreach ($colunas as $coluna) {
            if (! Schema::hasColumn('vigilancias_parte', $coluna)) {
                Schema::table('vigilancias_parte', fn (Blueprint $table) => $table->timestamp($coluna)->nullable());
            }
        }

        if (! Schema::hasTable('vigilancia_execucoes')) {
            Schema::create('vigilancia_execucoes', function (Blueprint $table) {
                $table->id();
                $table->foreignId('vigilancia_id')->constrained('vigilancias_parte')->onDelete('cascade');
                $table->foreignId('user_id')->constrained('users')->onDelete('cascade');
                $table->string('documento', 20);
                $table->string('status', 32)->default('pendente');
                $table->timestamp('iniciada_em');
                $table->timestamp('finalizada_em')->nullable();
                $table->jsonb('acervos');
                $table->timestamps();
                $table->index(['vigilancia_id', 'finalizada_em']);
            });
        }

        // `processo_vinculos` liga dois processos (apensos), não processo × documento.
        if (! Schema::hasTable('processo_documentos')) {
            Schema::create('processo_documentos', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained('users')->onDelete('cascade');
                $table->foreignId('processo_id')->constrained('processos')->onDelete('cascade');
                $table->string('documento', 20);
                $table->string('identidade', 24)->default('pendente');
                $table->string('papel', 80)->nullable();
                $table->jsonb('evidencias');
                $table->timestamp('primeira_deteccao_em');
                $table->timestamp('ultima_deteccao_em');
                $table->timestamps();
                $table->unique(['processo_id', 'documento']);
                $table->index(['user_id', 'documento']);
            });
        }

        if (! Schema::hasTable('vigilancia_descobertas')) {
            Schema::create('vigilancia_descobertas', function (Blueprint $table) {
                $table->id();
                $table->foreignId('execucao_id')->constrained('vigilancia_execucoes')->onDelete('cascade');
                $table->foreignId('processo_documento_id')->constrained('processo_documentos')->onDelete('cascade');
                $table->string('acervo', 40);
                $table->unsignedTinyInteger('grau');
                $table->boolean('linha_de_base');
                $table->string('evento', 32);
                $table->jsonb('evidencia');
                $table->timestamp('detectada_em');
                $table->timestamp('alertada_em')->nullable();
                $table->timestamps();
                $table->unique(['execucao_id', 'processo_documento_id', 'acervo'], 'descoberta_execucao_documento_acervo');
            });
        }
    }
}
