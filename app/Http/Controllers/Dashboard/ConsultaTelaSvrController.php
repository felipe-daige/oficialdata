<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\ConsultaResultado;
use App\Services\Arquivos\ArquivoUsuarioService;
use App\Services\Consultas\ValoresReceber\TelaSvr;
use App\Support\AccountContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Anexo e leitura da tela do SVR que o titular salvou. Ver {@see TelaSvr} — por que o valor só chega
 * por este caminho. Não consulta origem nenhuma e não cobra.
 */
class ConsultaTelaSvrController extends Controller
{
    public function __construct(
        private readonly TelaSvr $telas,
        private readonly ArquivoUsuarioService $arquivos,
    ) {}

    public function enviar(Request $request, int $resultado): JsonResponse
    {
        $linha = $this->resultadoDoUsuario($resultado);

        $request->validate([
            'arquivo' => ['required', 'file', 'max:'.(TelaSvr::MAX_MB * 1024), 'mimes:'.implode(',', TelaSvr::EXTENSOES)],
        ], [
            'arquivo.required' => 'Selecione a tela do SVR que o titular enviou.',
            'arquivo.max' => 'A tela pode ter no máximo '.TelaSvr::MAX_MB.' MB.',
            'arquivo.mimes' => 'Envie a tela em PDF, PNG, JPG ou WEBP.',
        ]);

        $tela = $this->telas->anexar($linha, $request->file('arquivo'), $request->user(), $this->ator());

        return response()->json([
            'success' => true,
            'tela' => ['nome' => $tela['nome_original']],
        ]);
    }

    public function baixar(Request $request, int $resultado, int $indice): StreamedResponse|BinaryFileResponse
    {
        $linha = $this->resultadoDoUsuario($resultado);
        $path = $this->telas->caminho($linha, $indice, (int) Auth::id());

        abort_if($path === null, 404, 'A tela do SVR não está mais disponível.');

        $nome = (string) ($this->telas->tela($linha, $indice)['nome_original'] ?? basename($path));
        $extensao = strtolower(pathinfo($path, PATHINFO_EXTENSION)) ?: 'bin';

        // Mesmo visualizador do comprovante: modal no desktop, aba nativa no celular.
        if ($request->boolean('preview')) {
            $preview = $this->arquivos->previewResponse($path, $nome, $extensao);

            if ($preview !== null) {
                return $preview;
            }
        }

        return Storage::disk('local')->download($path, $nome);
    }

    /** Escopo da conta na leitura, como o download do comprovante: o dono é quem pagou o lote. */
    private function resultadoDoUsuario(int $id): ConsultaResultado
    {
        $linha = ConsultaResultado::with('lote')->find($id);

        abort_unless($linha && (int) $linha->lote?->user_id === (int) Auth::id(), 404);

        return $linha;
    }

    private function ator(): \App\Models\User
    {
        return app()->bound(AccountContext::class)
            ? app(AccountContext::class)->actor()
            : Auth::user();
    }
}
