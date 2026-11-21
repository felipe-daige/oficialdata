<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\ConsultaLote;
use App\Services\Consultas\TentarNovamenteLote;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;

/**
 * "Tentar novamente" da página do lote: o modal cota (GET) e o clique executa (POST) as fontes que
 * falharam por nossa conta e já voltaram ao saldo. Regras e porquês: {@see TentarNovamenteLote}.
 */
class ConsultaTentarNovamenteController extends Controller
{
    public function __construct(private TentarNovamenteLote $tentar) {}

    /** Preço de agora para o modal. Não cobra nem toca origem. */
    public function cotar(Request $request, int $id): JsonResponse
    {
        [$lote, $oferta] = $this->oferta($id);
        if ($oferta === null) {
            return response()->json(['message' => 'Não há fonte para tentar de novo neste lote agora.'], 409);
        }
        [$status, $cotacao] = $this->tentar->cotar($request, $oferta);

        return response()->json($status === 200 ? $cotacao + [
            'fontes' => $oferta['fontes_nomes'],
            'alvos' => array_map(fn (array $a) => ['nome' => $a['nome'], 'documento' => \App\Support\Documento::formatar($a['documento'])], $oferta['alvos']),
        ] : $cotacao, $status);
    }

    /** O clique que gasta: lote NOVO pela porta da tela de Consultas, idempotente pelo `pedido` do modal. */
    public function executar(Request $request, int $id): JsonResponse
    {
        $in = $request->validate(['pedido' => 'required|uuid']);
        [$lote, $oferta] = $this->oferta($id);

        // Replay do mesmo modal depois do 1º sucesso: a oferta já pode ter sumido (o lote novo não
        // muda o antigo, mas a fonte pode ter saído do ar). O `pedido_busca` da tela devolve o lote
        // já aberto; sem oferta, só o replay explícito chega até lá.
        $existente = ConsultaLote::where('user_id', Auth::id())->where('tab_id', $in['pedido'])->first();
        if ($existente !== null) {
            return response()->json(['lote_id' => $existente->id,
                'url' => route('app.consulta.lote.show', ['id' => $existente->id], false)]);
        }
        if ($oferta === null) {
            return response()->json(['message' => 'Não há fonte para tentar de novo neste lote agora.'], 409);
        }

        $lock = Cache::lock('consulta_tentar_novamente:'.Auth::id().':'.$lote->id, 30);
        if (! $lock->get()) {
            return response()->json(['message' => 'Esta nova tentativa já está sendo iniciada.'], 409);
        }
        try {
            [$status, $corpo] = $this->tentar->executar($request, $oferta, $in['pedido']);
        } finally {
            $lock->release();
        }

        return response()->json($corpo, $status);
    }

    /** @return array{0: ConsultaLote, 1: ?array<string, mixed>} */
    private function oferta(int $id): array
    {
        $lote = ConsultaLote::where('id', $id)->where('user_id', Auth::id())->firstOrFail();

        return [$lote, $this->tentar->oferta($lote, (int) Auth::id())];
    }
}
