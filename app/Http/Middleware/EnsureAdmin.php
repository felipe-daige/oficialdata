<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Support\AccountContext;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Restringe rotas ao operador OficialData (users.is_admin = true).
 *
 * Aplicado por FQCN nas rotas (bootstrap/app.php não é montado — mesma razão do
 * RequiresEntitlement). Visitante → login; autenticado sem flag → 403.
 *
 * Com o parâmetro `estudio`, passa também o perfil `estudio` (rotas do Estúdio).
 */
class EnsureAdmin
{
    public static function permite(?User $ator): bool
    {
        return (bool) $ator?->is_admin;
    }

    public function handle(Request $request, Closure $next, ?string $area = null): Response
    {
        if (! Auth::check()) {
            return redirect()->guest(route('login'));
        }

        $actor = app()->bound(AccountContext::class)
            ? app(AccountContext::class)->actor()
            : Auth::user();

        if (! ($area === 'estudio' ? $actor?->podeAcessarEstudio() : self::permite($actor))) {
            abort(403, 'Acesso restrito ao operador OficialData.');
        }

        return $next($request);
    }
}
