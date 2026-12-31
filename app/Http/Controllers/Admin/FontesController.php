<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Dashboard\AdminFontesController;
use App\Http\Controllers\Dashboard\AdminTemposFontesController;
use App\Services\Consultas\Saude\PainelFontesProprias;
use App\Services\Consultas\Saude\VerificacaoManual;
use App\Services\Rpa\PainelSessoes;
use Illuminate\Http\Request;

class FontesController extends Controller
{
    public function __construct(
        private AdminFontesController $catalogo,
        private AdminTemposFontesController $tempos,
        private PainelSessoes $sessoes,
        private PainelFontesProprias $proprias,
        private VerificacaoManual $verificacao,
    ) {}

    public function __invoke(Request $request)
    {
        if ($request->ajax()) {
            return response()->noContent(409);
        }

        $request->validate([
            'ver' => 'nullable|string',
            'dias' => 'nullable|integer',
        ]);
        $dados = $this->catalogo->dados($request);
        $chave = $request->query('fonte');
        abort_if(filled($chave) && $dados['fonteSelecionada'] === null, 404);
        $secao = $request->query('ver');

        $painel = $this->sessoes->montar();
        $painel['acoes'] = collect($painel['acoes'])->keyBy('sessao');
        $painel['sessoes'] = collect($painel['sessoes'])->keyBy('chave')
            ->sortByDesc(fn ($sessao) => $painel['acoes']->has($sessao['chave']))
            ->map(function ($sessao) {
                $sessao['nome'] = str_replace([' · ', '—'], [', ', ','], $sessao['nome']);

                return $sessao;
            });

        return view('admin.fontes', $dados + [
            'aba' => 'fontes',
            'painelSessoes' => $painel,
            'filtros' => ['' => 'Todas'] + AdminFontesController::FILTROS,
            'tempos' => $this->tempos->dados($request),
            'fontesProprias' => in_array($secao, ['proprias', 'atencao'], true) ? $this->proprias->montar() : null,
            'verificacao' => $this->verificacao,
            'gavetaAberta' => $dados['fonteSelecionada'] ? 'editar-fonte' : match ($secao) {
                'proprias', 'atencao' => 'fontes-proprias',
                'tempos' => 'tempos-fontes',
                'inventario' => 'inventario',
                default => null,
            },
        ]);
    }
}
