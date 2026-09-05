<?php

namespace App\Http\Middleware;

use App\Support\AccountContext;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Restringe /app/marketing a quem cuida de cliente novo: `users.perfil = 'marketing'` ou o
 * operador (`is_admin`, que herda).
 *
 * Aplicado por FQCN nas rotas — mesma razão do EnsureAdmin: bootstrap/app.php não monta alias
 * para os gates de painel.
 *
 * Lê pelo AccountContext quando ele existe: durante impersonação o `actor` é quem realmente está
 * dirigindo, e é a permissão DELE que decide.
 */
class EnsureMarketing
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! Auth::check()) {
            return redirect()->guest(route('login'));
        }

        $actor = app()->bound(AccountContext::class)
            ? app(AccountContext::class)->actor()
            : Auth::user();

        if (! $actor?->podeAcessarMarketing()) {
            abort(403, 'Acesso restrito à equipe de marketing da OficialData.');
        }

        return $next($request);
    }
}
