<?php

namespace App\Http\Controllers\Ficha;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Ficha\AdminClientesFicha;
use App\Services\Ficha\CompradorFicha;
use App\Support\Ficha\PaginaAdminFicha;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AdminClientesFichaController extends Controller
{
    public function __construct(private AdminClientesFicha $clientes, private PaginaAdminFicha $pagina) {}

    public function clientes(Request $request): Response
    {
        return $this->pagina->exibir('clientes', 'Clientes', $this->clientes->listar($request->query()));
    }

    public function cliente(Request $request, string $user): Response
    {
        $cliente = $this->encontrarCliente($user);

        return $this->pagina->exibir('cliente', 'Cliente #'.$cliente->id, $this->clientes->detalhe($cliente, $request->user()), 'clientes');
    }

    public function agir(Request $request, string $user, string $acao): RedirectResponse
    {
        $cliente = $this->encontrarCliente($user);
        $regras = $acao === 'senha' ? [] : ['motivo' => 'required|string|max:1000'];
        if ($acao === 'credito') {
            $regras['valor'] = 'required|numeric|decimal:0,2|min:0.01|max:1000';
        }
        $dados = $request->validate($regras, [
            'motivo.required' => 'Preencha o motivo ou a nota.',
            'motivo.max' => 'Use até 1.000 caracteres.',
            'valor.required' => 'Informe o valor do crédito.',
            'valor.numeric' => 'Informe um valor em reais.',
            'valor.decimal' => 'Informe o valor com até duas casas decimais.',
            'valor.min' => 'O valor mínimo é R$ 0,01.',
            'valor.max' => 'O valor máximo por crédito é R$ 1.000,00.',
        ]);

        $mensagem = $this->clientes->agir($request->user(), $cliente, $acao, $dados);

        return redirect()->route('ficha.admin.cliente', $cliente)->with('status', $mensagem);
    }

    private function encontrarCliente(string $user): User
    {
        $id = filter_var($user, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        abort_if($id === false, 404);

        return User::where('origem_cadastro', CompradorFicha::ORIGEM)->findOrFail($id);
    }
}
