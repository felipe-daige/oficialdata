<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;

/** Investigação, Estúdio, dossiês e pareceres. */
return new class extends Migration
{
    public function up(): void
    {
        // Casos e bens.
        Schema::create('investigacoes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('nome', 120);
            $table->string('alvo_documento', 14)->nullable();
            $table->jsonb('grafo')->nullable();
            $table->timestamps();
            $table->text('finalidade_lgpd')->nullable();
            $table->string('alvo_tipo', 20)->default('documento');
            $table->string('alvo_nome', 200)->nullable();
            $table->string('alvo_nome_canonico', 200)->nullable();
            $table->timestamp('alvo_confirmado_em')->nullable();
            $table->foreignId('alvo_cliente_id')->nullable()->constrained('clientes')->nullOnDelete();
            $table->string('alvo_semente', 120)->nullable();

            $table->index('alvo_cliente_id');
            $table->index(['user_id', 'alvo_tipo', 'alvo_semente'], 'investigacoes_semente_idx');
            $table->index(['user_id', 'updated_at']);
        });
        DB::statement('CREATE UNIQUE INDEX investigacoes_conta_id ON investigacoes (user_id, id)');

        Schema::create('identidades_declaradas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')
                ->constrained('users', indexName: 'identidades_declaradas_user_id_fkey')->cascadeOnDelete();
            $table->string('mascara', 20);
            $table->string('nome_canonico', 200);
            $table->string('documento', 11);
            $table->string('decisao', 12)->default('confirmada');
            $table->foreignId('investigacao_id')->nullable()
                ->constrained('investigacoes', indexName: 'identidades_declaradas_investigacao_id_fkey')
                ->nullOnDelete();
            $table->timestamp('created_at')->precision(null)->nullable();
            $table->timestamp('updated_at')->precision(null)->nullable();

            $table->unique(
                ['user_id', 'mascara', 'nome_canonico', 'documento'],
                'identidades_declaradas_user_mascara_nome_doc_unique',
            );
            $table->index(['user_id', 'mascara']);
        });

        Schema::create('bens_encontrados', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('cliente_id')->nullable()->constrained('clientes')->nullOnDelete();
            $table->foreignId('participante_id')->nullable()->constrained('participantes')->nullOnDelete();
            $table->string('alvo_tipo', 20);
            $table->string('alvo_documento', 14);
            $table->string('tipo', 30);
            $table->string('identificador', 120)->default('');
            $table->string('vinculo', 24)->default('INDETERMINADO');
            $table->string('confianca', 20);
            $table->string('descricao')->nullable();
            $table->string('uf', 2)->nullable();
            $table->string('municipio', 120)->nullable();
            $table->string('medida_tipo', 20)->nullable();
            $table->decimal('medida_valor', 18, 4)->nullable();
            $table->string('fonte', 40);
            $table->foreignId('consulta_lote_id')->nullable()->constrained('consulta_lotes')->nullOnDelete();
            $table->timestamp('consultado_em')->nullable();
            $table->jsonb('detalhes')->nullable();
            $table->timestamps();

            $table->unique(
                ['user_id', 'alvo_tipo', 'alvo_documento', 'tipo', 'identificador'],
                'bens_encontrados_alvo_bem_uq',
            );
            $table->index('alvo_documento', 'bens_encontrados_documento_idx');
            $table->index(['user_id', 'alvo_documento']);
            $table->index(['user_id', 'tipo']);
        });

        Schema::create('dossie_pedidos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('investigacao_id')->constrained('investigacoes')->cascadeOnDelete();
            $table->string('status', 20)->default('fila');
            $table->jsonb('opcoes')->default('{}');
            $table->string('arquivo_path')->nullable();
            $table->string('hash_doc', 32)->nullable();
            $table->integer('paginas')->nullable();
            $table->bigInteger('bytes')->nullable();
            $table->decimal('custo_reais', 10, 2)->nullable();
            $table->text('erro')->nullable();
            $table->timestamp('iniciado_em')->nullable();
            $table->timestamp('concluido_em')->nullable();
            $table->timestamps();

            $table->index(['investigacao_id', 'created_at']);
            $table->index(['user_id', 'status']);
        });

        // Pessoas e vínculos no Estúdio.
        // As chaves compostas impedem vínculos entre pessoas e investigações de contas diferentes.
        DB::unprepared(<<<'SQL'
            CREATE TABLE pessoas (
                id bigserial PRIMARY KEY,
                user_id bigint NOT NULL,
                documento varchar(14) NOT NULL,
                nome text,
                created_at timestamp NOT NULL DEFAULT now(),
                perfil jsonb NOT NULL DEFAULT '{}'::jsonb,
                perfil_revisao integer NOT NULL DEFAULT 0,
                identificacao text,
                CONSTRAINT pessoas_documento_check CHECK (documento ~ '^([0-9]{11}|[A-Z0-9]{12}[0-9]{2})$'),
                CONSTRAINT pessoas_user_id_documento_key UNIQUE (user_id, documento),
                CONSTRAINT pessoas_user_id_id_key UNIQUE (user_id, id),
                CONSTRAINT pessoas_user_id_fkey FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
            );

            CREATE UNIQUE INDEX clientes_conta_id ON clientes (user_id, id);
            CREATE UNIQUE INDEX participantes_conta_id ON participantes (user_id, id);

            ALTER TABLE pessoas
                ADD COLUMN cliente_id bigint,
                ADD COLUMN participante_id bigint,
                ADD CONSTRAINT pessoas_alvo_unico CHECK (num_nonnulls(cliente_id, participante_id) <= 1),
                ADD CONSTRAINT pessoas_conta_cliente_fk FOREIGN KEY (user_id, cliente_id)
                    REFERENCES clientes (user_id, id) ON DELETE SET NULL (cliente_id),
                ADD CONSTRAINT pessoas_conta_participante_fk FOREIGN KEY (user_id, participante_id)
                    REFERENCES participantes (user_id, id) ON DELETE SET NULL (participante_id);

            CREATE INDEX pessoas_cliente ON pessoas (user_id, cliente_id) WHERE cliente_id IS NOT NULL;
            CREATE INDEX pessoas_participante ON pessoas (user_id, participante_id) WHERE participante_id IS NOT NULL;

            -- Ao consolidar, a exclusão do participante limpa só a FK. O cliente já existe.
            CREATE OR REPLACE FUNCTION oficialdata_religar_pessoa() RETURNS trigger
            LANGUAGE plpgsql AS $$
            BEGIN
                SELECT id INTO NEW.cliente_id
                  FROM clientes
                 WHERE user_id = NEW.user_id AND documento = NEW.documento;
                RETURN NEW;
            END
            $$;

            CREATE TRIGGER pessoas_religar_cliente
            BEFORE UPDATE OF participante_id ON pessoas
            FOR EACH ROW WHEN (OLD.participante_id IS NOT NULL
                AND NEW.participante_id IS NULL AND NEW.cliente_id IS NULL)
            EXECUTE FUNCTION oficialdata_religar_pessoa();
            SQL);
        // Cadastro, empresa própria e os gatilhos que espelham clientes e participantes na pessoa.
        DB::unprepared(File::get(database_path('sql/pessoa_legado.sql')));

        Schema::create('pessoa_origens', function (Blueprint $table) {
            $table->id();
            $table->bigInteger('user_id');
            $table->bigInteger('pessoa_id');
            $table->bigInteger('investigacao_id')->nullable();
            $table->text('tipo');
            $table->text('referencia');
            $table->text('fonte');
            $table->text('papel');
            $table->bigInteger('partida')->nullable();
            $table->char('evento', 64);
            $table->timestamp('created_at')->precision(null)->default(DB::raw('now()'));

            $table->foreign(['user_id', 'investigacao_id'], 'pessoa_origens_user_id_investigacao_id_fkey')
                ->references(['user_id', 'id'])->on('investigacoes')->cascadeOnDelete();
            $table->foreign(['user_id', 'partida'], 'pessoa_origens_user_id_partida_fkey')
                ->references(['user_id', 'id'])->on('pessoas')->cascadeOnDelete();
            $table->foreign(['user_id', 'pessoa_id'], 'pessoa_origens_user_id_pessoa_id_fkey')
                ->references(['user_id', 'id'])->on('pessoas')->cascadeOnDelete();
            $table->unique(['user_id', 'evento'], 'pessoa_origens_user_id_evento_key');
        });
        DB::statement('CREATE INDEX pessoa_origens_busca ON pessoa_origens (user_id, pessoa_id, created_at DESC)');

        DB::unprepared(<<<'SQL'
            CREATE TABLE alvos (
                id bigserial PRIMARY KEY,
                user_id bigint NOT NULL,
                tipo text NOT NULL,
                valor text NOT NULL,
                apelido varchar(120),
                finalidade text NOT NULL,
                pessoa_id bigint,
                investigacao_id bigint,
                created_at timestamp NOT NULL DEFAULT now(),
                CONSTRAINT alvos_tipo_check CHECK (tipo IN ('placa', 'telefone', 'email', 'imovel', 'nome')),
                CONSTRAINT alvos_finalidade_check CHECK (btrim(finalidade) <> ''),
                CONSTRAINT alvos_user_id_fkey FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
                CONSTRAINT alvos_user_id_pessoa_id_fkey FOREIGN KEY (user_id, pessoa_id)
                    REFERENCES pessoas(user_id, id) ON DELETE SET NULL (pessoa_id),
                CONSTRAINT alvos_user_id_investigacao_id_fkey FOREIGN KEY (user_id, investigacao_id)
                    REFERENCES investigacoes(user_id, id) ON DELETE SET NULL (investigacao_id)
            );
            -- O nome pode repetir: homônimo ganha ficha própria.
            CREATE UNIQUE INDEX alvos_conta_valor ON alvos (user_id, tipo, valor) WHERE tipo <> 'nome';
            CREATE INDEX alvos_conta_lista ON alvos (user_id, id DESC);
            CREATE INDEX alvos_conta_caso ON alvos (user_id, investigacao_id, id DESC);
            CREATE INDEX alvos_conta_pessoa ON alvos (user_id, pessoa_id);
            SQL);

        Schema::create('investigacao_pessoa', function (Blueprint $table) {
            $table->bigInteger('user_id');
            $table->bigInteger('investigacao_id');
            $table->bigInteger('pessoa_id');
            $table->boolean('raiz')->default(false);
            $table->timestamp('created_at')->precision(null)->default(DB::raw('now()'));

            $table->primary(['user_id', 'investigacao_id', 'pessoa_id']);
            $table->foreign(['user_id', 'investigacao_id'], 'investigacao_pessoa_user_id_investigacao_id_fkey')
                ->references(['user_id', 'id'])->on('investigacoes')->cascadeOnDelete();
            $table->foreign(['user_id', 'pessoa_id'], 'investigacao_pessoa_user_id_pessoa_id_fkey')
                ->references(['user_id', 'id'])->on('pessoas')->cascadeOnDelete();
        });

        DB::unprepared(<<<'SQL'
            CREATE TABLE investigacao_relacoes (
                id bigserial PRIMARY KEY,
                user_id bigint NOT NULL,
                investigacao_id bigint NOT NULL,
                evento character(64) NOT NULL,
                de text NOT NULL,
                para text NOT NULL,
                tipo text NOT NULL,
                natureza text NOT NULL,
                evidencia jsonb NOT NULL,
                created_at timestamp NOT NULL DEFAULT now(),
                encerrada_em timestamp,
                CONSTRAINT investigacao_relacoes_natureza_check
                    CHECK (natureza IN ('origem', 'cruzamento', 'manual')),
                CONSTRAINT investigacao_relacoes_user_id_investigacao_id_fkey
                    FOREIGN KEY (user_id, investigacao_id) REFERENCES investigacoes(user_id, id) ON DELETE CASCADE
            );
            CREATE UNIQUE INDEX investigacao_relacoes_ativas
                ON investigacao_relacoes (user_id, investigacao_id, evento)
                WHERE encerrada_em IS NULL;
            CREATE INDEX investigacao_relacoes_contato
                ON investigacao_relacoes (user_id, para)
                WHERE natureza = 'origem' AND encerrada_em IS NULL;
            SQL);

        Schema::create('investigacao_painel', function (Blueprint $table) {
            $table->bigInteger('user_id');
            $table->bigInteger('investigacao_id');
            $table->jsonb('layout')->default('{}');
            $table->integer('revisao')->default(0);

            $table->primary(['user_id', 'investigacao_id']);
            $table->foreign(['user_id', 'investigacao_id'], 'investigacao_painel_user_id_investigacao_id_fkey')
                ->references(['user_id', 'id'])->on('investigacoes')->cascadeOnDelete();
        });

        // Assistente e pareceres.
        Schema::create('assistente_conversas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')
                ->constrained('users', indexName: 'assistente_conversas_user_id_fkey')->cascadeOnDelete();
            $table->foreignId('ator_id')
                ->constrained('users', indexName: 'assistente_conversas_ator_id_fkey')->cascadeOnDelete();
            $table->string('titulo', 160)->nullable();
            $table->string('contexto_tipo', 40)->nullable();
            $table->bigInteger('contexto_id')->nullable();
            $table->timestamp('encerrada_em')->nullable();
            $table->timestamps();
            $table->string('nonce', 64)->nullable();
            $table->timestamp('arquivada_em')->precision(null)->nullable();

            $table->index(['ator_id', 'arquivada_em', 'updated_at']);
            $table->index(['ator_id', 'created_at']);
        });

        Schema::create('assistente_mensagens', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conversa_id')
                ->constrained('assistente_conversas', indexName: 'assistente_mensagens_conversa_id_fkey')
                ->cascadeOnDelete();
            $table->string('papel', 20);
            $table->text('texto')->nullable();
            $table->jsonb('payload')->nullable();
            $table->boolean('incompleta')->default(false);
            $table->integer('tokens_entrada')->nullable();
            $table->integer('tokens_saida')->nullable();
            $table->timestamp('created_at')->nullable();
            $table->decimal('custo_reais', 12, 6)->nullable();
            $table->string('modelo', 60)->nullable();
            $table->smallInteger('rodadas')->nullable();
            $table->integer('duracao_ms')->nullable();

            $table->index(['conversa_id', 'id']);
        });

        Schema::create('assistente_pedidos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conversa_id')
                ->constrained('assistente_conversas', indexName: 'assistente_pedidos_conversa_id_fkey')
                ->cascadeOnDelete();
            $table->foreignId('user_id')
                ->constrained('users', indexName: 'assistente_pedidos_user_id_fkey')->cascadeOnDelete();
            $table->foreignId('ator_id')
                ->constrained('users', indexName: 'assistente_pedidos_ator_id_fkey')->cascadeOnDelete();
            $table->text('texto_mascarado');
            $table->string('intencao', 40)->nullable();
            $table->string('produto', 60)->nullable();
            $table->jsonb('lacunas')->nullable();
            $table->boolean('converteu')->default(false);
            $table->boolean('desistiu')->default(false);
            $table->integer('custo_centavos')->nullable();
            $table->integer('duracao_ms')->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index('created_at');
            $table->index(['intencao', 'created_at']);
        });

        Schema::create('pareceres_uso', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('estado', 40);
            $table->string('modelo', 60)->nullable();
            $table->integer('tokens_entrada')->nullable();
            $table->integer('tokens_saida')->nullable();
            $table->decimal('custo_brl', 10, 4)->nullable();
            $table->text('texto')->nullable();
            $table->string('acao_proposta', 40)->nullable();
            $table->decimal('valor_proposto', 10, 2)->nullable();
            $table->text('mensagem_proposta')->nullable();
            $table->string('decisao', 20)->default('pendente');
            $table->foreignId('decidido_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decidido_em')->nullable();
            $table->timestamp('creditado_em')->nullable();
            $table->decimal('gasto_em_14d', 10, 2)->nullable();
            $table->timestamp('avisado_em')->nullable();
            $table->timestamps();

            $table->index('decisao');
            $table->index(['user_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pareceres_uso');
        Schema::dropIfExists('assistente_pedidos');
        Schema::dropIfExists('assistente_mensagens');
        Schema::dropIfExists('assistente_conversas');
        Schema::dropIfExists('investigacao_painel');
        Schema::dropIfExists('investigacao_relacoes');
        Schema::dropIfExists('investigacao_pessoa');
        Schema::dropIfExists('alvos');
        Schema::dropIfExists('pessoa_origens');
        DB::unprepared(<<<'SQL'
            -- A coluna leva junto a chave e o índice; a função leva os gatilhos.
            DO $$
            DECLARE
                t text;
            BEGIN
                FOREACH t IN ARRAY ARRAY[
                    'consulta_resultados', 'consulta_lote_participantes', 'certidoes', 'certidao_pedidos',
                    'processos', 'monitoramento_consultas', 'alertas', 'bens_encontrados',
                    'monitoramento_assinaturas', 'vigilancias_parte', 'calculos_atualizacao',
                    'calculos_custo_processo', 'consulta_pendencias', 'relatorio_pedidos'
                ] LOOP
                    EXECUTE format('ALTER TABLE IF EXISTS %I DROP COLUMN IF EXISTS pessoa_id', t);
                END LOOP;
            END
            $$;
            DROP FUNCTION IF EXISTS oficialdata_ligar_pessoa() CASCADE;
            DROP FUNCTION IF EXISTS oficialdata_pessoa_do_legado(bigint, bigint, bigint);
            DROP FUNCTION IF EXISTS oficialdata_pessoa_sync_cliente() CASCADE;
            DROP FUNCTION IF EXISTS oficialdata_pessoa_sync_participante() CASCADE;
            DROP FUNCTION IF EXISTS oficialdata_pessoa_soltar_conta() CASCADE;
            DROP FUNCTION IF EXISTS oficialdata_religar_pessoa_participante() CASCADE;
            DROP FUNCTION IF EXISTS oficialdata_pessoa_de_cliente(bigint) CASCADE;
            DROP FUNCTION IF EXISTS oficialdata_pessoa_de_participante(bigint) CASCADE;
            DROP FUNCTION IF EXISTS oficialdata_cadastro_participante(bigint) CASCADE;
            DROP FUNCTION IF EXISTS oficialdata_doc_pessoa(text) CASCADE;
            SQL);
        Schema::dropIfExists('pessoas');
        DB::statement('DROP FUNCTION IF EXISTS oficialdata_religar_pessoa()');
        DB::statement('DROP INDEX IF EXISTS participantes_conta_id, clientes_conta_id');
        Schema::dropIfExists('dossie_pedidos');
        Schema::dropIfExists('bens_encontrados');
        Schema::dropIfExists('identidades_declaradas');
        Schema::dropIfExists('investigacoes');
    }
};
