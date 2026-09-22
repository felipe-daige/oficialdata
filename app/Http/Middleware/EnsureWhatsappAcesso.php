<?php

namespace App\Http\Middleware;

use App\Support\AccountContext;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Restringe /app/whatsapp a quem tem acesso ao inbox — padrão admin/marketing, ajustável pessoa
 * a pessoa via `User::podeAcessarWhatsapp()`.
 *
 * Aplicado por FQCN nas rotas, mesmo padrão do EnsureMarketing/EnsureAdmin.
 */
class EnsureWhatsappAcesso
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! Auth::check()) {
            return redirect()->guest(route('login'));
        }

        $actor = app()->bound(AccountContext::class)
            ? app(AccountContext::class)->actor()
            : Auth::user();

        if (! $actor?->podeAcessarWhatsapp()) {
            abort(403, 'Acesso restrito à equipe autorizada a atender o WhatsApp.');
        }

        return $next($request);
    }
}
