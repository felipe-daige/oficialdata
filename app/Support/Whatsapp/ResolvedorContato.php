<?php

namespace App\Support\Whatsapp;

use App\Models\Cliente;
use App\Models\Participante;
use App\Support\TelefoneBr;

/**
 * Vínculo de uma conversa de WhatsApp com `clientes`/`participantes` — por TELEFONE, cruzando
 * todos os tenants (é inbox interno da OficialData, não de um cliente específico). Casa pelos 8
 * últimos dígitos na base e confirma com {@see TelefoneBr::canonico()} pra não pegar sufixo
 * coincidente. Fonte única: usado pelo webhook (mensagem nova) e pelo backfill (histórico).
 */
final class ResolvedorContato
{
    /** @return array{0: ?int, 1: ?int} [cliente_id, participante_id] */
    public static function porTelefone(?string $telefoneCanonico): array
    {
        if ($telefoneCanonico === null || strlen($telefoneCanonico) < 8) {
            return [null, null];
        }

        $sufixo = substr($telefoneCanonico, -8);

        $cliente = Cliente::whereRaw("regexp_replace(telefone, '\\D', '', 'g') LIKE ?", ["%{$sufixo}"])
            ->get()
            ->first(fn ($c) => TelefoneBr::canonico($c->telefone) === $telefoneCanonico);

        if ($cliente) {
            return [$cliente->id, null];
        }

        $participante = Participante::whereRaw("regexp_replace(telefone, '\\D', '', 'g') LIKE ?", ["%{$sufixo}"])
            ->get()
            ->first(fn ($p) => TelefoneBr::canonico($p->telefone) === $telefoneCanonico);

        return [null, $participante?->id];
    }
}
