<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\Processo;
use App\Services\Consultas\Tjgo\DocumentosPublicosTjgo;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

final class TjgoDocumentoController extends Controller
{
    public function __construct(private readonly DocumentosPublicosTjgo $documentos) {}

    public function __invoke(Request $request, int $id)
    {
        abort_unless(Auth::check(), 401);
        $processo = Processo::comArquivados()->where('user_id', Auth::id())->findOrFail($id);
        $numero = preg_replace('/\D/', '', $processo->numero_cnj);
        abort_unless(strlen($numero) === 20 && substr($numero, 13, 3) === '809', 404);
        $dados = $request->validate([
            'movimento' => ['required', 'regex:/^\d{1,40}$/'],
            'arquivo' => ['required', 'regex:/^\d{1,40}$/'],
            'formato' => ['required', 'in:pdf,html,recibo'],
        ]);
        $documento = $this->documentos->baixar($numero, $dados['movimento'], $dados['arquivo'], $dados['formato']);
        abort_if($documento === null, 503, 'A origem não confirmou acesso ao documento.');
        $extensao = ['pdf' => 'pdf', 'html' => 'html', 'recibo' => 'p7s'][$dados['formato']];

        return response($documento['conteudo'])
            ->header('Content-Type', $dados['formato'] === 'pdf' ? 'application/pdf' : 'application/octet-stream')
            ->header('Content-Disposition', 'attachment; filename="tjgo-'.$numero.'-'.$dados['arquivo'].'.'.$extensao.'"')
            ->header('Cache-Control', 'private, no-store')
            ->header('X-Content-Type-Options', 'nosniff')
            ->header('Content-Security-Policy', "sandbox; default-src 'none'");
    }
}
