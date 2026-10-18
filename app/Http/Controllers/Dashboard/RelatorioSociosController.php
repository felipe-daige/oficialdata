<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\RelatorioPedido;
use App\Models\User;
use App\Services\Relatorios\AprofundamentoSocios;
use App\Services\Relatorios\RelatorioPedidoService;
use App\Support\AccountContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class RelatorioSociosController extends Controller
{
    public function __construct(private AprofundamentoSocios $socios, private RelatorioPedidoService $pedidos) {}

    public function index(int $id): JsonResponse
    {
        return response()->json(['success' => true] + $this->socios->listar($this->origem($id), $this->owner()));
    }

    public function buscar(Request $request, int $id): JsonResponse
    {
        $origem = $this->origem($id);
        $dados = $request->validate(['socio' => 'required|string|size:64', 'idempotencia' => 'required|uuid',
            'finalidade' => 'required|string|min:'.(int) config('advocacia.sensivel.finalidade_min', 10).'|max:2000',
            'preco_confirmado' => 'required|numeric|min:0']);

        return response()->json($this->socios->buscar($origem, $this->owner(), $this->ator(), $dados));
    }

    public function orcamento(Request $request, int $id): JsonResponse
    {
        $origem = $this->origem($id);
        $dados = $request->validate($this->regras());

        return response()->json(['success' => true] + $this->socios->orcar($origem, $this->owner(), $this->ator(), $dados));
    }

    public function store(Request $request, int $id): JsonResponse
    {
        $origem = $this->origem($id);
        $dados = $request->validate($this->regras() + ['preco_confirmado' => 'required|numeric|min:0']);
        try {
            $pedido = $this->socios->contratar($origem, $this->owner(), $this->ator(), $dados);
        } catch (\RuntimeException $e) {
            return response()->json(['success' => false, 'error' => $e->getMessage() === 'saldo_insuficiente'
                ? 'Saldo insuficiente. Recarregue antes de gerar o anexo.' : $e->getMessage()], 422);
        }

        return response()->json(['success' => true, 'pedido' => $this->pedidos->paraTela($pedido)]);
    }

    private function regras(): array
    {
        return ['token_selecao' => 'required|string|size:64', 'documento' => 'required|string|max:20', 'identidade_confirmada' => 'required|accepted'];
    }

    private function origem(int $id): RelatorioPedido
    {
        abort_unless(RelatorioPedidoService::liberadoPara($this->ator()) && RelatorioPedidoService::bensLiberado($this->ator()), 403);

        return RelatorioPedido::where('user_id', $this->owner()->id)->findOrFail($id);
    }

    private function owner(): User
    {
        return app()->bound(AccountContext::class) ? app(AccountContext::class)->owner() : auth()->user()->accountOwner();
    }

    private function ator(): User
    {
        return app()->bound(AccountContext::class) ? app(AccountContext::class)->actor() : auth()->user();
    }
}
