<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Memória de quais documentos de cartório já foram pedidos **pela nossa conta PJ** — e de quais o
 * ONR já recusou por duplicidade.
 *
 * O bloqueio do RI Digital não é por cliente: a OficialData intermedia com uma conta só, então uma
 * matrícula pedida pelo cliente A faz o pedido do cliente B voltar `620` faturado. Sem esta tabela
 * o sistema só descobre isso DEPOIS de debitar — cobra, apanha da origem, estorna. Foi o laço dos
 * lotes #298, #299 e #300: R$ 132,00 em três rodadas por documentos que nunca existiram.
 *
 * Genérica por `documento` (a chave da fonte) desde o primeiro dia porque a certidão de inteiro
 * teor vai precisar do mesmo estado, e lá é pior: **não existe `certid/lista`** para reconciliar
 * pedidos órfãos, e o emolumento é R$ 76,54 em vez de R$ 23,08.
 *
 * `municipio_slug` existe porque a busca tem que casar "Taquaritinga", "TAQUARITINGA" e
 * "taquaritinga " — o município chega digitado à mão e um espaço a mais reabriria o laço.
 *
 * `cartorio_serventias` mora neste arquivo só porque a regra do repositório é nunca criar migration
 * nova: é o catálogo de serventias medido na página pública de preços do ONR, que deixa a API
 * endereçar o cartório por CNS, CNM ou município em vez de exigir o ordinal ("1º RI").
 * O único é (`servico`, `uf`, `opcao_cidade`, `nome`) porque nenhuma das duas colunas basta sozinha:
 * em Niterói duas serventias são "2º RI" e só a grafia composta da opção de cidade as separa, e
 * uma mesma opção de cidade pode listar serventias de nomes diferentes. `opcao_cidade` guarda a
 * string EXATAMENTE como a página a escreve; `municipio_slug`/`cidade_base_slug` são as formas
 * normalizadas, para a busca não depender de caixa, acento ou espaço.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cartorio_documentos_pedidos', function (Blueprint $table) {
            $table->id();

            // Chave da fonte (`registradores_matricula`, e depois a da certidão): produtos
            // diferentes no portal têm bloqueios independentes, então não se misturam na busca.
            $table->string('documento', 40);

            $table->foreignId('user_id')->constrained()->cascadeOnDelete();

            $table->string('uf', 2);
            $table->string('municipio', 80);
            $table->string('municipio_slug', 80);
            $table->unsignedSmallInteger('cartorio');
            $table->string('matricula', 40);

            // `protocolo` = pedido aceito, emolumento pago, documento vigente na conta.
            // `recusa`    = o ONR recusou por já existir pedido vigente (não gastou emolumento).
            // Os dois bloqueiam a próxima venda; só o primeiro tem `numero_pedido`.
            $table->string('origem', 12);
            $table->string('numero_pedido', 40)->nullable();

            $table->unsignedBigInteger('consulta_lote_id')->nullable();

            // Quando o fato foi observado — a janela de vigência conta a partir daqui, não de
            // `created_at`, para o backfill de pedidos antigos poder datar o que realmente houve.
            $table->timestamp('observado_em');
            $table->timestamps();

            // O índice cobre exatamente a pergunta do gate: "este imóvel tem pedido vigente?".
            $table->index(
                ['documento', 'uf', 'municipio_slug', 'cartorio', 'matricula', 'observado_em'],
                'cartorio_docs_imovel_idx',
            );
        });

        Schema::create('cartorio_serventias', function (Blueprint $table) {
            $table->id();

            // Vocabulário fechado: `matricula` ou `certidao` (chaves de CoberturaOnr::SERVICOS).
            $table->string('servico', 20);
            $table->string('uf', 2);

            // Prefixo de cidade da opção, como a página escreve, e suas formas normalizadas.
            $table->string('municipio', 120);
            $table->string('municipio_slug', 120);

            // A opção de cidade EXATA da página, inclusive sufixos compostos longos.
            $table->string('opcao_cidade', 255);
            $table->string('cidade_base_slug', 120);

            // Nulo quando a serventia não publica número ("Serviço de Registro de Imóveis de Caeté-MG").
            $table->unsignedSmallInteger('ordinal')->nullable();
            $table->string('nome', 255);

            // Dá para montar pedido? Falso quando não há ordinal.
            $table->boolean('enderecavel');

            $table->unsignedInteger('id_cidade_portal')->nullable();
            $table->unsignedInteger('id_portal')->nullable();

            // A origem listou a serventia para este serviço?
            $table->boolean('atende');

            // 6 dígitos, nunca deduzido: só entra quando medido.
            $table->string('cns', 6)->nullable();
            $table->date('medido_em');
            $table->timestamps();

            $table->unique(['servico', 'uf', 'opcao_cidade', 'nome'], 'cartorio_serventias_unica');
            $table->index(['servico', 'uf', 'municipio_slug'], 'cartorio_serventias_municipio_idx');
            $table->index(['servico', 'uf', 'cidade_base_slug'], 'cartorio_serventias_base_idx');
            $table->index('cns', 'cartorio_serventias_cns_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cartorio_serventias');
        Schema::dropIfExists('cartorio_documentos_pedidos');
    }
};
