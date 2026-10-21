<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\ProcessoGaveta;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Renomear e excluir gaveta. Gaveta é organização: excluir não toca processo nem monitoramento
 * (o pivô cai por cascade). Gaveta de outra conta é 404, nunca 403, para não confirmar que existe.
 *
 * Spec: docs/produtos/monitoramento-processos/colar-varios-cnj.md
 */
class ProcessoGavetasController extends Controller
{
    public function update(Request $request, int $id): JsonResponse
    {
        $gaveta = ProcessoGaveta::where('user_id', Auth::id())->findOrFail($id);
        $nome = trim((string) $request->validate(['nome' => ['required', 'string', 'max:120']])['nome']);

        $repetido = ProcessoGaveta::where('user_id', Auth::id())
            ->where('nome', $nome)->where('id', '!=', $gaveta->id)->exists();
        if ($repetido) {
            return response()->json([
                'message' => 'Já existe uma gaveta com esse nome.',
                'errors' => ['nome' => ['Já existe uma gaveta com esse nome.']],
            ], 422);
        }

        $gaveta->update(['nome' => $nome]);

        return response()->json(['ok' => true, 'id' => $gaveta->id, 'nome' => $gaveta->nome]);
    }

    public function destroy(int $id): JsonResponse
    {
        ProcessoGaveta::where('user_id', Auth::id())->findOrFail($id)->delete();

        return response()->json(['ok' => true]);
    }
}
