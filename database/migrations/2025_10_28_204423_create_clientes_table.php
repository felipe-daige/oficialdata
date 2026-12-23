<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;

/** Clientes, dados privados e participantes da conta. */
return new class extends Migration
{
    public function up(): void
    {
        // Clientes e documentos.
        Schema::create('clientes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->enum('tipo_pessoa', ['PF', 'PJ'])->default('PJ');
            $table->string('documento');
            $table->string('nome')->nullable();
            $table->string('razao_social')->nullable();
            $table->string('telefone')->nullable();
            $table->string('email')->nullable();
            $table->boolean('ativo')->default(true);
            $table->timestamps();
            $table->boolean('is_empresa_propria')->default(false);
            $table->string('uf', 2)->nullable();
            $table->string('cep', 9)->nullable();
            $table->string('municipio')->nullable();
            $table->string('origem_tipo', 30)->nullable();
            $table->string('nome_fantasia')->nullable();
            $table->string('inscricao_estadual', 20)->nullable();
            $table->smallInteger('crt')->nullable();
            $table->string('endereco')->nullable();
            $table->string('numero', 20)->nullable();
            $table->string('complemento', 100)->nullable();
            $table->string('bairro', 100)->nullable();
            $table->string('situacao_cadastral', 50)->nullable();
            $table->string('regime_tributario', 50)->nullable();
            $table->string('cnpj_matriz', 14)->nullable();
            $table->string('suframa', 20)->nullable();
            $table->string('codigo_municipal', 10)->nullable();
            $table->decimal('capital_social', 15, 2)->nullable();
            $table->string('natureza_juridica', 100)->nullable();
            $table->string('porte', 50)->nullable();
            $table->date('data_inicio_atividade')->nullable();
            $table->string('cnae_principal', 10)->nullable();
            $table->string('cnae_principal_descricao')->nullable();
            $table->jsonb('cnaes_secundarios')->nullable();
            $table->jsonb('qsa')->nullable();
            $table->jsonb('origem_ref')->nullable();
            $table->text('regime_tributario_nota')->nullable();
            $table->string('regime_tributario_origem', 20)->nullable();
            $table->string('inscricao_municipal', 30)->nullable();

            $table->unique(['user_id', 'documento']);
            $table->index('cnae_principal');
            $table->index('cnpj_matriz');
        });

        Schema::create('certificados_digitais', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('cliente_id')->constrained('clientes')->cascadeOnDelete();
            $table->string('arquivo_path');
            $table->text('senha_cifrada');
            $table->string('cnpj', 14)->nullable();
            $table->string('titular_nome')->nullable();
            $table->date('validade');
            $table->string('status', 16)->default('ativo');
            $table->timestamps();

            $table->unique('cliente_id');
        });

        Schema::create('priv_docs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('cliente_id')->nullable()->constrained('clientes')->nullOnDelete();
            $table->string('document_type');
            $table->text('final_report_base64')->nullable();
            $table->text('document_text')->nullable();
            $table->timestamps();
        });

        Schema::create('priv_cpf_cadastro', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('cliente_id')->nullable()->constrained('clientes')->nullOnDelete();
            $table->string('cpf', 11);
            $table->string('nome')->nullable();
            $table->string('cod_pais', 5)->nullable()->default('1058');
            $table->string('uf', 2)->nullable();
            $table->string('codigo_municipal', 7)->nullable();
            $table->string('municipio_nome', 100)->nullable();
            $table->string('cep', 8)->nullable();
            $table->string('bairro', 60)->nullable();
            $table->string('endereco')->nullable();
            $table->string('numero', 10)->nullable();
            $table->string('complemento', 60)->nullable();
            $table->string('inscricao_estadual', 20)->nullable();
            $table->string('suframa', 9)->nullable();
            $table->timestamps();
            $table->string('inscricao_municipal', 30)->nullable();
            $table->date('birthdate')->nullable();
            $table->string('nome_mae')->nullable();
            $table->string('nome_pai')->nullable();
            $table->string('uf_nascimento', 2)->nullable();
            $table->string('titulo_eleitoral', 20)->nullable();
            $table->string('nome_oficial')->nullable();
            $table->string('sexo', 30)->nullable();

            $table->unique('cpf');
            $table->index('codigo_municipal');
            $table->index('nome');
            $table->index('uf');
        });

        Schema::create('priv_cpf_operacoes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cpf_id')->constrained('priv_cpf_cadastro')->cascadeOnDelete();
            $table->foreignId('cliente_id')->nullable()->constrained('clientes')->nullOnDelete();
            $table->string('cnpj_empresa', 14);
            $table->string('tipo_participacao', 20);
            $table->string('nfe_id', 44)->nullable();
            $table->string('modelo', 2)->nullable();
            $table->string('serie', 3)->nullable();
            $table->string('numero_doc', 20)->nullable();
            $table->date('data_emissao')->nullable();
            $table->date('data_operacao')->nullable();
            $table->char('tipo_operacao', 1)->nullable();
            $table->decimal('valor_total', 15, 2)->nullable();
            $table->decimal('valor_mercadorias', 15, 2)->nullable();
            $table->decimal('valor_frete', 15, 2)->nullable();
            $table->decimal('valor_desconto', 15, 2)->nullable();
            $table->string('uf_origem', 2)->nullable();
            $table->string('uf_destino', 2)->nullable();
            $table->string('ncm_principal', 8)->nullable();
            $table->string('descricao_resumo')->nullable();
            $table->string('arquivo_origem')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index('cnpj_empresa');
            $table->index('cpf_id');
            $table->index('data_emissao');
        });
        DB::statement('CREATE UNIQUE INDEX idx_op_chave ON priv_cpf_operacoes (nfe_id) WHERE nfe_id IS NOT NULL');

        Schema::create('priv_cpf_relacionamentos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cpf_id')->constrained('priv_cpf_cadastro')->cascadeOnDelete();
            $table->foreignId('cliente_id')->nullable()->constrained('clientes')->nullOnDelete();
            $table->string('cnpj', 14);
            $table->string('razao_social')->nullable();
            $table->string('tipo_relacao', 20);
            $table->integer('total_operacoes')->default(0);
            $table->decimal('valor_total', 18, 2)->default(0);
            $table->date('primeira_operacao')->nullable();
            $table->date('ultima_operacao')->nullable();
            $table->timestamps();

            $table->unique(['cpf_id', 'cnpj', 'tipo_relacao'], 'idx_rel_unique');
            $table->index('cnpj');
            $table->index('cpf_id');
        });

        // Participantes e grupos.
        // O CHECK de papel preserva varchar(30). O enum do Blueprint geraria varchar(255).
        DB::unprepared(<<<'SQL'
            CREATE TABLE participantes (
                id bigserial PRIMARY KEY,
                user_id bigint NOT NULL,
                cliente_id bigint NOT NULL,
                documento varchar(14),
                razao_social varchar(255),
                nome_fantasia varchar(255),
                situacao_cadastral varchar(255),
                regime_tributario varchar(255),
                uf varchar(2),
                cnpj_matriz varchar(14),
                inscricao_estadual varchar(255),
                suframa varchar(255),
                endereco varchar(255),
                numero varchar(255),
                complemento varchar(255),
                bairro varchar(255),
                codigo_municipal varchar(255),
                cep varchar(8),
                latitude numeric(10,8),
                longitude numeric(11,8),
                municipio varchar(100),
                telefone varchar(20),
                crt smallint,
                importacao_efd_id bigint,
                origem_tipo varchar(255),
                origem_ref json,
                ultima_consulta_em timestamp(0),
                created_at timestamp(0),
                updated_at timestamp(0),
                importacao_xml_id bigint,
                capital_social numeric(15,2),
                natureza_juridica varchar(100),
                porte varchar(50),
                data_inicio_atividade date,
                cnae_principal varchar(10),
                cnae_principal_descricao varchar(255),
                cnaes_secundarios jsonb,
                qsa jsonb,
                tipo_documento varchar(2) NOT NULL DEFAULT 'PJ',
                regime_tributario_nota text,
                regime_tributario_origem varchar(20),
                inscricao_municipal varchar(255),
                papel varchar(30) NOT NULL DEFAULT 'investigado',
                CONSTRAINT participantes_papel_check
                    CHECK (papel IN ('contraparte_comercial', 'parte_processual', 'investigado')),
                CONSTRAINT participantes_user_id_cnpj_unique UNIQUE (user_id, documento),
                CONSTRAINT participantes_cliente_id_foreign
                    FOREIGN KEY (cliente_id) REFERENCES clientes(id) ON DELETE RESTRICT,
                CONSTRAINT participantes_user_id_foreign
                    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
            );
            CREATE INDEX participantes_cnae_principal_index ON participantes (cnae_principal);
            CREATE INDEX participantes_cnpj_index ON participantes (documento);
            CREATE INDEX participantes_cnpj_matriz_index ON participantes (cnpj_matriz);
            CREATE INDEX participantes_importacao_participante_id_index ON participantes (importacao_efd_id);
            CREATE INDEX participantes_porte_index ON participantes (porte);
            CREATE INDEX participantes_user_id_papel_index ON participantes (user_id, papel);
            SQL);

        Schema::create('participantes_grupos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('nome');
            $table->string('cor', 7)->nullable();
            $table->text('descricao')->nullable();
            $table->boolean('is_auto')->default(false);
            $table->timestamps();

            $table->index(['user_id', 'nome']);
        });

        Schema::create('participantes_grupos_pivot', function (Blueprint $table) {
            $table->foreignId('participante_id')->constrained('participantes')->cascadeOnDelete();
            $table->foreignId('participantes_grupo_id')->constrained('participantes_grupos')->cascadeOnDelete();
            $table->timestamps();

            $table->primary(['participante_id', 'participantes_grupo_id']);
        });

        Schema::create('participante_scores', function (Blueprint $table) {
            $table->id();
            $table->foreignId('participante_id')->nullable()->constrained('participantes')->cascadeOnDelete();
            $table->foreignId('cliente_id')->nullable()->constrained('clientes')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->smallInteger('score_cadastral')->nullable();
            $table->smallInteger('score_cnd_federal')->nullable();
            $table->smallInteger('score_cnd_estadual')->nullable();
            $table->smallInteger('score_fgts')->nullable();
            $table->smallInteger('score_trabalhista')->nullable();
            $table->smallInteger('score_total')->nullable();
            $table->string('classificacao', 20)->nullable();
            $table->timestamp('ultima_consulta_em')->nullable();
            $table->timestamp('proxima_consulta_em')->nullable();
            $table->jsonb('dados_consultados')->nullable();
            $table->timestamps();
            $table->smallInteger('score_credito_reforma')->nullable();
            $table->jsonb('eixos')->nullable();
            $table->jsonb('cobertura')->nullable();
            $table->smallInteger('metodologia_versao')->nullable();

            $table->unique('cliente_id');
            $table->unique('participante_id');
            $table->index('classificacao');
            $table->index('score_total');
            $table->index('user_id');
        });

        DB::unprepared(File::get(database_path('sql/identidade_cliente_participante.sql')));
    }

    public function down(): void
    {
        Schema::dropIfExists('participante_scores');
        Schema::dropIfExists('participantes_grupos_pivot');
        Schema::dropIfExists('participantes_grupos');
        Schema::dropIfExists('participantes');
        Schema::dropIfExists('priv_cpf_relacionamentos');
        Schema::dropIfExists('priv_cpf_operacoes');
        Schema::dropIfExists('priv_cpf_cadastro');
        Schema::dropIfExists('priv_docs');
        Schema::dropIfExists('certificados_digitais');
        Schema::dropIfExists('clientes');

        DB::unprepared(<<<'SQL'
            DROP FUNCTION IF EXISTS oficialdata_consolidar_cliente_exclusivo();
            DROP FUNCTION IF EXISTS oficialdata_travar_cliente_exclusivo();
            DROP FUNCTION IF EXISTS oficialdata_guardar_participante_exclusivo();
            DROP FUNCTION IF EXISTS oficialdata_consolidar_participante_cliente(bigint, bigint);
            DROP FUNCTION IF EXISTS oficialdata_travar_identidade(bigint, text);
            DROP FUNCTION IF EXISTS oficialdata_documento_normalizado(text);
            SQL);
    }
};
