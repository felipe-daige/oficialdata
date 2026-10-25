<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Concerns\RespondeAjax;
use App\Http\Controllers\Controller;
use App\Models\Cliente;
use App\Models\ProcessoColagem;
use App\Services\Monitoramento\AcompanhamentoColagem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Tela própria do acompanhamento de uma colagem de CNJ (`/app/processos/listas/{id}`) e o status
 * que ela consulta enquanto a busca anda. Leitura pura: o retrato vem de `AcompanhamentoColagem`.
 *
 * Dono = `Auth::id()` (o membro chega aqui já como dono, pelo `ResolveAccountContext`); colagem de
 * outra conta é 404, inclusive no status.
 *
 * Spec: docs/produtos/monitoramento-processos/colar-varios-cnj-acompanhamento.md
 */
class ProcessoColagensController extends Controller
{
    use RespondeAjax;

    private const VIEW = 'autenticado.processos.colagem';

    public function __construct(private AcompanhamentoColagem $acompanhamento) {}

    public function show(Request $request, int $id)
    {
        $userId = (int) Auth::id();
        $data = [
            'snapshot' => $this->acompanhamento->snapshot($this->daConta($id)),
            // O drawer "Colar outra lista" mora nesta tela também; ele separa "Minha empresa" dos
            // demais clientes (mesma consulta da tela de Processos).
            'clientes' => Cliente::where('user_id', $userId)
                ->get(['id', 'tipo_pessoa', 'nome', 'razao_social', 'nome_fantasia', 'documento', 'is_empresa_propria'])
                ->sortBy(fn (Cliente $cliente) => mb_strtolower($cliente->nomeExibicao() ?: ($cliente->documento_formatado ?: 'Cliente #'.$cliente->id)))
                ->values(),
            'pastasLote' => \App\Models\ProcessoPasta::paraDrawer($userId),
        ];

        if ($this->isAjaxRequest($request)) {
            return response(view(self::VIEW, $data)->render())->header('Content-Type', 'text/html');
        }

        return view('autenticado.layouts.app', array_merge(['initialView' => self::VIEW], $data));
    }

    public function status(int $id): JsonResponse
    {
        $snapshot = $this->acompanhamento->snapshot($this->daConta($id));

        // Leitores já abertos continuam recebendo a organização da lista durante o polling.
        return response()->json($snapshot + ['gaveta' => $snapshot['pasta']]);
    }

    private function daConta(int $id): ProcessoColagem
    {
        return ProcessoColagem::where('user_id', Auth::id())->findOrFail($id);
    }
}
