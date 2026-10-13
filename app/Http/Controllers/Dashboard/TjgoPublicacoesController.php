<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\Processo;
use App\Services\Consultas\Tjgo\PublicacoesTjgoTransporte;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

final class TjgoPublicacoesController extends Controller
{
    public function __construct(private readonly PublicacoesTjgoTransporte $transporte) {}

    public function __invoke(Request $request, int $id)
    {
        abort_unless(Auth::check(), 401);
        $processo = Processo::comArquivados()->where('user_id', Auth::id())->findOrFail($id);
        $numero = preg_replace('/\D/', '', $processo->numero_cnj);
        abort_unless(strlen($numero) === 20 && substr($numero, 13, 3) === '809', 404);
        $dados = $request->validate(['pagina' => ['sometimes', 'integer', 'min:1']]);
        $resultado = $this->transporte->consultar($numero, (int) ($dados['pagina'] ?? 1));

        // A resposta pública não expõe o HTML bruto/evidência ou parâmetros internos.
        return response()->view('autenticado.processos._tjgo-publicacoes-resultados', [
            'publicacoes' => $resultado['publicacoes'],
            'confirmado' => $resultado['status'] === 'confirmado',
            'pagina' => $resultado['pagina_atual'],
            'paginas' => $resultado['paginas'],
        ])->header('Cache-Control', 'private, no-store');
    }
}
