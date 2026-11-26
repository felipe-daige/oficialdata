<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Concerns\RespondeAjax;
use App\Http\Controllers\Controller;
use App\Models\CertidaoPedido;
use App\Services\Consultas\Cartorio\OrcamentoCadeiaDominial;
use App\Services\Consultas\Fontes\Advocacia\RegistradoresCadeiaDominialFonte as Fonte;
use App\Support\AccountContext;
use Illuminate\Http\Request;

/** Tela da cadeia dominial (BETA): pedido grátis, orçamento do cartório, aprovar ou cancelar. */
class CadeiaDominialController extends Controller
{
    use RespondeAjax;

    public function __construct(private OrcamentoCadeiaDominial $orcamento) {}

    public function index(Request $request)
    {
        abort_unless(Fonte::habilitada(), 404);
        $dono = $request->user()->accountOwner();
        $data = [
            'pedidos' => CertidaoPedido::where('user_id', $dono->id)->where('tipo', Fonte::CHAVE)->latest('id')->paginate(30),
            'podeAgir' => $this->podeAgir(),
        ];
        $view = 'autenticado.consulta.cadeia-dominial';

        return $this->isAjaxRequest($request) ? view($view, $data)
            : view('autenticado.layouts.app', ['initialView' => $view] + $data);
    }

    public function solicitar(Request $request)
    {
        abort_unless(Fonte::habilitada() && $this->podeAgir(), 403, 'Seu acesso não permite pedir certidões nesta conta.');
        $dados = $request->validate([
            'imovel_uf' => ['required', 'string', 'size:2'],
            'imovel_municipio' => ['required', 'string', 'max:120'],
            'imovel_cartorio' => ['required', 'integer', 'min:1', 'max:99'],
            'imovel_matricula' => ['required', 'string', 'max:20'],
            'imovel_finalidade' => ['required', 'integer', 'in:1,2,3'],
        ]);
        $this->orcamento->solicitar($request->user()->accountOwner(), $dados, 'web');
        $aviso = 'Pedido enviado ao cartório. Nada foi cobrado; avisamos quando o valor chegar.';

        // O modal "Consultar matrícula" (etapa de alvos) pede por AJAX e leva o usuário a esta
        // tela, onde o orçamento é aprovado; o aviso vai na sessão para a navegação seguinte.
        if ($request->expectsJson()) {
            $request->session()->flash('status', $aviso);

            return response()->json(['success' => true, 'redirect_url' => route('app.consulta.cadeia-dominial')]);
        }

        return to_route('app.consulta.cadeia-dominial')->with('status', $aviso);
    }

    public function aprovar(Request $request, CertidaoPedido $pedido)
    {
        $this->proprio($request, $pedido);
        $dados = $request->validate(['versao' => ['required', 'uuid'], 'aceite' => ['accepted']]);
        $this->orcamento->aprovar($pedido, $request->user()->accountOwner(), $dados['versao']);

        return to_route('app.consulta.cadeia-dominial')->with('status', 'Orçamento aprovado e saldo debitado uma única vez. Agora pagamos o cartório.');
    }

    public function cancelar(Request $request, CertidaoPedido $pedido)
    {
        $this->proprio($request, $pedido);
        $this->orcamento->cancelar($pedido, $request->user()->accountOwner());

        return to_route('app.consulta.cadeia-dominial')->with('status', 'Pedido cancelado, sem cobrança.');
    }

    private function proprio(Request $request, CertidaoPedido $pedido): void
    {
        abort_unless($pedido->tipo === Fonte::CHAVE && $pedido->user_id === $request->user()->accountOwner()->id, 404);
        abort_unless($this->podeAgir(), 403);
    }

    /** Membro só de leitura, ou sem o módulo de consultas, vê mas não pede nem aprova. */
    private function podeAgir(): bool
    {
        if (! app()->bound(AccountContext::class)) {
            return true;
        }
        $c = app(AccountContext::class);

        return $c->isOwner() || ($c->permits('consultas') && ! $c->isReadOnly());
    }
}
