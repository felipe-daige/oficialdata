<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Quando VOLTAR a falar com esta pessoa.
 *
 * Sem esta coluna o painel só sabia dizer quem nunca foi contatado: um lead com resultado
 * `pendente` sumia da fila de trabalho no dia seguinte e ninguém era lembrado de retornar. O
 * combinado ("me liga terça") é o que faz o registro de contato virar fila, e não diário.
 *
 * Fica no CONTATO e não no cliente porque é o desfecho daquela conversa que marca o retorno; o
 * retorno vigente do lead é o do último contato, do mesmo jeito que o resultado vigente.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('contatos_marketing', function (Blueprint $table) {
            $table->timestamp('proximo_contato_em')->nullable()->after('contatado_em');

            // A consulta quente é "o que vence hoje", varrendo todos os clientes.
            $table->index('proximo_contato_em');
        });
    }

    public function down(): void
    {
        Schema::table('contatos_marketing', function (Blueprint $table) {
            $table->dropIndex(['proximo_contato_em']);
            $table->dropColumn('proximo_contato_em');
        });
    }
};
