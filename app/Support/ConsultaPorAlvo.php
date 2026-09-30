<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\Auth;

/**
 * Gate único do piloto "consulta pelo alvo". Mesmo desenho de BuscaBens: config pública OU ator
 * admin. Lê o ATOR — em rota de conta `auth()->user()` é o DONO, e um colaborador herdaria o
 * acesso de um dono admin. docs/produtos/consulta-cnpj/fluxo-por-alvo.md
 */
class ConsultaPorAlvo
{
    /** Teto do handoff: `ConsultaController::fontesIndex` faz `->take(50)` no `?alvo=`. */
    public const LIMITE_RELACAO = 50;

    public static function liberada(): bool
    {
        return self::liberadaPara(self::ator());
    }

    public static function liberadaPara(?User $user): bool
    {
        if (! $user) {
            return false;
        }

        return (bool) config('consulta_alvo.publico', false) || (bool) $user->is_admin;
    }

    /**
     * Para onde "Consulta" (sidebar) e "Nova consulta" (Ctrl+K) levam. Segue o MESMO gate da tela:
     * ligar `CONSULTA_ALVO_PUBLICO` faz a virada das entradas e desligar desfaz, sem deploy.
     */
    public static function entrada(?User $user = null): string
    {
        return self::liberadaPara($user ?? self::ator()) ? '/app/consultas/alvos' : '/app/consultas';
    }

    private static function ator(): ?User
    {
        return app()->bound(AccountContext::class)
            ? app(AccountContext::class)->actor()
            : Auth::user();
    }
}
