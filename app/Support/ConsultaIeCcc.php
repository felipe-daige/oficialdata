<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\Auth;

/**
 * Gate do botão "Consultar IE" (CCC) da ficha do alvo — janela fechada: só ADMIN executa, os demais
 * veem o botão com o selo "Em breve".
 *
 * Fechado porque a sessão do CCC depende de login humano no gov.br (VNC) e ainda não se sabe quanto
 * ela sobrevive (docs/provedores/sefaz-rs/sintegra.md, 2026-09-24). Lê o ATOR, nunca o dono da conta:
 * `auth()->user()` em rota de conta é o dono (mesma regra de `BuscaBens`).
 */
final class ConsultaIeCcc
{
    public static function liberada(): bool
    {
        return (bool) self::ator()?->is_admin;
    }

    private static function ator(): ?User
    {
        return app()->bound(AccountContext::class)
            ? app(AccountContext::class)->actor()
            : Auth::user();
    }
}
