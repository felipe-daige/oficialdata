<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Creates the consulta_resultados table to store individual consultation
     * results per participante. This enables on-demand report generation
     * (CSV/PDF) in Laravel instead of receiving pre-generated CSV from n8n.
     */
    public function up(): void
    {
        Schema::create('consulta_resultados', function (Blueprint $table) {
            $table->id();
            $table->foreignId('consulta_lote_id')->constrained('consulta_lotes')->cascadeOnDelete();
            // Consulta serve DOIS escopos: participante (contraparte) OU cliente (empresa
            // gerida, incl. empresa própria). Exatamente um dos dois é preenchido.
            //
            // 🔴 `nullOnDelete`, não `cascadeOnDelete` (2026-09-07). Estas linhas são a ENTREGA de
            // uma consulta PAGA: apagá-las junto com o cadastro destruía a contrapartida de uma
            // cobrança que continua no ledger (`saldo_transacoes`/`provedor_custos`). Era também o
            // único artefato pago que morria — `certidoes`, `certidao_pedidos` e `bens_encontrados`,
            // nascidos do MESMO lote, já eram `nullOnDelete`.
            $table->foreignId('participante_id')->nullable()->constrained('participantes')->nullOnDelete();
            $table->foreignId('cliente_id')->nullable()->constrained('clientes')->nullOnDelete();
            // Identidade do alvo POR VALOR, como nas três tabelas irmãs. Sem ela, sobreviver à
            // exclusão do cadastro seria sobreviver ILEGÍVEL: a FK vira NULL e não restaria nada
            // dizendo de quem era o resultado. Nullable (e não NOT NULL como nas irmãs) porque a
            // tabela é de 2026-01 e tem linhas anteriores a esta coluna.
            $table->string('alvo_tipo', 20)->nullable();      // participante | cliente
            $table->string('alvo_documento', 14)->nullable(); // CPF ou CNPJ, só dígitos
            $table->jsonb('resultado_dados')->nullable(); // All consultation data unified
            $table->string('status', 20)->default('pendente'); // pendente, sucesso, erro, timeout
            $table->text('error_message')->nullable();
            $table->timestamp('consultado_em')->nullable();
            $table->timestamps();

            // Index for filtering by status within a lote
            $table->index(['consulta_lote_id', 'status']);
            // Resultado órfão (cadastro excluído) só é alcançável por aqui.
            $table->index(['alvo_documento']);
        });

        // Unicidade por escopo (parcial): cada participante/cliente uma vez por lote.
        \Illuminate\Support\Facades\DB::statement('CREATE UNIQUE INDEX consulta_resultados_lote_participante_uq ON consulta_resultados (consulta_lote_id, participante_id) WHERE participante_id IS NOT NULL');
        \Illuminate\Support\Facades\DB::statement('CREATE UNIQUE INDEX consulta_resultados_lote_cliente_uq ON consulta_resultados (consulta_lote_id, cliente_id) WHERE cliente_id IS NOT NULL');

        // Registro canônico de certidões EMITIDAS (fiscal + judicial — vertical advocacia,
        // docs/verticais/advocacia/certidoes.md fase 2). 1 linha por (user, documento, fonte):
        // upsert da emissão mais recente; histórico completo permanece em consulta_resultados.
        // `valida_ate` alimenta os alertas de vencimento (15/7/1 dias); `arquivo_path` aponta o
        // PDF já arquivado em Meus Arquivos pelo ComprovanteArquivador (site_receipt expira em 7d).
        Schema::create('certidoes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('cliente_id')->nullable()->constrained('clientes')->nullOnDelete();
            $table->foreignId('participante_id')->nullable()->constrained('participantes')->nullOnDelete();
            $table->string('alvo_tipo', 20);        // participante | cliente
            $table->index('alvo_documento', 'bens_encontrados_documento_idx');
            $table->string('alvo_documento', 14);   // CPF ou CNPJ, só dígitos
            $table->string('tipo', 40);             // chave da fonte (certidao_stj, cnd_federal, ...)
            $table->string('orgao', 160)->nullable();
            $table->string('status', 40);           // Negativa | Positiva | PEND (vocabulário das fontes)
            $table->string('certidao_codigo', 120)->nullable();
            $table->date('emitida_em')->nullable();
            $table->date('valida_ate')->nullable();
            $table->string('validade_origem', 20)->nullable(); // resposta | regra_orgao
            $table->string('arquivo_path', 255)->nullable();
            $table->foreignId('consulta_lote_id')->nullable()->constrained('consulta_lotes')->nullOnDelete();
            $table->timestamps();

            // alvo_tipo na chave: o mesmo CPF/CNPJ pode ser participante E cliente do usuário.
            $table->unique(['user_id', 'alvo_tipo', 'alvo_documento', 'tipo']);
            $table->index(['user_id', 'valida_ate']);
        });

        // Pedidos de certidão de 2 ETAPAS (docs/verticais/advocacia/certidoes.md fase 4). Ao
        // contrário das certidões single-call, os TJs cadastram o pedido (etapa 1) e só emitem o
        // PDF dias úteis depois (etapa 2 = conferência/obter). Máquina de estados + follow-up job
        // com backoff (VerificarCertidaoPedidoJob) pollam a etapa 2 até `disponivel`/`falhou`.
        // `correlacao` (jsonb) guarda as chaves que divergem por tribunal (TJMS numero_pedido+
        // data_pedido; TJRJ numero_requerimento; TRF3 numero_certidao) sem schema novo por tribunal.
        Schema::create('certidao_pedidos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('cliente_id')->nullable()->constrained('clientes')->nullOnDelete();
            $table->foreignId('participante_id')->nullable()->constrained('participantes')->nullOnDelete();
            $table->string('alvo_tipo', 20);        // participante | cliente
            $table->string('alvo_documento', 14);   // CNPJ só dígitos
            $table->string('tipo', 40);             // chave da fonte 2-etapas (ex.: certidao_tjms)
            // Modo de entrega da etapa 2: `protocolo` (re-consulta por nº — TJMS/TJRJ/TRF3) ou
            // `email` (tribunal manda o PDF na caixa de sistema — TRF unificada/CJF). Ver
            // docs/verticais/advocacia/certidoes.md.
            $table->string('entrega', 20)->default('protocolo');
            // slug da etapa 2 (obter). NULL quando `entrega=email` (não há endpoint pra pollar).
            $table->string('slug_obter', 80)->nullable();
            $table->string('estado', 20)->default('solicitada'); // solicitada|processando|disponivel|baixada|falhou
            $table->jsonb('correlacao')->nullable();  // chaves da etapa 1 p/ a etapa 2 (numero_pedido, data_pedido, ...)
            $table->unsignedSmallInteger('tentativas')->default(0);          // conferências AO TRIBUNAL
            $table->unsignedSmallInteger('tentativas_tecnicas')->default(0); // falhas transitórias (615/605)
            // Veredito+PDF capturados na etapa 2 (estado `disponivel`), guardados p/ concluir o
            // arquivamento/registro sem RE-CONSULTAR (re-chamar o obter-certidao é PAGO).
            $table->jsonb('resultado_bloco')->nullable();
            $table->timestamp('proxima_verificacao_em')->nullable();
            $table->string('status_certidao', 40)->nullable(); // Negativa|Positiva quando concluir
            $table->string('certidao_codigo', 120)->nullable();
            $table->string('arquivo_path', 255)->nullable();    // PDF arquivado ao obter
            $table->text('erro')->nullable();
            $table->foreignId('consulta_lote_id')->nullable()->constrained('consulta_lotes')->nullOnDelete();
            $table->timestamp('solicitado_em')->nullable();
            $table->timestamp('concluido_em')->nullable();
            $table->timestamps();

            // Sweep do scheduler: pega pendentes cuja verificação venceu.
            $table->index(['estado', 'proxima_verificacao_em']);
            $table->index(['user_id', 'alvo_documento', 'tipo']);
        });

        // Trilha e-mail (docs/verticais/advocacia/certidoes.md): e-mails que chegaram na caixa
        // de sistema mas NÃO casaram com um CertidaoPedido aberto (remetente fora da allowlist, ou
        // sem match). Ficam em quarentena p/ revisão manual — nunca se chuta um pedido.
        Schema::create('certidao_emails_quarentena', function (Blueprint $table) {
            $table->id();
            $table->string('message_id', 255)->nullable()->unique(); // idempotência da ingestão
            $table->string('remetente', 255)->nullable();
            $table->string('assunto', 500)->nullable();
            $table->text('resumo')->nullable();                      // trecho do corpo
            $table->string('anexo_path', 255)->nullable();           // PDF salvo p/ revisão
            $table->string('motivo', 60);                            // remetente_nao_permitido | sem_match | multiplos_matches
            $table->timestamp('recebido_em')->nullable();
            $table->timestamp('resolvido_em')->nullable();
            $table->foreignId('resolvido_pedido_id')->nullable()->constrained('certidao_pedidos')->nullOnDelete();
            $table->timestamps();

            $table->index(['motivo', 'resolvido_em']);
        });

        // Bens rastreados por CPF/CNPJ (produto "Busca de Bens" — docs/produtos/busca-de-bens/README.md).
        // `consulta_resultados` continua guardando o payload cru POR FONTE; esta tabela é a
        // projeção POR BEM, que é a unidade que o produto vende ("que bens deste documento
        // conseguimos rastrear"). Sem ela, responder "o que este CPF tem" exigiria varrer o jsonb
        // de todos os lotes do usuário a cada abertura de tela.
        //
        // 🔴 A linha NÃO afirma propriedade. `vinculo` e `confianca` (vocabulário em App\Support\Bem)
        // carregam o quanto a fonte realmente disse — cadastro nominal da SPU não é matrícula, e
        // ausência aqui é ausência NA BASE CONSULTADA, nunca "não tem bens".
        Schema::create('bens_encontrados', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('cliente_id')->nullable()->constrained('clientes')->nullOnDelete();
            $table->foreignId('participante_id')->nullable()->constrained('participantes')->nullOnDelete();
            $table->string('alvo_tipo', 20);        // participante | cliente
            $table->string('alvo_documento', 14);   // CPF ou CNPJ, só dígitos
            $table->string('tipo', 30);             // Bem::TIPOS
            // Identificador do bem NA CLASSE dele: RIP (SPU), código da parcela (SIGEF), número do
            // processo (INPI). NOT NULL com default '' de propósito — a unique abaixo precisa
            // funcionar para o bem sem identificador (BCB devolve só "possui valores"), e no
            // Postgres NULL nunca colide com NULL: nullable duplicaria a cada reconsulta.
            $table->string('identificador', 120)->default('');
            $table->string('vinculo', 24)->default('INDETERMINADO'); // Bem::VINCULOS
            $table->string('confianca', 20);                         // Bem::CONFIANCAS
            $table->string('descricao', 255)->nullable();
            $table->string('uf', 2)->nullable();
            $table->string('municipio', 120)->nullable();
            $table->string('medida_tipo', 20)->nullable();  // area_m2 | area_ha | valor_brl
            $table->decimal('medida_valor', 18, 4)->nullable();
            $table->string('fonte', 40);            // chave da fonte que revelou (última a ver)
            $table->foreignId('consulta_lote_id')->nullable()->constrained('consulta_lotes')->nullOnDelete();
            $table->timestamp('consultado_em')->nullable();
            $table->jsonb('detalhes')->nullable();  // campos pagos que não têm coluna própria
            $table->timestamps();

            // Um bem = uma linha. A chave NÃO inclui `fonte`: `spu_dados_imoveis` e
            // `spu_certidao_imoveis` devolvem o MESMO RIP, e duas linhas para o mesmo imóvel
            // inflariam o patrimônio do alvo — num produto de execução, isso é o defeito caro.
            // Reconsultar o mesmo alvo atualiza a linha; nunca duplica.
            $table->unique(
                ['user_id', 'alvo_tipo', 'alvo_documento', 'tipo', 'identificador'],
                'bens_encontrados_alvo_bem_uq',
            );
            $table->index(['user_id', 'tipo']);
            $table->index(['user_id', 'alvo_documento']);
        });

        // Canvas de investigação (docs/produtos/investigacao/README.md): a rede societária e
        // patrimonial de um CPF/CNPJ, desenhada como grafo navegável.
        //
        // 🔴 `grafo` guarda LAYOUT e ANOTAÇÃO — nunca FATO. Posição do nó, zoom, nó ocultado pelo
        // usuário, nota escrita à mão e nó manual (pessoa sem documento) moram aqui; razão social,
        // sócio, vínculo, imóvel e confiança são SEMPRE re-derivados de `bens_encontrados` +
        // `consulta_resultados` a cada abertura. Congelar fato no jsonb faria a tela afirmar
        // sociedade encerrada como vigente meses depois — a mesma classe de defeito do falso
        // "nada consta", só que sobre patrimônio.
        Schema::create('investigacoes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            // Cliente raiz escolhido pelo usuário ao guardar o alvo principal. O papel
            // "investigado" é contextual da investigação, não uma coluna global em `clientes`.
            // Relacionados salvos apontam para este cliente por `participantes.cliente_id`.
            $table->foreignId('alvo_cliente_id')->nullable()->constrained('clientes')->nullOnDelete();
            $table->string('nome', 120);
            // A raiz é um CPF/CNPJ inteiro, a máscara pública de um CPF, ou NENHUM documento —
            // quando a diligência começa só pelo nome/razão social, que é como o cliente chega
            // quando tem a intimação na mão e não o cadastro. Máscara e ausência só podem viver
            // aqui, como alvo provisório da investigação — nunca em `participantes.documento`.
            $table->string('alvo_tipo', 20)->default('documento');
            // 🔴 NULLABLE desde 2026-08-26 (`alvo_tipo = 'nome'`). Antes era NOT NULL e a coluna
            // era a própria identidade da linha: quem só tinha o nome não conseguia abrir quadro
            // nenhum, e a busca por nome parava no campo de entrada. O documento chega depois, no
            // passo que resolve a identidade — e é ELE que promove a investigação para `documento`.
            $table->string('alvo_documento', 14)->nullable();
            // Só no alvo `cpf_mascarado`: nome original para a tela e forma canônica para reabrir a
            // mesma investigação sem confundir duas pessoas que compartilham a máscara.
            $table->string('alvo_nome', 200)->nullable();
            $table->string('alvo_nome_canonico', 200)->nullable();
            // Confirma a HIPÓTESE de trabalho, não um CPF completo nem o vínculo oficial. Mesmo
            // confirmadas, todas as arestas do dump continuam com confiança `INDICIO`.
            $table->timestamp('alvo_confirmado_em')->nullable();
            // Finalidade LGPD da DILIGÊNCIA, declarada uma vez. Todo CPF salvo a partir do quadro
            // herda esta declaração em `participantes.origem_ref.lgpd` — a base legal existe por
            // investigação, não por documento, e pedir o mesmo texto em cada nó de uma rede grande
            // produz "investigação" digitado no automático, que não é declaração nenhuma.
            $table->text('finalidade_lgpd')->nullable();
            $table->jsonb('grafo')->nullable();
            $table->timestamps();

            // A lista abre pela investigação mexida por último — é a que o usuário está tocando.
            $table->index(['user_id', 'updated_at']);
        });

        \Illuminate\Support\Facades\DB::unprepared(file_get_contents(database_path('sql/pessoas_investigacao.sql')));

        // "Este sócio que a Receita publica mascarado é este CPF" — declaração DO USUÁRIO.
        //
        // 🔴 Mora fora de `investigacoes.grafo` de propósito: é conhecimento sobre uma pessoa, não
        // arranjo de um quadro. Guardado no jsonb, ele morria junto com a investigação — quem
        // excluía o quadro e reabria o mesmo documento tinha de identificar a mesma pessoa de novo,
        // e um segundo quadro (outra raiz, mesma sócia) nunca aproveitava a resposta.
        //
        // A chave é (máscara, nome canônico): é tudo o que a origem publica, e é a mesma chave que
        // o `GrafoService` usa para o id do nó mascarado. `documento` guarda o CPF declarado nas
        // linhas `confirmada` e o candidato descartado nas `recusada` — sem a recusa, a mesma
        // pergunta voltaria a cada abertura de cada quadro.
        Schema::create('identidades_declaradas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('mascara', 20);
            $table->string('nome_canonico', 200);
            $table->string('documento', 11);
            $table->string('decisao', 12)->default('confirmada');
            // Trilha de onde veio. `nullOnDelete` porque a declaração SOBREVIVE ao quadro: é o
            // motivo inteiro da tabela existir.
            $table->foreignId('investigacao_id')->nullable()->constrained('investigacoes')->nullOnDelete();
            $table->timestamps();

            $table->unique(['user_id', 'mascara', 'nome_canonico', 'documento']);
            $table->index(['user_id', 'mascara']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('identidades_declaradas');
        foreach (['investigacao_painel', 'investigacao_relacoes', 'pessoa_origens', 'investigacao_pessoa', 'pessoas'] as $tabela) {
            Schema::dropIfExists($tabela);
        }
        Schema::dropIfExists('investigacoes');
        Schema::dropIfExists('bens_encontrados');
        Schema::dropIfExists('certidao_emails_quarentena');
        Schema::dropIfExists('certidao_pedidos');
        Schema::dropIfExists('certidoes');
        Schema::dropIfExists('consulta_resultados');
    }
};
