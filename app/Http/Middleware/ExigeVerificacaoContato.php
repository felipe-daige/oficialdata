<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Support\AccountContext;
use App\Support\Auth\VerificacaoExigida;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Trava de entrada do /app: quem precisa confirmar celular (ou, se suspeito, também o e-mail) só
 * vê /app/verificar-contato. Regra em VerificacaoExigida; spec em docs/plataforma/verificacao-celular.md.
 *
 * AJAX/JSON recebe 409 com `redirect`: o SPA trata não-OK recarregando a URL inteira, e o GET
 * full-page cai aqui de novo e vai para a tela. Impersonação nunca é travada (o admin precisa ver
 * a conta como ela é, inclusive travada para o titular).
 */
class ExigeVerificacaoContato
{
    private const LIBERADAS = [
        'app.verificar-contato',
        'app.verificar-contato.*',
        'app.reaceite.*',
        'app.perfil.email.*',
        'verification.*',
        'app.eventos-uso',
        'logout',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $user = app()->bound(AccountContext::class)
            ? app(AccountContext::class)->actor()
            : $request->user();

        if (! $user instanceof User
            || $request->session()->has('impersonator_id')
            || $request->routeIs(...self::LIBERADAS)
            // Operador travado ainda alcança o painel admin: é de lá que se desliga a chave global
            // ou se marca o próprio celular como confirmado quando o WhatsApp falha. O piloto
            // continua testando a trava em todo o resto do app.
            || ($user->is_admin && $request->routeIs('app.admin.*'))
            || ! VerificacaoExigida::pendente($user)) {
            return $next($request);
        }

        if ($request->ajax() || $request->expectsJson()) {
            return response()->json([
                'message' => 'Confirme seu celular para continuar.',
                'redirect' => '/app/verificar-contato',
            ], 409);
        }

        $voltar = $request->isMethod('GET') ? '/'.ltrim($request->path(), '/') : null;

        return redirect('/app/verificar-contato'.($voltar ? '?voltar='.urlencode($voltar) : ''));
    }
}
