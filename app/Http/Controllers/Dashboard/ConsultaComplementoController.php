<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\ConsultaResultado;
use App\Services\Consultas\ComplementoPeriodosService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Botão "Completar" de uma lista incompleta por período de autuação: o aceite debita o valor exato
 * e enfileira a busca só dos períodos que faltaram ({@see ComplementoPeriodosService}).
 */
class ConsultaComplementoController extends Controller
{
    public function __construct(private readonly ComplementoPeriodosService $complemento) {}

    public function iniciar(ConsultaResultado $resultado, string $fonte): JsonResponse
    {
        $resultado->loadMissing('lote');
        abort_unless((int) $resultado->lote?->user_id === (int) Auth::id(), 404);

        try {
            $lote = $this->complemento->iniciar(Auth::user(), $resultado, $fonte);
        } catch (\RuntimeException $e) {
            return response()->json(['success' => false, 'error' => $e->getMessage()], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        return response()->json([
            'success' => true,
            'lote_id' => $lote->getKey(),
            'creditos_cobrados' => (float) $lote->creditos_cobrados,
        ]);
    }
}
