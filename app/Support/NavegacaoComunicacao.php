<?php

namespace App\Support;

use App\Models\User;

final class NavegacaoComunicacao
{
    public static function itens(?User $ator): array
    {
        $itens = [];
        if ($ator?->podeAcessarWhatsapp()) {
            $itens['whatsapp'] = ['WhatsApp', '/app/whatsapp'];
        }
        if ($ator?->podeAcessarMarketing()) {
            $itens += [
                'clientes' => ['Clientes novos', '/app/marketing'],
                'funil' => ['Funil', '/app/marketing/funil'],
                'materiais' => ['Materiais comerciais', '/app/marketing/materiais'],
            ];
        }

        if ($ator?->is_admin) {
            $itens['novidades'] = ['Novidades', route('app.admin.sistema', ['gaveta' => 'novidades'], absolute: false)];
        }

        return $itens;
    }
}
