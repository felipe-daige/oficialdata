<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\Processo;
use App\Services\Consultas\Tjgo\DocumentosPublicosTjgo;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

final class TjgoDocumentosController extends Controller
{
    public function __construct(private readonly DocumentosPublicosTjgo $documentos) {}

    public function __invoke(Request $request, int $id)
    {
        abort_unless(Auth::check(), 401);
        $processo = Processo::comArquivados()->where('user_id', Auth::id())->findOrFail($id);
        $numero = preg_replace('/\D/', '', $processo->numero_cnj);
        abort_unless(strlen($numero) === 20 && substr($numero, 13, 3) === '809', 404);
        $dados = $request->validate(['movimento' => ['sometimes', 'regex:/^\d{1,40}$/']]);
        $movimento = $dados['movimento'] ?? null;
        $resultado = $movimento === null ? $this->documentos->movimentos($numero) : $this->documentos->arquivos($numero, $movimento);

        return response()->view('autenticado.processos._tjgo-documentos-resultados', [
            'processo' => $processo, 'movimento' => $movimento, 'resultado' => $resultado,
        ])->header('Cache-Control', 'private, no-store');
    }
}
