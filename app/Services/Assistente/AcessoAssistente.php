<?php

namespace App\Services\Assistente;

use App\Models\User;
use App\Support\AccountContext;
use Illuminate\Http\Request;

class AcessoAssistente
{
    /** Kill switch: `assistente.ativo` = false desliga o assistente sem deploy. */
    public static function ativo(): bool
    {
        return (bool) config('assistente.ativo', true);
    }

    public static function permitido(Request $request): bool
    {
        $context = $request->attributes->get('account_context');
        $ator = $context instanceof AccountContext ? $context->actor() : $request->user();

        // `hasSession()` antes de ler a sessão: o gate passou a ser consultado também pelo
        // `PaletteRegistry::build()`, que roda em contexto sem sessão (console, fila). Sem o
        // guarda, montar o catálogo fora do web estoura em vez de simplesmente negar. A regra
        // não afrouxa: sem sessão não há usuário autenticado, e as duas linhas acima já recusam.
        return self::permitidoPara(
            $ator,
            $request->user(),
            $request->hasSession() && $request->session()->has('impersonator_id'),
        );
    }

    /** A mesma regra sem `Request`: é com ela que o job do turno autoriza. */
    public static function permitidoPara(?User $ator, ?User $dono, bool $impersonando): bool
    {
        // Impersonação nunca conversa: a conversa seria gravada como da pessoa.
        if ($ator === null || $dono === null || $impersonando) {
            return false;
        }
        // Abertura geral (21/11/2026, decisão do Felipe): toda pessoa autenticada conversa, dona ou membro.
        // `assistente.aberto_para_todos = false` volta ao piloto (admin + lista abaixo) sem deploy. O freio
        // de uso por plano mora em `PoliticaUso::limiteDiario`, não aqui.
        if (config('assistente.aberto_para_todos')) {
            return true;
        }
        // Admin, só na própria conta: nem um administrador opera a Clara dentro da conta de outra pessoa.
        if ($ator->is_admin && (int) $ator->id === (int) $dono->id) {
            return true;
        }

        // Lista de piloto (18/11/2026): conta liberada pelo admin na ficha do usuário. Dono e membros
        // entram. `ownedAccount` como PROPRIEDADE memoiza no model — sidebar, Ctrl+K e home perguntam
        // várias vezes por requisição.
        return $dono->ownedAccount?->assistente_liberado_em !== null;
    }
}
