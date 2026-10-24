<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Services\Monitoramento\LoteColadoCnj;
use App\Support\AccountContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Lote colado de números CNJ: conferir (leitura pura, não cobra) e confirmar (cobra e cria).
 *
 * O dono é sempre `Auth::id()` (a conta), o ator vem do contexto de conta: é quem fica gravado
 * como criador da gaveta. Regra de negócio mora em `LoteColadoCnj`; aqui só HTTP.
 *
 * Spec: docs/produtos/monitoramento-processos/colar-varios-cnj.md
 */
class ProcessosLoteCnjController extends Controller
{
    public function __construct(private LoteColadoCnj $lote) {}

    public function conferir(Request $request): JsonResponse
    {
        $dados = $request->validate([
            'texto' => ['required', 'string', 'max:20000'],
            'periodo' => ['nullable', 'integer'],
        ]);

        $r = $this->lote->conferir(Auth::user(), $dados['texto'], $dados['periodo'] ?? null);

        return response()->json($r, $r['ok'] ? 200 : 422);
    }

    public function confirmar(Request $request): JsonResponse
    {
        $dados = $request->validate([
            'texto' => ['required', 'string', 'max:20000'],
            'gaveta_nome' => ['required', 'string', 'max:120'],
            'cliente_id' => ['nullable', 'integer'],
            'participante_id' => ['nullable', 'integer'],
            'periodo' => ['nullable', 'integer'],
            'preco_confirmado' => ['required', 'numeric', 'min:0'],
        ]);

        $r = $this->lote->confirmar(
            Auth::user(),
            $this->ator(),
            $dados['texto'],
            $dados['gaveta_nome'],
            isset($dados['cliente_id']) ? (int) $dados['cliente_id'] : null,
            isset($dados['participante_id']) ? (int) $dados['participante_id'] : null,
            $dados['periodo'] ?? null,
            (float) $dados['preco_confirmado'],
        );

        if (! $r['ok']) {
            // Preço que mudou entre a conferência e o clique é conflito de estado, não entrada ruim.
            return response()->json($r, ($r['codigo'] ?? null) === 'preco_mudou' ? 409 : 422);
        }

        $r['gaveta_url'] = route('app.processos.acervo', ['gaveta' => $r['gaveta_id'], 'modo' => 'lista']);
        // A tela própria do acompanhamento (spec colar-varios-cnj-acompanhamento.md). Sem o registro
        // da colagem (falha ao gravar), o drawer cai na gaveta.
        $r['acompanhamento_url'] = $r['colagem_id'] ? route('app.processos.colagens.show', $r['colagem_id']) : null;

        return response()->json($r);
    }

    private function ator(): \App\Models\User
    {
        return app()->bound(AccountContext::class)
            ? app(AccountContext::class)->actor()
            : Auth::user();
    }
}
