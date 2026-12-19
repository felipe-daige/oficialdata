<?php

namespace App\Http\Middleware;

use App\Actions\Clientes\GarantirEmpresaPropria;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Rede de segurança do cadastro "empresa própria" no grupo `web`.
 *
 * A criação em si mora em `GarantirEmpresaPropria` — o mesmo lugar que `ParteDoProcesso` usa como
 * último degrau ao decidir a pasta de um processo novo. Duas cópias já divergiram uma vez (o ramo
 * PF daqui gravava `documento = $user->cnpj` e nunca criava nada), e a empresa própria é dado de
 * negócio, não efeito colateral de ter passado por uma rota.
 */
class EnsureEmpresaPropriaExists
{
    public function __construct(private GarantirEmpresaPropria $garantir) {}

    public function handle(Request $request, Closure $next): mixed
    {
        // Conta da Ficha do Imóvel: o CPF/CNPJ foi digitado na compra, sem conferência, e pode ser de
        // outra pessoa. Não vira cadastro de empresa própria.
        if (! Auth::check() || $request->is('api/*', 'app/investigacao/estudio', 'app/investigacao/estudio/*') || Auth::user()->origem_cadastro === \App\Services\Ficha\CompradorFicha::ORIGEM) {
            return $next($request);
        }

        $user = app()->bound(\App\Support\AccountContext::class)
            ? app(\App\Support\AccountContext::class)->owner()
            : Auth::user()->accountOwner();

        // Nunca derruba a request: sem documento a Action loga e devolve null, e quem PRECISA da
        // pasta (o monitoramento) pede o cadastro ao usuário no momento da decisão.
        $this->garantir->execute($user);

        return $next($request);
    }
}
