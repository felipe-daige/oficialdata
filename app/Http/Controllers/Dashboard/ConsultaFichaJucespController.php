<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\ConsultaResultado;
use App\Services\Consultas\FichaJucespService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Emissão da ficha da JUCESP por NIRE: orçamento e aceite. A consulta por CNPJ só devolve os NIREs
 * encontrados; a ficha em si é uma segunda chamada paga, e este é o único ponto que pode cobrá-la —
 * sempre com o valor exato e o NIRE escolhido pelo usuário.
 *
 * Spec: `docs/verticais/advocacia/expansao-endpoints-sp-brasil.md` §F3.
 */
class ConsultaFichaJucespController extends Controller
{
    public function __construct(private readonly FichaJucespService $ficha) {}

    /** Quais NIREs podem ser emitidos e quanto custa, sem cobrar nada. */
    public function orcamento(ConsultaResultado $resultado): JsonResponse
    {
        $this->autorizar($resultado);

        $orcamento = $this->ficha->orcamento($resultado);
        if ($orcamento === null) {
            return response()->json([
                'success' => false,
                'error' => 'Não há ficha a emitir nesta consulta.',
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        return response()->json([
            'success' => true,
            'em_andamento' => $this->ficha->emAndamento($resultado),
        ] + $orcamento);
    }

    /** Aceite: debita o valor e enfileira a emissão do NIRE escolhido. */
    public function emitir(Request $request, ConsultaResultado $resultado): JsonResponse
    {
        $this->autorizar($resultado);

        $nire = preg_replace('/\D/', '', (string) $request->input('nire'));
        if ($nire === '') {
            return response()->json([
                'success' => false,
                'error' => 'Informe o NIRE da empresa cuja ficha deve ser emitida.',
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        try {
            $lote = $this->ficha->iniciar(Auth::user(), $resultado, $nire);
        } catch (\RuntimeException $e) {
            return response()->json(['success' => false, 'error' => $e->getMessage()], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        return response()->json([
            'success' => true,
            'lote_id' => $lote->getKey(),
            'creditos_cobrados' => (float) $lote->creditos_cobrados,
            'nire' => $nire,
        ]);
    }

    private function autorizar(ConsultaResultado $resultado): void
    {
        $resultado->loadMissing('lote');
        abort_unless((int) $resultado->lote?->user_id === (int) Auth::id(), 404);
    }
}
