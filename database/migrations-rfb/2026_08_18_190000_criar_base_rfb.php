<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Base do dump da RFB — só o que SOBREVIVE à carga mensal.
 *
 * O snapshot de sócios em si não está aqui: ele nasce e morre a cada competência, com nome próprio
 * (`socios_202608`), criado pelo `ImportadorSocios` e publicado na view `socios`. Migration para
 * tabela que é substituída inteira todo mês seria cerimônia — o que precisa de migration é o que
 * acumula: o ledger das cargas e os eventos de entrada/saída.
 *
 * Roda no banco `rfb`, não no `oficialdata`:
 *   php artisan migrate --database=rfb --path=database/migrations-rfb
 */
return new class extends Migration
{
    protected $connection = 'rfb';

    public function up(): void
    {
        Schema::connection('rfb')->create('rfb_carga', function (Blueprint $t) {
            $t->id();
            $t->char('competencia', 7)->index();          // AAAA-MM da publicação da RFB
            $t->string('tabela', 63);                     // snapshot que esta carga gerou
            $t->timestampTz('iniciada_em');
            $t->timestampTz('terminada_em')->nullable();
            $t->unsignedInteger('arquivos')->default(0);
            $t->unsignedBigInteger('bytes')->default(0);
            $t->unsignedBigInteger('linhas')->default(0);
            $t->unsignedBigInteger('entradas')->nullable();  // null = primeira carga, sem com quem comparar
            $t->unsignedBigInteger('saidas')->nullable();
            $t->text('erro')->nullable();
        });

        /**
         * Entradas e saídas apuradas pelo diff entre a competência nova e a anterior.
         *
         * É a única forma de ter **data de saída**: o arquivo da RFB traz `data_entrada_sociedade`
         * e nada sobre saída — quem sai simplesmente some do arquivo do mês seguinte. Daí a
         * resolução mensal e o nome honesto da coluna: `competencia` é o mês em que a ausência foi
         * DETECTADA, não o dia em que a alteração foi arquivada na junta.
         */
        Schema::connection('rfb')->create('rfb_socio_evento', function (Blueprint $t) {
            $t->id();
            $t->char('competencia', 7);
            $t->char('tipo', 1);                          // E = entrada, S = saída
            $t->char('cnpj_basico', 8);
            $t->string('doc_socio', 14);
            $t->text('nome_socio');
            $t->char('qualificacao', 2)->nullable();
            $t->char('data_entrada', 8)->nullable();

            $t->index(['doc_socio', 'nome_socio'], 'ix_evento_doc_nome');
            $t->index(['cnpj_basico']);
            $t->index(['competencia', 'tipo']);
        });

        /**
         * Dívida ativa da União pelos dados abertos TRIMESTRAIS da PGFN (2026-09-25) — mesma casa
         * do dump da RFB pelo mesmo motivo: dado público que se reconstrói da origem, fora do
         * backup diário. O snapshot (`pgfn_inscricoes_c<id>`) nasce e morre a cada trimestre,
         * publicado na view `pgfn_inscricoes` pelo `SincronizacaoDevedoresPgfn`; aqui fica só o
         * que acumula. Ver docs/plataforma/camada-consultas/fontes-sancao-caminho-proprio.md §8.
         */
        Schema::connection('rfb')->create('pgfn_carga', function (Blueprint $t) {
            $t->id();
            $t->string('trimestre', 20)->index();         // pasta da origem: 2026_trimestre_02
            $t->string('tabela', 63);
            $t->timestampTz('iniciada_em');
            $t->timestampTz('terminada_em')->nullable();
            $t->unsignedInteger('arquivos')->default(0);
            $t->unsignedBigInteger('bytes')->default(0);
            $t->unsignedBigInteger('linhas')->default(0);
            $t->unsignedBigInteger('descartadas')->default(0);
            $t->unsignedBigInteger('entradas')->nullable();  // null = primeira carga
            $t->unsignedBigInteger('saidas')->nullable();
            $t->text('erro')->nullable();
        });

        /**
         * Inscrições que ENTRARAM ou SAÍRAM entre dois trimestres, por (sistema, inscrição, devedor).
         * Saída não é "quitou": pode ser extinção, parcelamento que tirou da lista ou baixa — o
         * rótulo honesto é "deixou de constar", detectado no trimestre de `trimestre`.
         */
        Schema::connection('rfb')->create('pgfn_inscricao_evento', function (Blueprint $t) {
            $t->id();
            $t->string('trimestre', 20);
            $t->char('tipo', 1);                          // E = entrou, S = saiu
            $t->char('sistema', 4);
            $t->string('doc', 14);
            $t->text('nome');
            $t->text('inscricao');
            $t->decimal('valor', 18, 2)->nullable();

            $t->index(['doc', 'nome'], 'ix_pgfn_evento_doc_nome');
            $t->index(['trimestre', 'tipo']);
        });

        $this->upListasPublicas();
    }

    /**
     * Ledger das listas públicas (OFAC, ONU, ICIJ, lista suja do MTE). Como na PGFN, o dado vive
     * numa tabela por carga (`lista_<lista>_c<id>`, criada pela `SincronizacaoListasPublicas`)
     * publicada pela view `lista_<lista>`; aqui fica só o que acumula. `hash` dos arquivos baixados
     * evita recarregar o que não mudou. Ver docs/plataforma/camada-consultas/listas-publicas.md.
     */
    public function upListasPublicas(): void
    {
        Schema::connection('rfb')->create('lista_publica_carga', function (Blueprint $t) {
            $t->id();
            $t->string('lista', 20)->index();
            $t->string('tabela', 63);
            $t->string('versao', 20)->nullable();
            $t->char('hash', 64)->nullable();
            $t->timestampTz('iniciada_em');
            $t->timestampTz('terminada_em')->nullable();
            $t->unsignedBigInteger('bytes')->default(0);
            $t->unsignedBigInteger('linhas')->default(0);
            $t->text('erro')->nullable();
        });
    }

    public function down(): void
    {
        Schema::connection('rfb')->dropIfExists('lista_publica_carga');
        Schema::connection('rfb')->dropIfExists('pgfn_inscricao_evento');
        Schema::connection('rfb')->dropIfExists('pgfn_carga');
        Schema::connection('rfb')->dropIfExists('rfb_socio_evento');
        Schema::connection('rfb')->dropIfExists('rfb_carga');
    }
};
