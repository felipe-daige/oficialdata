<?php

namespace App\Support\Mail;

use App\Models\AccountActivityLog;
use App\Models\AccountMember;
use App\Models\ConsultaLote;
use App\Models\SaldoTransacao;
use App\Models\User;
use App\Support\TrilhaConta;

/**
 * Para QUEM vai o e-mail de uma consulta: quem a executou, não o dono da conta.
 *
 * 🔴 O lote é gravado com o `user_id` do DONO — o caixa é um só (`docs/plataforma/multiusuario.md`)
 * —, e todos os avisos de consulta faziam `$lote->user->notify()`. Numa conta com assentos isso
 * mandava para a caixa do titular a certidão que outra pessoa pediu, e quem pediu não recebia
 * nada (a Mariana, conta 35, recebia o que João e Cecília consultavam — 2026-09-13).
 *
 * A autoria é a que já existe, na ordem em que ela é confiável:
 *  1. `account_activity_logs.consulta_criada` — gravado na criação do lote (desde 2026-09-09).
 *     Vence qualquer débito posterior: expandir páginas de um lote alheio debita com OUTRO ator,
 *     e o pedido continua sendo de quem o criou.
 *  2. O primeiro DÉBITO do ledger com `actor_user_id` naquele lote — a única prova dos lotes
 *     anteriores ao log (reconstruída pelo `saldo:vincular-debitos-orfaos`).
 *
 * ⚠️ A terceira perna da trilha do admin (o redirect para a página do lote em 5 s) fica de fora
 * de propósito: é heurística para LEITURA de histórico, e errar aqui entrega documento da empresa
 * a outra pessoa. Sem prova, o dono recebe — que é o comportamento de sempre.
 *
 * 🔴 O assento só recebe enquanto ainda é da conta, e ativo. Certidão de duas etapas chega horas
 * ou dias depois do pedido; se a pessoa saiu da equipe no meio, o documento volta para o dono em
 * vez de ir para um ex-funcionário.
 */
final class DestinatarioConsulta
{
    /**
     * @param  User|null  $reserva  quem o chamador já tinha em mãos (o dono do pedido) — responde
     *                              quando não há lote para ler.
     */
    public static function doLote(?int $loteId, ?User $reserva = null): ?User
    {
        $lote = $loteId !== null ? ConsultaLote::find($loteId) : null;
        if ($lote === null) {
            return $reserva;
        }

        $dono = $reserva !== null && (int) $reserva->id === (int) $lote->user_id
            ? $reserva
            : $lote->user;

        $autorId = self::autorId($lote);
        if ($autorId === null || $dono === null || $autorId === (int) $dono->id) {
            return $dono;
        }

        return self::assentoAtivo($autorId, (int) $dono->id) ?? $dono;
    }

    private static function autorId(ConsultaLote $lote): ?int
    {
        $criou = AccountActivityLog::query()
            ->join('accounts', 'accounts.id', '=', 'account_activity_logs.account_id')
            ->where('accounts.owner_user_id', $lote->user_id)
            ->where('account_activity_logs.acao', TrilhaConta::CONSULTA_CRIADA)
            ->where('account_activity_logs.subject_type', ConsultaLote::class)
            ->where('account_activity_logs.subject_id', $lote->id)
            ->whereNotNull('account_activity_logs.actor_user_id')
            ->orderBy('account_activity_logs.id')
            ->value('account_activity_logs.actor_user_id');

        $criou ??= SaldoTransacao::query()
            ->where('user_id', $lote->user_id)
            ->where('source_type', ConsultaLote::class)
            ->where('source_id', $lote->id)
            ->where('amount', '<', 0)
            ->whereNotNull('actor_user_id')
            ->orderBy('id')
            ->value('actor_user_id');

        return $criou !== null ? (int) $criou : null;
    }

    private static function assentoAtivo(int $autorId, int $donoId): ?User
    {
        $vinculado = AccountMember::query()
            ->where('user_id', $autorId)
            ->whereHas('account', fn ($q) => $q->where('owner_user_id', $donoId))
            ->exists();

        if (! $vinculado) {
            return null;
        }

        return User::query()
            ->whereKey($autorId)
            ->whereNull('bloqueado_em')
            ->whereNull('anonimizado_em')
            ->whereNotNull('email')
            ->first();
    }
}
