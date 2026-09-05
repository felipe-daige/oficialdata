<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // Busca acento-insensível (unaccent) nas consultas de participantes/clientes.
        DB::statement('CREATE EXTENSION IF NOT EXISTS unaccent');

        // Tabela principal de participantes (Monitoramento)
        Schema::create('participantes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            // Participante existe no CONTEXTO de um cliente (docs/plataforma/identidade/README.md §F1).
            // `restrict` é REDE, não caminho: o destroy do ClienteController reatribui antes de
            // apagar. `cascade` foi descartado (apagaria consultas, certidões, score e assinaturas
            // pagas junto); `set null` vira contradição com NOT NULL.
            $table->foreignId('cliente_id')->constrained('clientes')->onDelete('restrict');
            $table->string('cnpj', 14)->nullable()->index();
            $table->string('razao_social')->nullable();
            $table->string('nome_fantasia')->nullable();
            $table->string('situacao_cadastral')->nullable();
            $table->string('regime_tributario')->nullable();
            $table->string('regime_tributario_nota')->nullable();
            // null = RFB direta | 'matriz' = RFB no CNPJ da matriz | 'estimado' = inferido pelo sistema
            $table->string('regime_tributario_origem', 20)->nullable();
            $table->string('uf', 2)->nullable();
            $table->string('cnpj_matriz', 14)->nullable()->index();
            $table->string('inscricao_estadual')->nullable();
            // IM: número estável, resolvido 1× e persistido; nunca reconsultado (só a CND municipal).
            $table->string('inscricao_municipal')->nullable();
            $table->string('suframa')->nullable();
            $table->string('endereco')->nullable();
            $table->string('numero')->nullable();
            $table->string('complemento')->nullable();
            $table->string('bairro')->nullable();
            $table->string('codigo_municipal')->nullable();
            $table->string('cep', 8)->nullable();
            $table->decimal('latitude', 10, 8)->nullable();
            $table->decimal('longitude', 11, 8)->nullable();
            $table->string('municipio', 100)->nullable();
            $table->string('telefone', 20)->nullable();
            $table->smallInteger('crt')->nullable(); // 1=Simples, 2=Excesso, 3=Normal
            $table->unsignedBigInteger('importacao_participante_id')->nullable()->index(); // FK sem constraint (criada depois)
            $table->string('origem_tipo')->nullable(); // SPED_EFD_FISCAL, SPED_EFD_CONTRIB, NFE, NFSE, MANUAL
            $table->json('origem_ref')->nullable(); // {"arquivo": "...", "importado_em": "..."}
            // Papel na carteira: DECLARADO por cada porta de entrada, nunca derivado na leitura
            // (docs/plataforma/identidade/README.md §F2). NOT NULL + DEFAULT + CHECK são trava de BANCO, não
            // só de app — mesma lição de `cliente_id` em F1: os estados inválidos que apareceram
            // em produção vieram de caminhos de CÓDIGO, e validação de app não impede o próximo.
            // O default é `investigado` de propósito: um escritor que esquecer de declarar fica
            // com o rótulo que a auditoria denuncia, não com o que passa despercebido.
            $table->string('papel', 30)->default(\App\Support\PapelParticipante::PADRAO);
            $table->timestamp('ultima_consulta_em')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'cnpj']); // CNPJ único por usuário
            // Serve o filtro da listagem, que é sempre escopado por usuário.
            $table->index(['user_id', 'papel']);
        });

        // O enum vive em PapelParticipante; o CHECK é a cópia que o banco sabe cobrar.
        DB::statement(sprintf(
            "ALTER TABLE participantes ADD CONSTRAINT participantes_papel_check CHECK (papel IN ('%s'))",
            implode("','", \App\Support\PapelParticipante::valores())
        ));

        // Tabela de grupos de participantes
        Schema::create('participantes_grupos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            $table->string('nome');
            $table->string('cor', 7)->nullable(); // Cor do badge (hex: #RRGGBB)
            $table->text('descricao')->nullable();
            $table->boolean('is_auto')->default(false); // Grupo criado automaticamente (ex: importação SPED)
            $table->timestamps();

            $table->index(['user_id', 'nome']);
        });

        // Tabela pivot para relação many-to-many
        Schema::create('participantes_grupos_pivot', function (Blueprint $table) {
            $table->foreignId('participante_id')->constrained('participantes')->onDelete('cascade');
            $table->foreignId('participantes_grupo_id')->constrained('participantes_grupos')->onDelete('cascade');
            $table->timestamps();

            $table->primary(['participante_id', 'participantes_grupo_id'], 'participantes_grupos_pivot_pk');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('participantes_grupos_pivot');
        Schema::dropIfExists('participantes_grupos');
        Schema::dropIfExists('participantes');
    }
};
