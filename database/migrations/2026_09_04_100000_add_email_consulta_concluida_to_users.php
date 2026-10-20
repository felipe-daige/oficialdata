<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * O interruptor do e-mail de "consulta concluída" — o aviso que leva o KIT de documentos do lote.
 *
 * 🔴 Coluna própria, e não `alertas_operacionais`: aquele toggle governa o alerta de risco (fonte
 * fora do ar, saldo, cobrança). Este e-mail é a ENTREGA da consulta, e quem quer o dossiê na caixa
 * de entrada não é necessariamente quem quer ser avisado de incidente — e vice-versa. Amarrar os
 * dois faria desligar um custar o outro.
 *
 * 🔴 Default `false`, e o motivo é o único que importa numa caixa de entrada: a consulta síncrona
 * termina com o cliente OLHANDO o resultado. Avisar por e-mail que acabou o que ele acabou de ver é
 * flood, e quem recebe o dispensável para de ler quando chega o que importa. O valor deste e-mail é
 * o KIT — ter o PDF arquivável meses depois sem voltar ao sistema —, e isso é escolha de quem
 * arquiva, não padrão para todo mundo. Nasceu `true` em 2026-09-04 e virou `false` no mesmo dia,
 * depois do primeiro lote real (um dossiê de CPF chegou anunciado como "Apontamentos encontrados").
 * Quem quiser o kit liga em /app/configuracoes.
 *
 * `whatsapp_avisos` (2026-10-08) mora aqui pelo mesmo eixo — canal de ENTREGA, toggle próprio. É
 * o oposto no default: `true`, porque só leva o que chega horas depois (certidão de duas etapas),
 * quando o cliente já saiu da tela. Desligar é escolha dele; o e-mail segue obrigatório.
 *
 * `avisos_admin_email` (2026-10-20) é o mesmo eixo do lado do OPERADOR: o e-mail dos avisos de
 * operação (`App\Notifications\*Admin`). Default `true`; `false` mantém o admin no console sem
 * fazê-lo plantão (sócio, apoio). Porta em `User::routeNotificationForMail`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('email_consulta_concluida')->default(false);
            $table->boolean('whatsapp_avisos')->default(true);
            $table->boolean('avisos_admin_email')->default(true);
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['email_consulta_concluida', 'whatsapp_avisos', 'avisos_admin_email']);
        });
    }
};
