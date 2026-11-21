<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Concerns\RespondeAjax;
use App\Http\Controllers\Controller;
use App\Support\AccountContext;
use Illuminate\Http\Request;

class RelatorioJudicialController extends Controller
{
    use RespondeAjax;

    public function __invoke(Request $request)
    {
        $contexto = app()->bound(AccountContext::class) ? app(AccountContext::class) : null;
        $ator = $contexto?->actor() ?? $request->user();
        abort_unless($ator?->is_admin, 403);
        $owner = $contexto?->owner() ?? $request->user();
        $dados = [
            'dossieCatalogo' => ['PF' => app(\App\Services\Relatorios\DossieJudicial::class)->catalogo('PF', $owner->id),
                'PJ' => app(\App\Services\Relatorios\DossieJudicial::class)->catalogo('PJ', $owner->id)],
            'dossieClasses' => \App\Services\Relatorios\DossieJudicial::CLASSES,
            'dossieEsferas' => \App\Services\Relatorios\DossieJudicial::ESFERAS,
            'dossieUfs' => \App\Services\Relatorios\ComposicaoEssencial::UFS,
            'dossieContexto' => $owner->id.':'.$ator->id,
        ];
        $view = 'autenticado.relatorios.judicial';

        return response()->view($this->isAjaxRequest($request) ? $view : 'autenticado.layouts.app',
            $dados + ['initialView' => $view])->header('Cache-Control', 'no-store, private');
    }

    public function orcamento(Request $request): \Illuminate\Http\JsonResponse
    {
        [$ator, $owner] = $this->conta($request);
        $dados = $request->validate([
            'classe' => ['required', \Illuminate\Validation\Rule::in(array_keys(\App\Services\Relatorios\DossieJudicial::CLASSES))],
            'documento' => ['required', 'string', 'max:24'], 'nome' => ['required', 'string', 'min:3', 'max:200'],
            'ufs' => ['required', 'array', 'min:1', 'max:27'],
            'ufs.*' => ['required', 'distinct', \Illuminate\Validation\Rule::in(\App\Services\Relatorios\ComposicaoEssencial::UFS)],
            'esferas' => ['required', 'array', 'min:1', 'max:4'],
            'esferas.*' => ['required', 'distinct', \Illuminate\Validation\Rule::in(array_keys(\App\Services\Relatorios\DossieJudicial::ESFERAS))],
            'excluir' => ['nullable', 'array', 'max:150'], 'excluir.*' => ['string', 'max:100'],
            'finalidade' => ['required', 'string', 'min:10', 'max:1000'],
            'nascimento_iso' => ['nullable', 'date_format:Y-m-d', 'before:today', 'after:1900-01-01'],
            'nome_mae' => ['nullable', 'string', 'max:200'], 'nome_pai' => ['nullable', 'string', 'max:200'],
            'rg' => ['nullable', 'regex:/^[0-9]{1,20}$/'], 'rg_digito' => ['nullable', 'regex:/^[0-9]{1,2}$/'],
            'cin_expedicao' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'], 'genero' => ['nullable', 'in:M,F'],
            'municipio' => ['nullable', 'string', 'max:100'],
        ]);
        $dados['documento'] = \App\Support\Documento::normalizar($dados['documento']);
        if (! \App\Support\Documento::valido($dados['documento'])) {
            throw \Illuminate\Validation\ValidationException::withMessages(['documento' => 'Informe um CPF ou CNPJ válido.']);
        }
        sort($dados['ufs']);
        sort($dados['esferas']);

        return response()->json(['success' => true, 'orcamento' => app(\App\Services\Relatorios\PedidoDossieJudicial::class)->orcar($owner, $ator, $dados)])->header('Cache-Control', 'no-store, private');
    }

    public function store(Request $request): \Illuminate\Http\JsonResponse
    {
        [$ator, $owner] = $this->conta($request);
        $dados = $request->validate(['orcamento_id' => ['required', 'uuid'], 'aceite' => ['required', 'accepted']]);
        $pedido = app(\App\Services\Relatorios\PedidoDossieJudicial::class)->contratar($owner, $ator, $dados['orcamento_id']);

        return response()->json(['success' => true, 'pedido' => $this->pedidoParaTela($pedido)]);
    }

    public function show(Request $request, int $id): \Illuminate\Http\JsonResponse
    {
        [, $owner] = $this->conta($request);
        $pedido = \App\Models\RelatorioPedido::where('user_id', $owner->id)->findOrFail($id);
        abort_unless(\App\Services\Relatorios\DossieJudicial::ehJudicial($pedido), 404);

        return response()->json(['success' => true, 'pedido' => $this->pedidoParaTela($pedido)])->header('Cache-Control', 'no-store, private');
    }

    private function pedidoParaTela(\App\Models\RelatorioPedido $pedido): array
    {
        return app(\App\Services\Relatorios\RelatorioPedidoService::class)->paraTela($pedido) + [
            'judicial' => data_get($pedido->composicao, 'judicial'),
            'lotes' => array_map(fn ($id) => ['id' => $id, 'url' => '/app/consulta/lote/'.$id], $pedido->todosLotes()),
        ];
    }

    private function conta(Request $request): array
    {
        $contexto = app()->bound(AccountContext::class) ? app(AccountContext::class) : null;
        $ator = $contexto?->actor() ?? $request->user();
        abort_unless($ator?->is_admin, 403);

        return [$ator, $contexto?->owner() ?? $request->user()];
    }
}
