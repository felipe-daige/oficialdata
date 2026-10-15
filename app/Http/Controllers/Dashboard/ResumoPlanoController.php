<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Services\Entitlements\EntitlementService;
use App\Support\Planos\NomePlano;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class ResumoPlanoController extends Controller
{
    public function __construct(private EntitlementService $entitlements) {}

    public function __invoke(Request $request): Response
    {
        $usuario = $request->user()->accountOwner();

        return response()->view('autenticado.partials.topbar-plano-conteudo', [
            'planoNome' => NomePlano::de($usuario, $this->entitlements->planFor($usuario)),
        ])->header('Cache-Control', 'private, no-store');
    }
}
