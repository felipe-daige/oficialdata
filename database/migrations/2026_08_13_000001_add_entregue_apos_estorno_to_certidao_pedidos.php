<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Quando o documento chegou DEPOIS de o valor já ter voltado ao cliente.
 *
 * Aconteceu de verdade no pedido #8 (2026-08-13): a conferência das 01h37 voltou `608`
 * "Não foi possível realizar o login", o motor tratou como falha terminal e estornou R$ 98,00 — mas
 * o protocolo `P26080508027D` continuava vivo no cartório, e às 13h32 a certidão foi baixada e
 * entregue. O emolumento de R$ 76,98 já tinha saído do NOSSO saldo no portal e não é estornável
 * pelo cartório.
 *
 * Decisão do sócio (2026-08-13): **não recobrar**. O cliente leu "o valor voltou integralmente para
 * o seu saldo" no card; cobrar depois dessa frase é pior que o prejuízo. Entrega o documento e
 * assume a perda.
 *
 * Daí esta coluna: sem ela a perda fica invisível — some num campo `erro` de texto e ninguém
 * consegue responder "quantas vezes entregamos sem receber, e quanto isso custou". Com ela é uma
 * query. É registro contábil de prejuízo, não estado da máquina: o estado continua sendo `baixada`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('certidao_pedidos', function (Blueprint $table) {
            $table->timestamp('entregue_apos_estorno_em')->nullable()->after('concluido_em');
        });
    }

    public function down(): void
    {
        Schema::table('certidao_pedidos', function (Blueprint $table) {
            $table->dropColumn('entregue_apos_estorno_em');
        });
    }
};
