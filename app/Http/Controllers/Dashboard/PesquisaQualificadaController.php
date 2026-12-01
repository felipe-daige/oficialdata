<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Concerns\RespondeAjax;
use App\Http\Controllers\Controller;
use App\Models\CertidaoPedido;
use App\Services\Consultas\Cartorio\CoberturaOnr;
use App\Services\Consultas\Cartorio\PesquisaQualificada as Q;
use App\Support\AccountContext;
use App\Support\Uf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Tela da pesquisa qualificada (F2): cotação ao vivo no ONR (R$ 0), confirmação com débito único e a
 * lista dos pedidos. Responde 404 com o portão fechado. Contrato: docs/provedores/onr/f4-f5-multi-uf-e-qualificada.md.
 */
class PesquisaQualificadaController extends Controller
{
    use RespondeAjax;

    public function __construct(private Q $pedidos) {}

    public function index(Request $request)
    {
        $this->portao($request);
        $data = [
            'pedidos' => CertidaoPedido::where('user_id', $request->user()->accountOwner()->id)->where('tipo', Q::TIPO)
                ->latest('id')->paginate(20),
            'ufs' => collect(array_keys(CoberturaOnr::cartoriosDados()['ufs']))->sort()->values()->all(),
            'podeAgir' => $this->podeAgir(),
        ];
        $view = 'autenticado.consulta.pesquisa-qualificada';

        return $this->isAjaxRequest($request) ? view($view, $data)
            : view('autenticado.layouts.app', ['initialView' => $view] + $data);
    }

    public function cartorios(Request $request, string $uf): JsonResponse
    {
        $this->portao($request);
        $uf = Uf::normalizar($uf);
        abort_unless(Uf::valida($uf), 422, 'UF inválida.');
        $municipios = [];
        foreach (array_keys(CoberturaOnr::cartoriosDaUf($uf)) as $municipio) {
            $cartorios = [];
            foreach (Q::cartoriosDaCidade($uf, (string) $municipio) as $numero => $rotulo) {
                $cartorios[] = ['numero' => $numero, 'rotulo' => $rotulo];
            }
            if ($cartorios !== []) {
                $municipios[] = ['municipio' => (string) $municipio, 'cartorios' => $cartorios];
            }
        }

        return response()->json(['uf' => $uf, 'municipios' => $municipios]);
    }

    public function cotar(Request $request): JsonResponse
    {
        $this->portao($request);
        abort_unless($this->podeAgir(), 403, 'Seu acesso não permite pedir pesquisas nesta conta.');
        $dados = $request->validate([
            'documento' => ['required', 'string', 'max:20'],
            'uf' => ['required', 'string', 'size:2'],
            'municipio' => ['required', 'string', 'max:120'],
            'cartorios' => ['required', 'array', 'min:1', 'max:30'],
            'cartorios.*' => ['integer', 'min:1', 'max:99'],
        ]);
        $p = $this->pedidos->pedirCotacao($request->user(), $dados);

        return response()->json(['pedido_id' => $p->id, 'estado_url' => route('app.consulta.pesquisa-qualificada.estado', $p)]);
    }

    public function estado(Request $request, CertidaoPedido $pedido): JsonResponse
    {
        $this->proprio($request, $pedido);
        $ctx = (array) $pedido->alvo_contexto;
        $cotada = $pedido->estado === Q::COTADA;

        return response()->json(array_filter([
            'estado' => $pedido->estado,
            'rotulo' => Q::rotulo($pedido),
            'erro' => $pedido->estado === CertidaoPedido::FALHOU ? $pedido->erro : null,
            'versao' => $cotada ? ($pedido->correlacao['versao'] ?? null) : null,
            'vencida' => $cotada ? $this->pedidos->vencida($pedido) : null,
            'cartorios' => $ctx['cotacao']['cartorios'] ?? null,
            'preco' => isset($ctx['preco']) ? array_intersect_key($ctx['preco'], array_flip(['emolumento', 'taxa_servico', 'total'])) : null,
            'confirmar_url' => $cotada ? route('app.consulta.pesquisa-qualificada.confirmar', $pedido) : null,
            'cancelar_url' => $cotada ? route('app.consulta.pesquisa-qualificada.cancelar', $pedido) : null,
        ], fn ($v) => $v !== null));
    }

    public function confirmar(Request $request, CertidaoPedido $pedido): JsonResponse
    {
        $this->proprio($request, $pedido);
        abort_unless($this->podeAgir(), 403);
        $dados = $request->validate(['versao' => ['required', 'uuid'], 'aceite' => ['accepted']]);
        $this->pedidos->confirmar($pedido, $request->user(), $dados['versao']);
        $request->session()->flash('status', 'Pedido confirmado e saldo debitado uma única vez. Enviando ao ONR agora.');

        return response()->json(['redirect_url' => route('app.consulta.pesquisa-qualificada')]);
    }

    public function cancelar(Request $request, CertidaoPedido $pedido): JsonResponse
    {
        $this->proprio($request, $pedido);
        abort_unless($this->podeAgir(), 403);
        $this->pedidos->cancelar($pedido);

        return response()->json(['redirect_url' => route('app.consulta.pesquisa-qualificada')]);
    }

    private function portao(Request $request): void
    {
        abort_unless(Q::habilitadaPara($request->user()), 404);
    }

    private function proprio(Request $request, CertidaoPedido $pedido): void
    {
        $this->portao($request);
        abort_unless($pedido->tipo === Q::TIPO && $pedido->user_id === $request->user()->accountOwner()->id, 404);
    }

    /** Membro só de leitura, ou sem o módulo de consultas, vê mas não pede nem confirma. */
    private function podeAgir(): bool
    {
        if (! app()->bound(AccountContext::class)) {
            return true;
        }
        $c = app(AccountContext::class);

        return $c->isOwner() || ($c->permits('consultas') && ! $c->isReadOnly());
    }
}
