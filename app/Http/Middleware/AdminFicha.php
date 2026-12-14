<?php

namespace App\Http\Middleware;

use App\Services\Ficha\LoginFicha;
use App\Support\Ficha\MarcaFicha;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AdminFicha
{
    public function __construct(private LoginFicha $login) {}

    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(config('app.ficha_compra') && config('app.papel') === 'ficha', 404);

        if ($request->user() === null) {
            return redirect()->to(MarcaFicha::url('/entrar'));
        }
        abort_unless($this->login->admin($request->user()), 404);

        $resposta = $next($request);
        $resposta->headers->set('Cache-Control', 'no-store, private');
        $resposta->headers->set('Referrer-Policy', 'no-referrer');

        return $resposta;
    }
}
