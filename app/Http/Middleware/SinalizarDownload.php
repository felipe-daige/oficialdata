<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SinalizarDownload
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $token = $request->input('download_token');

        // Nome único: cookies de outra aba/resposta não encerram o download atual.
        // Middleware global adiciona após EncryptCookies: nenhum dado privado neste sinal.
        if (is_string($token) && preg_match('/\Ad[a-f0-9]{32}\z/', $token)
            && $response->isSuccessful()
            && ($response->headers->has('Content-Disposition')
                || str_contains((string) $response->headers->get('Content-Type'), 'application/pdf'))) {
            $response->headers->setCookie(cookie('od_download_'.$token, '1', 1, '/', null, $request->isSecure(), false, false, 'lax'));
        }

        return $response;
    }
}
