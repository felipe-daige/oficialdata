<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\ProcessoPasta;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Renomear e excluir pasta. Pasta é organização: excluir não toca processo nem monitoramento
 * (o pivô cai por cascade). Pasta de outra conta é 404, nunca 403, para não confirmar que existe.
 *
 * Spec: docs/produtos/monitoramento-processos/colar-varios-cnj.md
 */
class ProcessoPastasController extends Controller
{
    public function update(Request $request, int $id): JsonResponse
    {
        $pasta = ProcessoPasta::where('user_id', Auth::id())->findOrFail($id);
        $nome = trim((string) $request->validate(['nome' => ['required', 'string', 'max:120']])['nome']);

        $repetido = ProcessoPasta::where('user_id', Auth::id())
            ->where('nome', $nome)->where('id', '!=', $pasta->id)->exists();
        if ($repetido) {
            return response()->json([
                'message' => 'Já existe uma pasta com esse nome.',
                'errors' => ['nome' => ['Já existe uma pasta com esse nome.']],
            ], 422);
        }

        $pasta->update(['nome' => $nome]);

        return response()->json(['ok' => true, 'id' => $pasta->id, 'nome' => $pasta->nome]);
    }

    public function destroy(int $id): JsonResponse
    {
        ProcessoPasta::where('user_id', Auth::id())->findOrFail($id)->delete();

        return response()->json(['ok' => true]);
    }
}
