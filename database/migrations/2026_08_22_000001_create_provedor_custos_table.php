<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Ledger do que SAI do nosso caixa para o provedor — uma linha por chamada faturada.
 *
 * 🔴 Existe porque, até 2026-08-22, o custo real de cada chamada era lido e JOGADO FORA: o
 * `header.price` da InfoSimples chegava no `RespostaProvider`, ia para o cache de dedup por 6 h e
 * desaparecia. Nenhuma tabela guardava. Isso deixava três perguntas de dono sem resposta possível:
 * quanto gastamos, com o quê, e se a fonte que vendemos dá lucro.
 *
 * Não confundir com `credit_transactions`: aquele é o dinheiro do CLIENTE entrando e saindo do
 * saldo dele; este é o NOSSO dinheiro saindo para o fornecedor. Cruzar os dois é o que mede a
 * margem real — que hoje só é presumida na tabela de preço.
 *
 * Não há backfill possível: `consulta_resultados.resultado_dados` guarda o dado normalizado, não a
 * resposta crua, e o `header` não sobrevive. O ledger começa vazio, valendo a partir de agora.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sollos_faturamento_diario', function (Blueprint $table) {
            $table->date('dia_utc')->primary();
            $table->decimal('total_reais', 12, 2);
        });

        Schema::create('provedor_custos', function (Blueprint $table) {
            $table->id();

            // Quem cobrou de nós: `infosimples`, `ridigital`, `minhareceita`… Igual ao
            // `ConsultaProvider::nome()`, e é o eixo do saldo pré-pago.
            $table->string('provedor', 40);

            // Slug exato chamado na origem (`receita-federal/cnpj`). É o que permite achar a
            // chamada cara sem depender do nosso nome interno de fonte.
            $table->string('slug', 120);

            // Chave da fonte no `FonteRegistry`, quando o slug pertence ao catálogo. Fica nula em
            // chamada fora do catálogo (probe, descoberta), que existe e também custa.
            $table->string('fonte_chave', 80)->nullable();

            // 🔴 O valor VEIO DA RESPOSTA (`header.price`), não da nossa tabela de preço. O preço
            // de tabela é o que ACHAMOS que custa; este é o que custou. Divergir entre os dois é
            // justamente o que este ledger serve para revelar.
            $table->decimal('custo_reais', 10, 4);
            // Quanto foi cobrado do CLIENTE por esta chamada, quando se sabe (2026-09-14). Separa
            // chamada INCLUSA (0,00) de chamada vendida — que é a pergunta da franquia do plano.
            //
            // ⚠️ `null` é "não informado por este caminho", jamais zero: zero significaria incluso
            // e inflaria o consumo da franquia de quem, na verdade, pagou.
            $table->decimal('preco_cliente_reais', 10, 4)->nullable();

            // `header.billable` como o provedor declarou. Só linha faturada entra aqui, mas o
            // campo fica explícito: `null` significa "provedor não informou" e a leitura segura
            // trata como não faturado — nunca inferir cobrança pelo código de retorno.
            $table->boolean('billable')->nullable();

            // Código 6xx do catálogo. Guardado porque erro faturado é o gasto que mais dói: pagar
            // por resposta que não serviu ao cliente (606/607/619/620 são billable).
            $table->integer('code')->nullable();
            $table->string('status', 30)->nullable();  // sucesso|nao_encontrado|retry|fatal…

            // A quem essa chamada serviu. Nulos de propósito: varredura de monitoramento e smoke
            // não têm lote nem conta, e continuam sendo dinheiro que saiu.
            $table->foreignId('account_id')->nullable()->constrained('accounts')->nullOnDelete();
            $table->unsignedBigInteger('consulta_lote_id')->nullable();

            // De onde partiu a chamada: `consulta`, `monitoramento`, `clearance`, `smoke`…
            // Sem isto, o gasto da varredura horária se confunde com o da venda.
            $table->string('origem', 30)->nullable();

            $table->timestamp('created_at')->useCurrent();

            // O painel pergunta "quanto saiu deste provedor neste período" e "qual fonte gastou
            // mais" — os dois índices atendem exatamente essas duas perguntas.
            $table->index(['provedor', 'created_at']);
            $table->index(['fonte_chave', 'created_at']);
            $table->index('consulta_lote_id');
        });

        // Ledger da FRANQUIA (escada 2026-10, 2026-09-30). Separado de `provedor_custos` porque
        // aquele é custo de PROVEDOR por chamada — robô próprio sem custo não grava linha, e o
        // preço de venda nunca foi preenchido. Isto é o que foi VENDIDO por célula (alvo × fonte)
        // dentro da cota. Estorno marca `estornado_em`, nunca apaga: é trilha.
        Schema::create('franquia_consumos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('account_id')->constrained('accounts')->cascadeOnDelete();
            $table->string('eixo', 20);
            $table->unsignedSmallInteger('unidades');
            $table->string('fonte_chave', 120);
            $table->string('alvo_chave', 120);
            $table->foreignId('consulta_lote_id')->nullable()->constrained('consulta_lotes')->nullOnDelete();
            $table->timestamp('estornado_em')->nullable();
            $table->timestamp('created_at')->nullable();
            $table->index(['account_id', 'eixo', 'created_at']);
            $table->index(['consulta_lote_id']);
        });

        // O TEMPO de cada chamada externa (2026-09-25), irmão do ledger de custo e escrito pelo
        // mesmo `ProviderObservado`. Aqui entra TODA chamada, faturada ou não, e inclusive a que
        // estourou em exceção: um timeout de 9 min é justamente o dado que a média precisa ver.
        // Antes disto nenhuma duração era guardada em lugar nenhum — o "quanto demora a matrícula?"
        // era respondido reconstruindo datas de lote à mão. Ver
        // docs/plataforma/camada-consultas/tempo-por-fonte.md.
        Schema::create('fonte_chamadas', function (Blueprint $table) {
            $table->id();
            $table->string('provedor', 40);
            $table->string('slug', 120);
            $table->string('fonte_chave', 80)->nullable();
            $table->string('status', 30)->nullable();   // do RespostaProvider; `excecao` = estourou
            $table->integer('code')->nullable();
            $table->unsignedInteger('duracao_ms');
            $table->unsignedBigInteger('consulta_lote_id')->nullable();
            $table->string('origem', 30)->nullable();
            // Sem `useCurrent()`: o default do BANCO carimba em horário de SP, e a convenção dos
            // timestamps persistidos é UTC. Quem grava passa o `now()` do Laravel.
            $table->timestamp('created_at');

            $table->index(['fonte_chave', 'created_at']);
            $table->index('consulta_lote_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fonte_chamadas');
        Schema::dropIfExists('franquia_consumos');
        Schema::dropIfExists('sollos_faturamento_diario');
        Schema::dropIfExists('provedor_custos');
    }
};
