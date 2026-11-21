<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * O registro de que alguém JÁ falou com este cliente novo.
 *
 * O painel de marketing não envia mensagem: o botão abre o WhatsApp (wa.me) ou o cliente de
 * e-mail da própria pessoa. O que o sistema guarda é o resultado dessa conversa — sem isso a
 * lista de "clientes novos" não tem como parar de oferecer quem já foi abordado ontem, e dois
 * cadastros por dia viram dois contatos duplicados por semana.
 *
 * 🔴 `anotacao` é texto de trabalho interno, não histórico do cliente: não aparece em lugar
 * nenhum fora do painel de marketing e do admin.
 *
 * `autor_id` é nullOnDelete de propósito — desligar quem fez o contato não pode apagar a memória
 * de que o contato aconteceu.
 *
 * Esta migration também é o host do domínio do analista de uso (docs/plataforma/analista-de-uso.md):
 * `eventos_uso`, `usuario_estados` e `pareceres_uso` nascem aqui, juntas, para não reabrir a
 * migration em três tarefas. Nasceram no mesmo arquivo porque o domínio é um só (quem usa, quem
 * sumiu, o que fazer), não por parentesco com marketing.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('contatos_marketing', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('autor_id')->nullable()->constrained('users')->nullOnDelete();
            // whatsapp | email | telefone | outro — canal por onde a conversa aconteceu.
            $table->string('canal', 20);
            // pendente | respondeu | sem_resposta | agendado | convertido | descartado
            $table->string('resultado', 20)->default('pendente');
            $table->text('anotacao')->nullable();
            $table->timestamp('contatado_em');
            $table->timestamps();

            // A consulta quente é "qual foi o último contato deste cliente".
            $table->index(['user_id', 'contatado_em']);
        });

        // O rastro. Append-only: nunca se atualiza uma linha, só se acrescenta. `user_id` é nulo
        // para a visita anterior ao cadastro (o `visitante_id` a liga à pessoa depois, no evento
        // `visitante_colado`). nullOnDelete: apagar a conta não pode apagar o que aprendemos do uso.
        // 🔴 `contexto` nunca recebe documento (CPF/CNPJ) de ninguém — só chaves de fonte,
        // contagens e valores.
        Schema::create('eventos_uso', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('visitante_id', 36)->nullable();
            $table->string('sessao_id', 64)->nullable();
            $table->string('tipo', 40);
            $table->string('tela', 120)->nullable();
            $table->integer('duracao_ms')->nullable();
            $table->jsonb('contexto')->nullable();
            $table->timestamp('criado_em');

            $table->index(['user_id', 'criado_em']);
            $table->index(['visitante_id', 'criado_em']);
            $table->index(['tipo', 'criado_em']);
            // O classificador e o analista agrupam por sessão (calculou o custo e saiu).
            $table->index('sessao_id');
        });

        // A classificação: uma linha POR ENTRADA em estado, não um campo que sobrescreve — a
        // transição é o que gera trabalho. `saiu_em` nulo = estado aberto. `prioridade` mora aqui e
        // não no parecer porque envelhece sozinha; copiada, mentiria no dia seguinte.
        Schema::create('usuario_estados', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('estado', 40);
            $table->timestamp('entrou_em');
            $table->timestamp('saiu_em')->nullable();
            $table->jsonb('motivo')->nullable();
            $table->integer('prioridade')->default(0);
            $table->timestamps();

            $table->index(['user_id', 'saiu_em']);
            $table->index(['estado', 'saiu_em']);
        });

        // No máximo UM estado aberto por usuário, garantido pelo banco (não por convenção): sem isto,
        // uma duplicata aberta nunca se cura, pois o classificador fecha só a linha mais nova.
        // Índice parcial não existe no Blueprint; PostgreSQL é o único banco do projeto.
        DB::statement('CREATE UNIQUE INDEX usuario_estados_um_aberto_por_usuario ON usuario_estados (user_id) WHERE saiu_em IS NULL');

        // O parecer do analista e seu desfecho; a medição (gasto em 14 dias) mora aqui.
        // `decisao`: pendente | aprovado | recusado | editado.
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

            $table->index(['user_id', 'created_at']);
            $table->index('decisao');
        });

        // O assistente (/app/assistente): a conversa é do ATOR (`ator_id`, quem fala), nunca da conta —
        // dois membros da mesma conta não leem a conversa um do outro. `user_id` é o dono, quem paga.
        // `encerrada_em` nulo = conversa aberta. `contexto_*` amarra a conversa a um objeto (processo etc.).
        Schema::create('assistente_conversas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('ator_id')->constrained('users')->cascadeOnDelete();
            $table->string('titulo', 160)->nullable();
            $table->string('contexto_tipo', 40)->nullable();
            $table->unsignedBigInteger('contexto_id')->nullable();
            $table->timestamp('encerrada_em')->nullable();
            // `arquivada_em` = a pessoa removeu da lista. NADA é apagado: as mensagens e o corpus ficam,
            // e a exclusão de verdade continua sendo a do Centro de Privacidade (LimpezaLgpdAnalista).
            $table->timestamp('arquivada_em')->nullable();
            // Amarra o token de confirmação de prévia à conversa (a chave do cache deriva de conversa_id + nonce).
            $table->string('nonce', 64)->nullable();
            $table->timestamps();

            $table->index(['ator_id', 'created_at']);
            // Serve a gaveta: as conversas visíveis de um ator, da mais ativa para a mais antiga.
            $table->index(['ator_id', 'arquivada_em', 'updated_at']);
        });

        // `papel`: usuario | assistente | ferramenta. `payload` guarda o que a tela mostra (resultados das
        // ferramentas); só `texto` volta ao modelo. `incompleta` = turno encerrado por orçamento/falha.
        Schema::create('assistente_mensagens', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conversa_id')->constrained('assistente_conversas')->cascadeOnDelete();
            $table->string('papel', 20);
            $table->text('texto')->nullable();
            $table->jsonb('payload')->nullable();
            $table->boolean('incompleta')->default(false);
            $table->integer('tokens_entrada')->nullable();
            $table->integer('tokens_saida')->nullable();
            // Medição do TURNO, gravada só na mensagem `assistente` que o encerra (RegistrarUsoTurno, 18/11/2026):
            // tokens somados de todas as rodadas, custo estimado em R$ pela tabela do modelo (CustoModelo),
            // modelo usado, rodadas e duração. Nulo = mensagem anterior à medição ou sem chamada ao modelo.
            $table->decimal('custo_reais', 12, 6)->nullable();
            $table->string('modelo', 60)->nullable();
            $table->smallInteger('rodadas')->nullable();
            $table->integer('duracao_ms')->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index(['conversa_id', 'id']);
        });

        // CORPUS DE PEDIDOS do assistente: o que as pessoas pedem, onde o assistente travou e o que teve
        // de empurrar para uma tela. É a evidência de qual solução pronta falta. `texto_mascarado` NUNCA
        // leva CPF/CNPJ (MascararDocumento). `lacunas` = lista de códigos (sem_ferramenta, encaminhou_tela:*,
        // turno_incompleto, falha). Retenção curta e imposta pela poda diária (`analista:podar-eventos`).
        Schema::create('assistente_pedidos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conversa_id')->constrained('assistente_conversas')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('ator_id')->constrained('users')->cascadeOnDelete();
            $table->text('texto_mascarado');
            $table->string('intencao', 40)->nullable();
            $table->string('produto', 60)->nullable();
            $table->jsonb('lacunas')->nullable();
            $table->boolean('converteu')->default(false);
            $table->boolean('desistiu')->default(false);
            $table->integer('custo_centavos')->nullable();
            $table->integer('duracao_ms')->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index(['intencao', 'created_at']);
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('assistente_pedidos');
        Schema::dropIfExists('assistente_mensagens');
        Schema::dropIfExists('assistente_conversas');
        Schema::dropIfExists('pareceres_uso');
        DB::statement('DROP INDEX IF EXISTS usuario_estados_um_aberto_por_usuario');
        Schema::dropIfExists('usuario_estados');
        Schema::dropIfExists('eventos_uso');
        Schema::dropIfExists('contatos_marketing');
    }
};
