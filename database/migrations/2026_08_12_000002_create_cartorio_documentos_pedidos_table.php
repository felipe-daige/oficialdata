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
    }

    public function down(): void
    {
        Schema::dropIfExists('cartorio_documentos_pedidos');
    }
};
