<?php

namespace App\Http\Controllers\Dashboard;

use App\Actions\Consultas\GuardarFiliais;
use App\Http\Controllers\Controller;
use App\Services\Consultas\Filiais\LocalizarFiliais;
use App\Support\ConsultaPorAlvo;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** Buscar filiais de uma empresa e pô-las na relação. docs/produtos/consulta-cnpj/filiais.md */
class ConsultaFiliaisController extends Controller
{
    public function index(Request $request, LocalizarFiliais $localizar): JsonResponse
    {
        abort_unless(ConsultaPorAlvo::liberada(), 403);
        $dados = $request->validate(['documento' => 'required|string|max:20', 'pagina' => 'nullable|integer|min:1|max:1000']);

        try {
            return response()->json(['success' => true] + $localizar->buscar(Auth::user(), $dados['documento'], (int) ($dados['pagina'] ?? 1)));
        } catch (\InvalidArgumentException $e) {
            return response()->json(['success' => false, 'error' => $e->getMessage()], 422);
        }
    }

    public function store(Request $request, GuardarFiliais $guardar): JsonResponse
    {
        abort_unless(ConsultaPorAlvo::liberada(), 403);
        $dados = $request->validate([
            'documentos' => 'required|array|min:1|max:'.GuardarFiliais::MAX_POR_CHAMADA,
            'documentos.*' => 'required|string|max:20',
        ]);

        try {
            return response()->json(['success' => true, 'resultados' => $guardar->execute(Auth::user(), $dados['documentos'])]);
        } catch (\InvalidArgumentException $e) {
            return response()->json(['success' => false, 'error' => $e->getMessage()], 422);
        }
    }
}
