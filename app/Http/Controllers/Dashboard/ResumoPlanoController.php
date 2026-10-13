<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Services\Entitlements\EntitlementService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class ResumoPlanoController extends Controller
{
    public function __construct(private EntitlementService $entitlements) {}

    public function __invoke(Request $request): Response
    {
        $usuario = $request->user()->accountOwner();

        return response()->view('autenticado.partials.topbar-plano-conteudo', [
            'planoNome' => $usuario->hasActiveTrial() ? 'Trial' : ($this->entitlements->planFor($usuario)?->nome ?? 'Gratuito'),
        ])->header('Cache-Control', 'private, no-store');
    }
}
