<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\ConsultaResultado;
use App\Services\Consultas\ExpansaoPaginasService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Expansão de páginas de uma fonte paginada (TJSP): orçamento e aceite. O preço só é conhecido
 * DEPOIS da primeira consulta, então este endpoint é o único ponto do produto que pode cobrar por
 * páginas — e sempre com o valor exato na mão do usuário.
 *
 * Spec: docs/plataforma/camada-consultas/paginacao-sob-demanda.md.
 */
class ConsultaPaginasController extends Controller
{
    public function __construct(private readonly ExpansaoPaginasService $expansao) {}

    /** Quanto custa completar a relação, sem cobrar nada. */
    public function orcamento(Request $request, ConsultaResultado $resultado, string $fonte): JsonResponse
    {
        $this->autorizar($resultado);

        $orcamento = $this->expansao->orcamento($resultado, $fonte, $this->quantidade($request));
        if ($orcamento === null) {
            return response()->json([
                'success' => false,
                'error' => 'Não há páginas adicionais para buscar nesta consulta.',
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        return response()->json([
            'success' => true,
            'em_andamento' => $this->expansao->emAndamento($resultado, $fonte),
        ] + $orcamento);
    }

    /** Aceite: debita o valor exato e enfileira a busca das páginas restantes. */
    public function expandir(Request $request, ConsultaResultado $resultado, string $fonte): JsonResponse
    {
        $this->autorizar($resultado);

        try {
            $lote = $this->expansao->iniciar(Auth::user(), $resultado, $fonte, $this->quantidade($request));
        } catch (\RuntimeException $e) {
            return response()->json(['success' => false, 'error' => $e->getMessage()], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        return response()->json([
            'success' => true,
            'lote_id' => $lote->getKey(),
            'creditos_cobrados' => (float) $lote->creditos_cobrados,
            'paginas' => count((array) ($lote->resultado_resumo['paginas'] ?? [])),
        ]);
    }

    /**
     * Quantas páginas o usuário pediu. Ausente = tudo o que couber no teto. O serviço reduz ao
     * que existe — aqui só se rejeita lixo (0, negativo, texto), nunca se confia no número.
     */
    private function quantidade(Request $request): ?int
    {
        $bruto = $request->input('paginas');
        if ($bruto === null || $bruto === '') {
            return null;
        }

        $quantidade = (int) $bruto;

        return $quantidade > 0 ? $quantidade : null;
    }

    private function autorizar(ConsultaResultado $resultado): void
    {
        $resultado->loadMissing('lote');
        abort_unless((int) $resultado->lote?->user_id === (int) Auth::id(), 404);
    }
}
