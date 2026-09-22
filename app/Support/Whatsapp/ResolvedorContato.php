<?php

namespace App\Support\Whatsapp;

use App\Models\Cliente;
use App\Models\Participante;
use App\Models\User;
use App\Support\TelefoneBr;

/**
 * Vínculo de uma conversa de WhatsApp com os três cadastros que podem ser a mesma pessoa —
 * `clientes`, `participantes` e o LEAD (`users`) — sempre por TELEFONE, cruzando todos os
 * tenants (é inbox interno da OficialData, não de um cliente específico). Casa pelos 8 últimos
 * dígitos na base e confirma com {@see TelefoneBr::canonico()} pra não pegar sufixo coincidente.
 * Fonte única: usado pelo webhook (mensagem nova), pelo backfill, pela ficha escrita à mão e
 * pela abordagem iniciada no painel de marketing.
 */
final class ResolvedorContato
{
    /** @return array{0: ?int, 1: ?int, 2: ?int} [cliente_id, participante_id, lead_user_id] */
    public static function porTelefone(?string $telefoneCanonico): array
    {
        if ($telefoneCanonico === null || strlen($telefoneCanonico) < 8) {
            return [null, null, null];
        }

        $sufixo = substr($telefoneCanonico, -8);
        $lead = self::lead($telefoneCanonico, $sufixo);

        $cliente = Cliente::whereRaw("regexp_replace(telefone, '\\D', '', 'g') LIKE ?", ["%{$sufixo}"])
            ->get()
            ->first(fn ($c) => TelefoneBr::canonico($c->telefone) === $telefoneCanonico);

        if ($cliente) {
            return [$cliente->id, null, $lead];
        }

        $participante = Participante::whereRaw("regexp_replace(telefone, '\\D', '', 'g') LIKE ?", ["%{$sufixo}"])
            ->get()
            ->first(fn ($p) => TelefoneBr::canonico($p->telefone) === $telefoneCanonico);

        return [null, $participante?->id, $lead];
    }

    /**
     * 🔴 **Match único obrigatório.** Dois cadastros no mesmo número devolvem `null`: pendurar o
     * atendimento na ficha errada não aparece em tela nenhuma, e é pior que não vincular.
     *
     * Os três predicados são a MESMA fronteira do `MarketingClientesService::somenteClientes()`
     * — sem eles o inbox vincularia a conversa à conta de quem opera o painel.
     */
    private static function lead(string $telefoneCanonico, string $sufixo): ?int
    {
        $candidatos = User::whereRaw("regexp_replace(telefone, '\\D', '', 'g') LIKE ?", ["%{$sufixo}"])
            ->where('is_admin', false)
            ->where('perfil', User::PERFIL_CLIENTE)
            ->whereNull('anonimizado_em')
            ->get()
            ->filter(fn (User $u) => TelefoneBr::canonico($u->telefone) === $telefoneCanonico);

        return $candidatos->count() === 1 ? (int) $candidatos->first()->id : null;
    }
}
