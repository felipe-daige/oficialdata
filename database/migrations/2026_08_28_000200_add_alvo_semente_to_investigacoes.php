<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A diligência que nasce de um E-MAIL, de um TELEFONE ou de uma PLACA guarda a semente aqui.
 *
 * 🔴 **Coluna própria e não `alvo_nome_canonico`.** Aquela coluna é o nome canônico de uma PESSOA
 * ou EMPRESA e é lida como tal em todo o resto do módulo (casamento com o dump da RFB, título do
 * quadro, `NomeCanonico::normalizar`). Enfiar `felipe@exemplo.com` ali faria a busca por nome
 * reencontrar a diligência de e-mail e o dump procurar uma pessoa chamada "felipe exemplo com".
 *
 * A semente SOBREVIVE à promoção do alvo, ao contrário do `alvo_nome_canonico`, que é zerado. Ela
 * não é chave de reabertura depois que o documento aparece (o `alvo_tipo` já mudou para
 * `documento`, e a busca por semente filtra por tipo): é PROVENIÊNCIA — de onde esta diligência
 * partiu —, e é isso que o dossiê precisa dizer quando explica como se chegou ao alvo.
 *
 * Guardada NORMALIZADA (`ComandoSkynet::normalizar`): e-mail em caixa baixa, telefone só dígitos,
 * placa em caixa alta sem hífen. Duas grafias da mesma placa abririam dois quadros do mesmo carro.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('investigacoes', function (Blueprint $table) {
            $table->string('alvo_semente', 120)->nullable()->after('alvo_nome_canonico');
            // Reabrir a mesma semente tem de reencontrar o quadro em vez de duplicá-lo, e a
            // consulta é sempre (usuário, tipo, semente).
            $table->index(['user_id', 'alvo_tipo', 'alvo_semente'], 'investigacoes_semente_idx');
        });
    }

    public function down(): void
    {
        Schema::table('investigacoes', function (Blueprint $table) {
            $table->dropIndex('investigacoes_semente_idx');
            $table->dropColumn('alvo_semente');
        });
    }
};
