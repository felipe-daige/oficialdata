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
    }

    public function down(): void
    {
        Schema::dropIfExists('pareceres_uso');
        DB::statement('DROP INDEX IF EXISTS usuario_estados_um_aberto_por_usuario');
        Schema::dropIfExists('usuario_estados');
        Schema::dropIfExists('eventos_uso');
        Schema::dropIfExists('contatos_marketing');
    }
};
