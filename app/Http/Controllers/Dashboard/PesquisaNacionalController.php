<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Concerns\RespondeAjax;
use App\Http\Controllers\Controller;
use App\Models\CertidaoPedido;
use App\Services\Consultas\Cartorio\PesquisaNacional as N;
use App\Support\AccountContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Tela da pesquisa prévia nacional (F4): estados com o valor de cada um, total antes do clique, débito
 * discriminado e o andamento de cada estado. 404 com o portão fechado.
 */
class PesquisaNacionalController extends Controller
{
    use RespondeAjax;

    public function __construct(private N $pedidos) {}

    public function index(Request $request)
    {
        $this->portao($request);
        $dono = $request->user()->accountOwner();
        $data = [
            'precos' => $this->pedidos->precos($dono),
            'pedidos' => CertidaoPedido::where('user_id', $dono->id)->where('tipo', N::TIPO)->latest('id')->paginate(20),
            'podeAgir' => $this->podeAgir(),
        ];
        $view = 'autenticado.consulta.pesquisa-nacional';

        return $this->isAjaxRequest($request) ? view($view, $data)
            : view('autenticado.layouts.app', ['initialView' => $view] + $data);
    }

    public function confirmar(Request $request): JsonResponse
    {
        $this->portao($request);
        abort_unless($this->podeAgir(), 403, 'Seu acesso não permite pedir pesquisas nesta conta.');
        $dados = $request->validate([
            'documento' => ['required', 'string', 'max:20'],
            'nome' => ['nullable', 'string', 'max:150'],
            'ufs' => ['required', 'array', 'min:1', 'max:27'],
            'ufs.*' => ['string', 'size:2'],
            'versao' => ['required', 'string', 'size:40'],
            'chave' => ['required', 'uuid'],
            'aceite' => ['accepted'],
        ]);
        $p = $this->pedidos->confirmar($request->user(), $dados);
        $request->session()->flash('status', 'Pedido #'.$p->id.' confirmado. Cada estado é pesquisado à parte e o valor de quem não puder ser pesquisado volta ao seu saldo.');

        return response()->json(['redirect_url' => route('app.consulta.pesquisa-nacional')]);
    }

    private function portao(Request $request): void
    {
        abort_unless(N::habilitadaPara($request->user()), 404);
    }

    /** Membro só de leitura, ou sem o módulo de consultas, vê mas não pede. */
    private function podeAgir(): bool
    {
        if (! app()->bound(AccountContext::class)) {
            return true;
        }
        $c = app(AccountContext::class);

        return $c->isOwner() || ($c->permits('consultas') && ! $c->isReadOnly());
    }
}
