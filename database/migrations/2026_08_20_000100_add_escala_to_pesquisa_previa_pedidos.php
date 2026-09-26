<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * As colunas que fazem a Pesquisa Prévia escalar sem repetir gasto.
 *
 * - `conta`: qual conta do ONR protocolou. Hoje é uma só, mas a fila é serial POR CONTA — com o
 *   campo aqui, somar contas é adicionar linha de config, não migração no meio de um incidente.
 * - `idempotency_key`: a defesa contra pagar duas vezes o mesmo pedido. Retry de worker, clique
 *   duplo e reenfileiramento passam a colidir numa UNIQUE em vez de virar dois emolumentos.
 * - `tentativas` e `enfileirado_em`: sem eles não dá para distinguir "a fila está lenta" de "este
 *   pedido está preso", que é a pergunta que a operação faz às 18h de uma sexta.
 * - `consulta_lote_id` (2026-09-25): o lote que pediu. O emolumento é debitado por um job da fila
 *   `rpa`, fora do contexto do lote, e sem este vínculo ele entrava no ledger sem lote — a Trilha
 *   de consultas, que soma custo por lote, não mostrava os R$ 24,52 dos lotes #630/#654.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pesquisa_previa_pedidos', function (Blueprint $t) {
            $t->string('conta', 60)->nullable()->after('user_id')->index();
            $t->string('idempotency_key', 120)->nullable()->after('conta')->unique();
            $t->unsignedSmallInteger('tentativas')->default(0)->after('estado');
            $t->timestamp('enfileirado_em')->nullable()->after('tentativas');
            $t->unsignedBigInteger('consulta_lote_id')->nullable()->after('referencia_id')->index();
        });
    }

    public function down(): void
    {
        Schema::table('pesquisa_previa_pedidos', function (Blueprint $t) {
            $t->dropColumn(['conta', 'idempotency_key', 'tentativas', 'enfileirado_em', 'consulta_lote_id']);
        });
    }
};
