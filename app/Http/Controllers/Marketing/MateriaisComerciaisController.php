<?php

namespace App\Http\Controllers\Marketing;

use App\Http\Controllers\Concerns\RespondeAjax;
use App\Http\Controllers\Controller;
use App\Services\Marketing\MateriaisComerciais;
use App\Support\AccountContext;
use Illuminate\Http\Request;

/**
 * Materiais comerciais (PDFs e vídeo) na Comunicação (admin e marketing, via `EnsureMarketing`). Abrir e baixar ficam
 * fora do SPA: a resposta é o arquivo. Excluir é só do admin.
 */
class MateriaisComerciaisController extends Controller
{
    use RespondeAjax;

    private const AUTH_LAYOUT_VIEW = 'autenticado.layouts.app';

    public function __construct(private readonly MateriaisComerciais $materiais) {}

    public function index(Request $request)
    {
        $view = 'autenticado.marketing.materiais';
        $data = [
            'atuais' => $this->materiais->atuais(),
            'propostas' => $this->materiais->propostas(),
            'anteriores' => $this->materiais->anteriores(),
            'podeExcluir' => (bool) $this->ator()?->is_admin,
        ];

        if ($this->isAjaxRequest($request)) {
            return response(view($view, $data)->render())->header('Content-Type', 'text/html');
        }

        return view(self::AUTH_LAYOUT_VIEW, array_merge(['initialView' => $view], $data));
    }

    public function abrir(Request $request)
    {
        $caminho = $this->materiais->resolver((string) $request->query('arquivo', '')) ?? abort(404);

        // `file()` atende `Range`: o <video> da tela avança e volta sem baixar o arquivo inteiro.
        return response()->file($caminho, [
            'Content-Type' => $this->materiais->mime((string) $request->query('arquivo', '')),
            'Content-Disposition' => 'inline; filename="'.addcslashes($this->materiais->nomeDownload((string) $request->query('arquivo', '')), '"\\').'"',
        ]);
    }

    public function baixar(Request $request)
    {
        $caminho = $this->materiais->resolver((string) $request->query('arquivo', '')) ?? abort(404);

        return response()->download($caminho, $this->materiais->nomeDownload((string) $request->query('arquivo', '')), ['Content-Type' => $this->materiais->mime((string) $request->query('arquivo', ''))]);
    }

    public function gerarPropostaApi(Request $request)
    {
        $dados = $request->validate([
            'para' => ['required', 'string', 'max:120'],
            'teste_ate' => ['nullable', 'date_format:Y-m-d'],
        ], [], ['para' => 'destinatário', 'teste_ate' => 'fim do teste']);

        $relativo = $this->materiais->gerarPropostaApi(trim($dados['para']), $dados['teste_ate'] ?? null);

        return redirect('/app/marketing/materiais')->with('material_gerado', $relativo);
    }

    public function excluir(Request $request)
    {
        abort_unless((bool) $this->ator()?->is_admin, 403, 'Só o admin exclui materiais comerciais.');
        $arquivo = (string) $request->query('arquivo', '');
        $this->materiais->excluir($arquivo) || abort(404);

        return redirect('/app/marketing/materiais')->with('material_excluido', basename($arquivo));
    }

    private function ator()
    {
        return app()->bound(AccountContext::class) ? app(AccountContext::class)->actor() : auth()->user();
    }
}
