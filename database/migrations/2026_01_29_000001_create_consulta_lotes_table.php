<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('consulta_lotes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            $table->foreignId('cliente_id')->nullable()->constrained()->onDelete('set null');
            $table->foreignId('plano_id')->nullable()->constrained('monitoramento_planos')->onDelete('restrict');
            $table->string('status', 20)->default('pendente'); // pendente, processando, concluido, erro
            $table->integer('total_participantes');
            $table->decimal('creditos_cobrados', 12, 2)->default(0);
            $table->string('tab_id', 36)->nullable();
            // QUEM criou o lote: `api` (integração externa) ou NULL/`tela`. Até 2026-08-31 o `modo`
            // do `ExecutarLoteAvulsoService` só ia para o log, e sem esta coluna não havia como o
            // fechamento saber se deve chamar o webhook do cliente — a alternativa era inferir pela
            // fonte, que dispararia webhook por consulta feita na TELA, com a mesma fonte.
            $table->string('origem', 20)->nullable()->index();
            $table->jsonb('resultado_resumo')->nullable();
            // Lote avulso por fontes (vertical advocacia): chaves selecionadas à la carte.
            // NULL = lote de plano (plano_id set) ou de clearance (plano_id null + fontes null).
            $table->jsonb('fontes_selecionadas')->nullable();
            // Safeguard LGPD (dado sensível art. 11): declaração feita ao consultar fonte sensível
            // (antecedentes/mandado). Trilha de auditoria — quem consultou declarou finalidade+base.
            $table->text('sensivel_finalidade')->nullable();
            $table->string('sensivel_base_legal', 255)->nullable();
            $table->timestamp('sensivel_declarado_em')->nullable();
            $table->string('error_code', 50)->nullable();
            $table->text('error_message')->nullable();
            $table->timestamp('processado_em')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'status']);
            $table->index('tab_id');
        });

        Schema::create('consulta_lote_participantes', function (Blueprint $table) {
            $table->foreignId('consulta_lote_id')->constrained('consulta_lotes')->onDelete('cascade');
            $table->foreignId('participante_id')->constrained('participantes')->onDelete('cascade');
            $table->timestamp('created_at')->useCurrent();

            $table->primary(['consulta_lote_id', 'participante_id']);
        });

        // Kits da consulta avulsa por fontes (vertical advocacia, fase 3): preset NOMEADO de
        // seleção com desconto — dado editável no admin, NÃO é plano/entidade de billing. O
        // desconto só se aplica quando a seleção do usuário bate exatamente com as fontes do kit.
        Schema::create('consulta_kits', function (Blueprint $table) {
            $table->id();
            // NULL = kit GLOBAL (preset do admin, pode ter desconto). Preenchido = preset PESSOAL
            // do usuário (combinação salva na tela de consulta; sem desconto, preço = soma).
            $table->foreignId('user_id')->nullable()->constrained()->onDelete('cascade');
            $table->string('nome', 120);
            $table->string('slug', 60)->unique();
            $table->string('descricao', 255)->nullable();
            $table->jsonb('fontes'); // chaves de fonte (mesmo vocabulário do FonteRegistry)
            $table->decimal('desconto_percentual', 5, 2)->default(0);
            // Preço FIXO em R$ do kit inteiro (override). NULL = precifica pela soma das fontes com
            // desconto_percentual. Preenchido = venc; rateado por fonte proporcional ao unitário no
            // precificar (estorno de falha continua devolvendo o preço efetivo por fonte).
            $table->decimal('preco_fixo', 8, 2)->nullable();
            // Kit DO SISTEMA (planos oficiais recriados da escada: Gratuito/Validação/Licitação/
            // Compliance). Hoje serve só como proteção de exclusão no CRUD — NÃO gate mais a vitrine
            // (quem decide visibilidade é `ativo` + `publico`). Preset pessoal (user_id) nunca é sistema.
            $table->boolean('sistema')->default(false);
            // Alcance da vitrine (só p/ kit global): 'todos' = todo usuário vê e é cobrado pelo kit;
            // 'selecionados' = só os usuários em consulta_kit_usuarios veem e levam o preço.
            $table->string('publico', 20)->default('todos');
            $table->boolean('ativo')->default(true);
            $table->integer('ordem')->default(0);
            // Kit que nasceu de uma pauta: `fontes` é SNAPSHOT congelado em `fontes_em` (preço fechado,
            // nunca absorve fonte nova sozinho). `pauta:drift` só avisa. NULL = kit à mão.
            // Sem FK: consulta_pautas é criada mais abaixo nesta migration.
            $table->unsignedBigInteger('pauta_id')->nullable()->index();
            $table->timestamp('fontes_em')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'ativo']);
        });

        // Segmentação de kit global por usuário (publico='selecionados'): kit só aparece e cobra
        // pros usuários listados aqui. Vazio + publico='selecionados' = kit não aparece pra ninguém.
        Schema::create('consulta_kit_usuarios', function (Blueprint $table) {
            $table->id();
            $table->foreignId('kit_id')->constrained('consulta_kits')->onDelete('cascade');
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            $table->timestamps();

            $table->unique(['kit_id', 'user_id']);
        });

        // Perguntas de negócio e pautas por intenção (catálogo por pergunta, fase 2, 2026-11-10).
        // Pergunta = o que o cliente quer saber; aponta para fontes. Pauta = intenção → perguntas.
        // Spec: docs/plataforma/camada-consultas/perguntas-fase-2-curadoria.md.
        Schema::create('consulta_perguntas', function (Blueprint $table) {
            $table->id();
            $table->string('chave', 80)->unique();
            $table->string('rotulo', 120);
            $table->string('texto', 255);
            $table->string('eixo', 40);
            $table->string('tipo_pessoa', 2)->nullable(); // null | PF | PJ
            $table->string('uf', 2)->nullable(); // null = nacional
            $table->jsonb('fontes')->default('[]'); // todas as fontes que respondem
            $table->jsonb('padrao')->default('[]'); // subconjunto marcado por padrão (exclui o caro)
            $table->string('cobertura', 20); // nacional | por_uf | sem_entrega | fora_do_catalogo
            $table->text('resposta')->nullable(); // o que dizer quando não entregamos
            $table->unsignedInteger('ordem')->default(0);
            $table->boolean('ativo')->default(true);
            $table->timestamps();
        });

        Schema::create('consulta_pautas', function (Blueprint $table) {
            $table->id();
            $table->string('chave', 60)->unique();
            $table->string('rotulo', 120);
            $table->string('texto', 255)->nullable();
            $table->string('tipo_pessoa', 2)->nullable();
            $table->unsignedInteger('ordem')->default(0);
            $table->boolean('ativo')->default(true);
            $table->timestamps();
        });

        // pergunta_chave é string livre: aceita o token {uf} e as perguntas de tribunal derivadas,
        // que não têm linha em consulta_perguntas.
        Schema::create('consulta_pauta_perguntas', function (Blueprint $table) {
            $table->foreignId('pauta_id')->constrained('consulta_pautas')->onDelete('cascade');
            $table->string('pergunta_chave', 80);
            $table->unsignedInteger('ordem')->default(0);
            $table->index(['pauta_id', 'ordem']);
        });

        // Preço de venda por FONTE (R$), editável no admin (/app/admin/fontes). Vazia = cai no
        // fallback config (advocacia.precos.* → preco_fonte_default). CatalogoFontesAvulsas::precoDe
        // resolve DB override → config → default. `ativo=false` esconde a fonte da tela de seleção.
        Schema::create('fonte_precos', function (Blueprint $table) {
            $table->id();
            $table->string('chave', 40)->unique(); // chave da fonte (FonteRegistry)
            $table->decimal('preco', 8, 2);
            $table->boolean('ativo')->default(true);
            $table->timestamps();
        });

        // R1 — relatório de pessoa ou empresa (docs/produtos/relatorios/r1-pessoa-empresa.md).
        // O PEDIDO pago uma vez; os lotes que ele abre nascem a R$ 0 (`consulta_lotes.origem =
        // 'relatorio'`) e ficam listados em `lotes`, por etapa. A linha guarda também o RESULTADO
        // (semáforo, achados, arquivo, hash) para a tela reoferecer o download sem regerar.
        Schema::create('relatorio_pedidos', function (Blueprint $table) {
            $table->id();
            // Dono da conta (quem paga), como em `consulta_lotes.user_id`.
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('account_id')->nullable()->constrained('accounts')->nullOnDelete();
            // Quem clicou — membro da equipe ou o próprio dono.
            $table->foreignId('ator_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('tipo', 20)->default('essencial');
            $table->string('documento', 14);
            $table->string('tipo_pessoa', 2);
            $table->string('nome_informado', 200)->nullable();
            $table->jsonb('ufs')->default('[]');
            $table->text('finalidade');
            // Alvo dos lotes (Cliente ou Participante da conta).
            $table->string('alvo_tipo', 20)->nullable();
            $table->unsignedBigInteger('alvo_id')->nullable();
            // fila · processando · aguardando_dados · pronto · falhou
            $table->string('status', 20)->default('fila');
            // identificacao · principal · processos · montagem
            $table->string('etapa', 20)->default('identificacao');
            $table->timestamp('etapa_iniciada_em')->nullable();
            $table->jsonb('dados_identificacao')->nullable();
            $table->jsonb('lotes')->default('{}');
            $table->jsonb('composicao')->nullable();
            $table->string('semaforo', 10)->nullable();
            $table->jsonb('achados')->nullable();
            $table->text('leitura_ia')->nullable();
            $table->decimal('preco_cobrado', 10, 2)->default(0);
            $table->unsignedBigInteger('saldo_transacao_id')->nullable();
            $table->timestamp('estornado_em')->nullable();
            $table->string('arquivo_path')->nullable();
            $table->string('hash_doc', 32)->nullable();
            $table->unsignedInteger('paginas')->nullable();
            $table->text('erro')->nullable();
            $table->timestamp('concluido_em')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'created_at']);
            $table->index(['status', 'etapa']);
        });

        // Compra avulsa da Ficha do Imóvel (docs/produtos/ficha-do-imovel.md). O dinheiro é o depósito
        // Asaas de sempre (`mercado_pago_payments`); esta linha liga o Pix ao relatório e é o que o
        // comprador, que não tem login, acompanha pelo token.
        Schema::create('ficha_pedidos', function (Blueprint $table) {
            $table->id();
            $table->string('token', 40)->unique();
            $table->string('produto', 40);
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            // Quem pediu (dono, colega da equipe ou comprador avulso); `user_id` é a conta que paga.
            $table->foreignId('autor_user_id')->nullable()->constrained('users')->nullOnDelete();
            // aguardando_pagamento · em_producao · pronto · atencao · expirado (Pix não pago em 24 h)
            $table->string('status', 24)->default('aguardando_pagamento');
            $table->jsonb('dados');
            $table->decimal('valor', 10, 2);
            $table->decimal('emolumento', 10, 2)->default(0);
            $table->unsignedBigInteger('pagamento_id')->nullable()->unique();
            $table->foreignId('relatorio_pedido_id')->nullable()->constrained('relatorio_pedidos')->nullOnDelete();
            // Papel ficha (banco próprio): o relatório mora na OficialData e aqui fica o protocolo da API,
            // a cópia do PDF e quanto já voltou ao saldo do cliente.
            $table->unsignedBigInteger('protocolo_oficialdata')->nullable();
            $table->string('arquivo_path')->nullable();
            $table->timestamp('pdf_expira_em')->nullable();
            $table->decimal('devolvido', 10, 2)->default(0);
            $table->text('motivo_atencao')->nullable();
            $table->timestamp('pago_em')->nullable();
            $table->timestamp('avisado_pronto_em')->nullable();
            // Aviso único ao admin de pedido parado sem mudar o que o comprador vê.
            $table->timestamp('alertado_em')->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at']);
        });

        // Página Pessoas da Ficha (15/12/2026): todo CPF/CNPJ que entra num pedido da conta, uma linha por conta e
        // documento. Nunca entre contas. `guardar_ate` nulo = plano vigente (fica); vencida, a pessoa é apagada.
        Schema::create('ficha_pessoas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('documento', 14);
            $table->string('tipo', 2);
            $table->string('nome')->nullable();
            $table->date('nascimento')->nullable();
            $table->timestamp('guardar_ate')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'documento']);
        });

        // Cada vez que a pessoa apareceu num pedido, com o papel e o que foi consultado naquela vez (`consultas`:
        // fontes, processos e protestos da API; nulo enquanto o pedido não ficou pronto ou quando não consultou).
        Schema::create('ficha_pessoa_pedidos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ficha_pessoa_id')->constrained('ficha_pessoas')->cascadeOnDelete();
            $table->foreignId('ficha_pedido_id')->constrained('ficha_pedidos')->cascadeOnDelete();
            $table->string('papel', 20);
            $table->string('origem', 12)->default('informado');
            $table->string('vinculo')->nullable();
            $table->jsonb('consultas')->nullable();
            $table->timestamps();

            $table->unique(['ficha_pessoa_id', 'ficha_pedido_id', 'papel']);
            $table->index('ficha_pedido_id');
        });

        // Leitura da matrícula por IA (docs/produtos/leitura-matricula.md). Uma linha por documento
        // lido na conta: `UNIQUE (account_id, arquivo_sha256)` é a trava de "a mesma matrícula
        // nunca é lida nem cobrada duas vezes na mesma conta". Entre contas não se reusa.
        Schema::create('matricula_leituras', function (Blueprint $table) {
            $table->id();
            $table->foreignId('account_id')->constrained('accounts')->cascadeOnDelete();
            // Quem clicou (membro ou dono). O dinheiro sai do dono da conta.
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            // Sem FK: `consulta_resultados` nasce numa migration posterior a esta.
            $table->unsignedBigInteger('consulta_resultado_id')->nullable();
            $table->string('arquivo_path');
            $table->char('arquivo_sha256', 64);
            // pendente · processando · concluida · ilegivel · falhou
            $table->string('status', 20)->default('pendente');
            $table->jsonb('leitura')->nullable();
            $table->jsonb('alertas')->nullable();
            $table->unsignedInteger('recusados')->default(0);
            $table->text('motivo')->nullable();
            $table->string('modelo', 60)->nullable();
            $table->unsignedInteger('tokens_entrada')->nullable();
            $table->unsignedInteger('tokens_saida')->nullable();
            $table->decimal('custo_reais', 10, 4)->nullable();
            $table->decimal('segundos', 8, 1)->nullable();
            $table->decimal('valor_cobrado', 10, 2)->default(0);
            $table->unsignedBigInteger('saldo_transacao_id')->nullable();
            $table->timestamp('estornado_em')->nullable();
            // resultado · pedido · bens · relatorio · api
            $table->string('origem', 20)->default('resultado');
            $table->timestamps();

            $table->unique(['account_id', 'arquivo_sha256']);
            $table->index(['consulta_resultado_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('matricula_leituras');
        Schema::dropIfExists('ficha_pessoa_pedidos');
        Schema::dropIfExists('ficha_pessoas');
        Schema::dropIfExists('ficha_pedidos');
        Schema::dropIfExists('relatorio_pedidos');
        Schema::dropIfExists('consulta_pauta_perguntas');
        Schema::dropIfExists('consulta_pautas');
        Schema::dropIfExists('consulta_perguntas');
        Schema::dropIfExists('fonte_precos');
        Schema::dropIfExists('consulta_kit_usuarios');
        Schema::dropIfExists('consulta_kits');
        Schema::dropIfExists('consulta_lote_participantes');
        Schema::dropIfExists('consulta_lotes');
    }
};
