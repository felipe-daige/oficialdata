<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Acervo de processos, monitoramento judicial e cálculos. */
return new class extends Migration
{
    public function up(): void
    {
        // Acervo, pastas e movimentações.
        Schema::create('processos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('participante_id')->nullable()->constrained('participantes')->nullOnDelete();
            $table->foreignId('cliente_id')->nullable()->constrained('clientes')->nullOnDelete();
            $table->string('numero_cnj', 20);
            $table->string('numero_formatado', 30)->nullable();
            $table->string('tribunal', 8)->nullable();
            $table->smallInteger('grau')->nullable();
            $table->string('fonte_chave', 60)->nullable();
            $table->string('classe', 180)->nullable();
            $table->string('assunto', 180)->nullable();
            $table->string('foro', 180)->nullable();
            $table->string('vara', 180)->nullable();
            $table->string('juiz', 180)->nullable();
            $table->decimal('valor_acao', 15, 2)->nullable();
            $table->jsonb('polos')->nullable();
            $table->jsonb('extras')->nullable();
            $table->timestamp('distribuicao_em')->nullable();
            $table->timestamp('primeira_vez_em')->nullable();
            $table->timestamp('ultima_vez_visto_em')->nullable();
            $table->timestamp('ultima_verificacao_em')->nullable();
            $table->boolean('possivel_lacuna')->default(false);
            $table->date('lacuna_de')->nullable();
            $table->date('lacuna_ate')->nullable();
            $table->boolean('monitorado')->default(false);
            $table->timestamp('monitorado_desde')->nullable();
            $table->smallInteger('frequencia_dias')->default(1);
            $table->smallInteger('frequencia_escolhida')->nullable();
            $table->timestamp('proxima_varredura_em')->nullable();
            $table->timestamp('cobrado_ate')->nullable();
            $table->string('monitoramento_pausado_motivo', 20)->nullable();
            $table->boolean('ativo')->default(true);
            $table->timestamps();
            $table->string('area', 60)->nullable();
            $table->jsonb('numeros_alternativos')->nullable();
            $table->text('numeros_busca')->nullable();
            $table->timestamp('visto_em')->nullable();
            $table->timestamp('monitorado_ate')->nullable();
            $table->text('eproc_chave')->nullable();
            $table->timestamp('arquivado_em')->nullable();
            $table->timestamp('excluido_em')->nullable();
            $table->decimal('prepago_valor', 10, 2)->nullable();
            $table->boolean('prepago_mensalidade')->nullable();

            $table->unique(['user_id', 'numero_cnj']);
            $table->index(['monitorado', 'cobrado_ate']);
            $table->index(['monitorado', 'proxima_varredura_em']);
            $table->index(['user_id', 'area']);
            $table->index(['user_id', 'arquivado_em']);
            $table->index(['user_id', 'participante_id']);
            $table->index(['user_id', 'ultima_vez_visto_em']);
        });

        Schema::create('processo_vinculos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('processo_id')->constrained('processos')->cascadeOnDelete();
            $table->string('numero_cnj', 20);
            $table->string('tipo', 16);
            $table->string('classe', 180)->nullable();
            $table->text('motivo')->nullable();
            $table->date('vinculado_em')->nullable();
            $table->foreignId('processo_ligado_id')->nullable()->constrained('processos')->nullOnDelete();
            $table->timestamps();

            $table->unique(['processo_id', 'numero_cnj', 'tipo']);
            $table->index('processo_ligado_id');
        });

        Schema::create('processo_movimentacoes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('processo_id')->constrained('processos')->cascadeOnDelete();
            $table->date('data');
            $table->text('texto');
            $table->string('hash', 40);
            $table->string('tier', 12)->nullable();
            $table->string('rotulo', 160)->nullable();
            $table->date('prazo_inicio_em')->nullable();
            $table->timestamp('detectada_em')->nullable();
            $table->timestamp('notificada_em')->nullable();
            $table->timestamps();
            $table->timestamp('vespera_avisada_em')->nullable();
            $table->text('teor')->nullable();
            $table->boolean('historica')->default(false);

            $table->unique(['processo_id', 'data', 'hash']);
            $table->index(['prazo_inicio_em', 'vespera_avisada_em'], 'proc_mov_vespera_index');
            $table->index(['notificada_em', 'tier']);
            $table->index(['processo_id', 'data']);
        });

        Schema::create('processo_alteracoes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('processo_id')->constrained('processos')->cascadeOnDelete();
            $table->string('campo', 40);
            $table->text('de')->nullable();
            $table->text('para')->nullable();
            $table->timestamp('detectada_em');
            $table->timestamps();
            $table->timestamp('notificada_em')->nullable();

            $table->index('notificada_em');
            $table->index(['processo_id', 'detectada_em']);
        });

        Schema::create('movimentacao_rotulos', function (Blueprint $table) {
            $table->id();
            $table->string('rotulo', 160);
            $table->string('tier', 12);
            $table->string('origem', 16)->default('desconhecido');
            $table->text('exemplo_texto')->nullable();
            $table->integer('visto_count')->default(0);
            $table->timestamp('primeiro_visto_em')->nullable();
            $table->timestamps();

            $table->unique('rotulo');
            $table->index(['origem', 'visto_count']);
        });

        Schema::create('processo_pastas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('nome', 120);
            $table->bigInteger('criado_por')->nullable();
            $table->timestamps();
            $table->smallInteger('cor')->default(0);

            $table->unique(['user_id', 'nome']);
        });

        Schema::create('processo_pasta_itens', function (Blueprint $table) {
            $table->foreignId('pasta_id')->constrained('processo_pastas')->cascadeOnDelete();
            $table->foreignId('processo_id')->constrained('processos')->cascadeOnDelete();
            $table->timestamp('created_at')->nullable();

            $table->unique(['pasta_id', 'processo_id']);
            $table->index('processo_id');
        });

        Schema::create('processo_colagens', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->bigInteger('criado_por')->nullable();
            $table->foreignId('pasta_id')->nullable()->constrained('processo_pastas')->nullOnDelete();
            $table->string('pasta_nome', 120);
            $table->jsonb('itens');
            $table->decimal('cobrado', 12, 2)->default(0);
            $table->timestamp('confirmada_em');
            $table->timestamps();

            $table->index(['user_id', 'pasta_id']);
        });

        // Estúdio de processos.
        $this->prepararEstudioProcessos();

        // Monitoramento por parte, OAB e publicação.
        // A descoberta opcional do TJSP é instalada por tjsp:estrutura-vigilancia.
        Schema::create('vigilancias_parte', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('participante_id')->nullable()->constrained('participantes')->cascadeOnDelete();
            $table->foreignId('cliente_id')->nullable()->constrained('clientes')->cascadeOnDelete();
            $table->string('tribunal', 8);
            $table->smallInteger('grau')->default(1);
            $table->string('status', 16)->default('ativa');
            $table->smallInteger('frequencia_dias')->default(1);
            $table->smallInteger('paginas_por_varredura')->default(1);
            $table->smallInteger('proxima_pagina')->default(1);
            $table->smallInteger('paginas_conhecidas')->nullable();
            $table->decimal('preco_mensal', 10, 2)->default(0);
            $table->timestamp('proxima_varredura_em')->nullable();
            $table->timestamp('ultima_varredura_em')->nullable();
            $table->timestamp('cobrado_ate')->nullable();
            $table->string('pausada_motivo', 24)->nullable();
            $table->timestamps();
            $table->integer('varreduras_total')->default(0);
            $table->boolean('inclusa_plano')->default(false);
            $table->boolean('cobranca_por_verificacao')->default(false);
            $table->jsonb('tjmt_coleta')->nullable();
            $table->jsonb('certidao_estado')->nullable();

            $table->unique(['user_id', 'cliente_id', 'tribunal', 'grau'], 'vigilancia_cliente_unica');
            $table->unique(['user_id', 'participante_id', 'tribunal', 'grau'], 'vigilancia_participante_unica');
            $table->index(['status', 'proxima_varredura_em']);
        });

        Schema::create('oabs_monitoradas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')
                ->constrained('users', indexName: 'oabs_monitoradas_user_id_fkey')->cascadeOnDelete();
            $table->string('numero', 10);
            $table->string('uf', 2);
            $table->string('titular_nome')->nullable();
            $table->jsonb('estados')->nullable();
            $table->jsonb('estados_sugeridos')->nullable();
            $table->string('status', 20)->default('ativa');
            $table->timestamp('backfill_concluido_em')->nullable();
            $table->timestamp('ultima_varredura_em')->nullable();
            $table->timestamp('carteira_buscada_em')->nullable();
            $table->timestamps();
            $table->string('complemento', 1)->default('');
            $table->jsonb('carteira_tjgo')->nullable();
            $table->jsonb('carteira_tjmt')->nullable();

            $table->unique(['user_id', 'numero', 'uf', 'complemento'], 'oabs_monitoradas_inscricao_unique');
        });

        Schema::create('oab_processos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('oab_monitorada_id')
                ->constrained('oabs_monitoradas', indexName: 'oab_processos_oab_monitorada_id_fkey')
                ->cascadeOnDelete();
            $table->foreignId('processo_id')
                ->constrained('processos', indexName: 'oab_processos_processo_id_fkey')->cascadeOnDelete();
            $table->string('origem', 10);
            $table->timestamp('primeira_vez_em')->nullable();
            $table->timestamps();

            $table->unique(['oab_monitorada_id', 'processo_id']);
        });

        Schema::create('djen_comunicacoes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('oab_monitorada_id')
                ->constrained('oabs_monitoradas', indexName: 'djen_comunicacoes_oab_monitorada_id_fkey')
                ->cascadeOnDelete();
            $table->foreignId('processo_id')->nullable()
                ->constrained('processos', indexName: 'djen_comunicacoes_processo_id_fkey')->nullOnDelete();
            $table->bigInteger('djen_id');
            $table->date('data_disponibilizacao');
            $table->string('sigla_tribunal', 20)->nullable();
            $table->string('tipo', 60)->nullable();
            $table->string('orgao')->nullable();
            $table->text('texto')->nullable();
            $table->string('link', 1000)->nullable();
            $table->string('status', 2)->default('P');
            $table->timestamp('cancelada_em')->nullable();
            $table->string('motivo_cancelamento', 500)->nullable();
            $table->timestamps();

            $table->unique(['oab_monitorada_id', 'djen_id']);
            $table->index(['oab_monitorada_id', 'data_disponibilizacao']);
        });

        // Distribuição e radares.
        Schema::create('eproc_distribuicoes', function (Blueprint $table) {
            $table->id();
            $table->string('tribunal', 5);
            $table->smallInteger('grau');
            $table->string('numero_cnj', 20);
            $table->string('classe')->nullable();
            $table->string('assunto')->nullable();
            $table->string('localidade')->nullable();
            $table->string('orgao')->nullable();
            $table->timestamp('distribuido_em')->nullable();
            $table->date('dia_lista');
            $table->timestamps();
            $table->string('base', 4)->default('');

            $table->unique(['tribunal', 'grau', 'numero_cnj']);
            $table->index(['tribunal', 'dia_lista']);
        });

        Schema::create('eproc_distribuicao_partes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('eproc_distribuicao_id')->constrained('eproc_distribuicoes')->cascadeOnDelete();
            $table->string('polo', 10);
            $table->string('papel', 80)->nullable();
            $table->string('nome');
            $table->string('nome_normalizado');

            $table->index('eproc_distribuicao_id');
            $table->index('nome_normalizado');
        });

        Schema::create('radares_distribuicao', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('nome', 120);
            $table->string('tribunal', 5)->default('8.26');
            $table->jsonb('classes');
            $table->jsonb('assuntos')->nullable();
            $table->jsonb('localidades')->nullable();
            $table->string('orgao_contem', 120)->nullable();
            $table->jsonb('graus');
            $table->boolean('ativo')->default(true);
            $table->timestamp('desde');
            $table->timestamp('ultima_varredura_em')->nullable();
            $table->timestamps();

            $table->index(['ativo', 'tribunal']);
            $table->index('user_id');
        });

        Schema::create('radar_distribuicao_achados', function (Blueprint $table) {
            $table->id();
            $table->foreignId('radar_id')->constrained('radares_distribuicao')->cascadeOnDelete();
            $table->foreignId('eproc_distribuicao_id')->constrained('eproc_distribuicoes')->cascadeOnDelete();
            $table->timestamp('achado_em');
            $table->timestamp('notificado_em')->nullable();

            $table->unique(
                ['radar_id', 'eproc_distribuicao_id'],
                'radar_distribuicao_achados_radar_id_eproc_distribuicao_id_uniqu',
            );
        });

        // Avisos por canal.
        $this->prepararAvisosPersonalizados();

        // Atualização monetária e custos.
        Schema::create('indices_economicos_cache', function (Blueprint $table) {
            $table->id();
            $table->string('indice');
            $table->date('mes_referencia');
            $table->decimal('valor', 30, 6);
            $table->timestamp('coletado_em')->nullable();
            $table->timestamps();

            $table->unique(['indice', 'mes_referencia']);
        });

        // As sequências e chaves primárias destes cálculos têm nomes próprios no PostgreSQL.
        DB::unprepared(<<<'SQL'
            CREATE SEQUENCE calculos_honorario_id_seq;
            CREATE TABLE calculos_atualizacao (
                id bigint DEFAULT nextval('calculos_honorario_id_seq') CONSTRAINT calculos_honorario_pkey PRIMARY KEY,
                user_id bigint NOT NULL,
                cliente_id bigint,
                titulo varchar(255) NOT NULL,
                numero_processo varchar(255),
                descricao_causa text,
                parte_autora varchar(255),
                parte_re varchar(255),
                observacoes text,
                valor_causa_base_cents bigint NOT NULL DEFAULT '0'::bigint,
                data_base date,
                regime varchar(255),
                indice_correcao varchar(255),
                data_correcao date,
                juros_taxa_mensal numeric(5,2),
                juros_composto boolean NOT NULL DEFAULT false,
                fases jsonb,
                multa_pct numeric(5,2),
                multa_sobre_juros boolean NOT NULL DEFAULT true,
                honorarios_sobre_multa boolean NOT NULL DEFAULT false,
                tipo_sucumbenciais varchar(255) NOT NULL DEFAULT 'percentual',
                pct_sucumbenciais numeric(5,2),
                sucumbenciais_fixo_cents bigint,
                tipo_contratados varchar(255) NOT NULL DEFAULT 'percentual',
                pct_contratados numeric(5,2),
                contratados_fixo_cents bigint,
                created_at timestamp(0),
                updated_at timestamp(0),
                pct_cumprimento numeric(5,2),
                respostas_assistente jsonb,
                rascunho jsonb,
                chave_rascunho uuid,
                revisao integer NOT NULL DEFAULT 0,
                CONSTRAINT calculos_honorario_cliente_id_foreign
                    FOREIGN KEY (cliente_id) REFERENCES clientes(id) ON DELETE SET NULL,
                CONSTRAINT calculos_honorario_user_id_foreign
                    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
            );
            ALTER SEQUENCE calculos_honorario_id_seq OWNED BY calculos_atualizacao.id;
            CREATE UNIQUE INDEX calculos_atualizacao_rascunho_unique ON calculos_atualizacao (user_id, chave_rascunho);
            CREATE INDEX calculos_honorario_user_id_cliente_id_index ON calculos_atualizacao (user_id, cliente_id);
            CREATE INDEX calculos_honorario_user_id_updated_at_index ON calculos_atualizacao (user_id, updated_at);
            SQL);

        DB::unprepared(<<<'SQL'
            CREATE SEQUENCE lancamentos_causa_id_seq;
            CREATE TABLE lancamentos_atualizacao (
                id bigint DEFAULT nextval('lancamentos_causa_id_seq') CONSTRAINT lancamentos_causa_pkey PRIMARY KEY,
                user_id bigint NOT NULL,
                calculo_atualizacao_id bigint NOT NULL,
                tipo varchar(255) NOT NULL,
                descricao varchar(255),
                valor_cents bigint NOT NULL DEFAULT '0'::bigint,
                data date,
                data_inicio_juros date,
                ordem integer NOT NULL DEFAULT 0,
                created_at timestamp(0),
                updated_at timestamp(0),
                CONSTRAINT lancamentos_causa_calculo_honorario_id_foreign
                    FOREIGN KEY (calculo_atualizacao_id) REFERENCES calculos_atualizacao(id) ON DELETE CASCADE,
                CONSTRAINT lancamentos_causa_user_id_foreign
                    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
            );
            ALTER SEQUENCE lancamentos_causa_id_seq OWNED BY lancamentos_atualizacao.id;
            CREATE INDEX lancamentos_causa_calculo_honorario_id_ordem_index
                ON lancamentos_atualizacao (calculo_atualizacao_id, ordem);
            SQL);

        Schema::create('calculos_custo_processo', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('cliente_id')->nullable()->constrained('clientes')->nullOnDelete();
            $table->string('titulo');
            $table->string('numero_processo')->nullable();
            $table->text('descricao')->nullable();
            $table->text('observacoes')->nullable();
            $table->integer('duracao_meses')->default(12);
            $table->smallInteger('dias_uteis_mes')->default(21);
            $table->decimal('semanas_mes', 5, 2)->default(DB::raw('4.33'));
            $table->bigInteger('total_cents')->default(0);
            $table->bigInteger('total_reembolsavel_cents')->default(0);
            $table->timestamps();
            $table->jsonb('rascunho')->nullable();
            $table->uuid('chave_rascunho')->nullable();
            $table->integer('revisao')->default(0);

            $table->index(['user_id', 'cliente_id']);
            $table->index(['user_id', 'updated_at']);
        });
        DB::unprepared(<<<'SQL'
            CREATE UNIQUE INDEX calculos_custo_processo_rascunho_unique
                ON calculos_custo_processo (user_id, chave_rascunho);
            SQL);

        Schema::create('itens_custo_processo', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('calculo_custo_processo_id')
                ->constrained('calculos_custo_processo')->cascadeOnDelete();
            $table->string('categoria');
            $table->string('descricao');
            $table->string('tipo');
            $table->decimal('quantidade', 10, 2)->default(1);
            $table->decimal('horas', 10, 2)->default(0);
            $table->string('frequencia')->nullable();
            $table->bigInteger('valor_unit_cents')->default(0);
            $table->integer('mes_inicio')->default(1);
            $table->integer('meses')->nullable();
            $table->decimal('alocacao_pct', 5, 2)->default(100);
            $table->boolean('reembolsavel')->default(false);
            $table->integer('ordem')->default(0);
            $table->timestamps();

            $table->index(['calculo_custo_processo_id', 'ordem']);
        });
    }

    public function prepararEstudioProcessos(): void
    {
        if (! Schema::hasTable('processo_estudio_marcas')) {
            Schema::create('processo_estudio_marcas', function (Blueprint $table) {
                $table->foreignId('processo_id')->constrained('processos')->cascadeOnDelete();
                // "processo", "m:<movimentação>" ou "d:<id nacional da publicação>".
                $table->string('alvo', 40);
                $table->boolean('lido')->nullable();
                $table->boolean('favorito')->default(false);
                $table->foreignId('responsavel_id')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
                $table->primary(['processo_id', 'alvo']);
            });
        }

        if (! Schema::hasTable('processo_estudio_anotacoes')) {
            Schema::create('processo_estudio_anotacoes', function (Blueprint $table) {
                $table->id();
                $table->foreignId('processo_id')->constrained('processos')->cascadeOnDelete();
                $table->string('ato', 40)->nullable();
                $table->text('texto');
                $table->boolean('fixada')->default(false);
                $table->timestamps();
                $table->index(['processo_id', 'ato']);
            });
        }

        if (! Schema::hasTable('processo_estudio_compromissos')) {
            Schema::create('processo_estudio_compromissos', function (Blueprint $table) {
                $table->id();
                $table->foreignId('processo_id')->constrained('processos')->cascadeOnDelete();
                $table->string('ato', 40)->nullable();
                $table->foreignId('responsavel_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('titulo', 110);
                $table->string('tipo', 16);
                $table->date('data');
                $table->time('hora');
                $table->text('observacoes')->nullable();
                $table->boolean('concluido')->default(false);
                $table->timestamps();
                $table->index(['processo_id', 'data']);
            });
        }
    }

    public function prepararAvisosPersonalizados(): void
    {
        if (! Schema::hasTable('processo_aviso_preferencias')) {
            Schema::create('processo_aviso_preferencias', function (Blueprint $table) {
                $table->foreignId('user_id')->primary()->constrained('users')->cascadeOnDelete();
                $table->boolean('ativo')->default(false);
                $table->boolean('whatsapp_optin')->default(false);
                $table->string('diario_hora', 5)->default('18:00');
                $table->string('silencio_inicio', 5)->nullable();
                $table->string('silencio_fim', 5)->nullable();
                $table->timestamps();
            });
        }
        if (! Schema::hasTable('processo_aviso_regras')) {
            Schema::create('processo_aviso_regras', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->string('escopo', 12); // padrao | processo | cliente | pasta
                $table->unsignedBigInteger('escopo_id')->default(0); // 0 apenas no padrão
                $table->string('categoria', 32);
                $table->string('canal', 12);
                $table->string('frequencia', 12); // imediato | diario | semanal | desligado
                $table->timestamps();
                $table->unique(['user_id', 'escopo', 'escopo_id', 'categoria', 'canal'], 'proc_aviso_regra_unica');
            });
        }
        if (! Schema::hasTable('processo_aviso_eventos')) {
            Schema::create('processo_aviso_eventos', function (Blueprint $table) {
                $table->id();
                $table->foreignId('processo_id')->constrained('processos')->cascadeOnDelete();
                $table->string('origem_tipo', 16); // movimentacao | alteracao
                $table->unsignedBigInteger('origem_id');
                $table->foreignId('alerta_id')->nullable()->constrained('alertas')->nullOnDelete();
                $table->string('categoria', 32);
                $table->string('tier', 12);
                $table->timestamp('detectado_em');
                $table->timestamps();
                $table->unique(['processo_id', 'origem_tipo', 'origem_id'], 'proc_aviso_evento_unico');
            });
        }
        if (! Schema::hasTable('processo_aviso_entregas')) {
            Schema::create('processo_aviso_entregas', function (Blueprint $table) {
                $table->id();
                $table->foreignId('evento_id')->constrained('processo_aviso_eventos')->cascadeOnDelete();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->string('canal', 12);
                $table->string('frequencia', 12);
                $table->string('estado', 20); // pendente | enfileirado | aceito | falhou | indisponivel | suprimido
                $table->timestamp('disponivel_em')->nullable();
                $table->timestamp('enfileirado_em')->nullable();
                $table->timestamp('aceito_em')->nullable();
                $table->unsignedSmallInteger('tentativas')->default(0);
                $table->string('erro', 160)->nullable();
                $table->string('grupo_chave', 64)->nullable();
                $table->jsonb('regra_aplicada')->nullable();
                $table->timestamps();
                $table->unique(['evento_id', 'user_id', 'canal'], 'proc_aviso_entrega_unica');
                $table->index(['estado', 'disponivel_em']);
                $table->index(['user_id', 'canal', 'created_at']);
                $table->index(['grupo_chave', 'estado']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('itens_custo_processo');
        Schema::dropIfExists('calculos_custo_processo');
        Schema::dropIfExists('lancamentos_atualizacao');
        Schema::dropIfExists('calculos_atualizacao');
        Schema::dropIfExists('indices_economicos_cache');
        Schema::dropIfExists('processo_aviso_entregas');
        Schema::dropIfExists('processo_aviso_eventos');
        Schema::dropIfExists('processo_aviso_regras');
        Schema::dropIfExists('processo_aviso_preferencias');
        Schema::dropIfExists('radar_distribuicao_achados');
        Schema::dropIfExists('radares_distribuicao');
        Schema::dropIfExists('eproc_distribuicao_partes');
        Schema::dropIfExists('eproc_distribuicoes');
        Schema::dropIfExists('djen_comunicacoes');
        Schema::dropIfExists('oab_processos');
        Schema::dropIfExists('oabs_monitoradas');
        Schema::dropIfExists('vigilancias_parte');
        Schema::dropIfExists('processo_estudio_compromissos');
        Schema::dropIfExists('processo_estudio_anotacoes');
        Schema::dropIfExists('processo_estudio_marcas');
        Schema::dropIfExists('processo_colagens');
        Schema::dropIfExists('processo_pasta_itens');
        Schema::dropIfExists('processo_pastas');
        Schema::dropIfExists('movimentacao_rotulos');
        Schema::dropIfExists('processo_alteracoes');
        Schema::dropIfExists('processo_movimentacoes');
        Schema::dropIfExists('processo_vinculos');
        Schema::dropIfExists('processos');
    }
};
