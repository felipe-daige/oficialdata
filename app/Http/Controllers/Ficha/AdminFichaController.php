<?php

namespace App\Http\Controllers\Ficha;

use App\Http\Controllers\Controller;
use App\Models\FichaPedido;
use App\Services\Ficha\AdminPedidosFicha;
use App\Services\Ficha\PedidoFichaService;
use App\Support\Ficha\MarcaFicha;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

class AdminFichaController extends Controller
{
    public function __construct(private AdminPedidosFicha $pedidos) {}

    public function hoje(): Response
    {
        $dados = $this->pedidos->hoje();

        return $this->tela('hoje', 'Hoje', $dados + ['totalFila' => $dados['fila']->total()]);
    }

    public function pedidos(Request $request): Response
    {
        return $this->tela('pedidos', 'Pedidos', $this->pedidos->listar($request->query()));
    }

    public function pedido(string $pedido): Response
    {
        $pedido = $this->encontrarPedido($pedido);

        return $this->tela('pedido', 'Pedido #'.$pedido->id, $this->pedidos->detalhe($pedido) + [
            'pdf' => $this->caminhoPdf($pedido),
            'retencao' => in_array($pedido->status, [FichaPedido::ATENCAO, FichaPedido::PRONTO, FichaPedido::EXPIRADO], true)
                && $pedido->created_at?->lt(now()->subMonthsNoOverflow(PedidoFichaService::MESES_DADOS)),
        ], 'pedidos');
    }

    public function pdf(string $pedido): Response
    {
        $pedido = $this->encontrarPedido($pedido);
        $caminho = $this->caminhoPdf($pedido);
        abort_if($caminho === null, 404);

        return Storage::disk('local')->download($caminho, 'ficha-do-imovel-'.$pedido->id.'.pdf', ['Content-Type' => 'application/pdf']);
    }

    public function agir(Request $request, string $pedido, string $acao): RedirectResponse
    {
        $pedido = $this->encontrarPedido($pedido);
        $dados = $request->validate(match ($acao) {
            'devolver' => [
                'motivo' => 'required|string|max:1000',
                'valor' => 'required|numeric|decimal:0,2|min:0.01',
                'devolvido_esperado' => 'nullable|numeric|decimal:0,2|min:0',
            ],
            'nota' => ['motivo' => 'required|string|max:1000'],
            'resolver' => ['motivo' => 'nullable|string|max:1000'],
            default => [],
        }, [
            'motivo.required' => 'Preencha o motivo ou a nota.',
            'motivo.max' => 'Use até 1.000 caracteres.',
            'valor.required' => 'Informe quanto deseja devolver agora.',
            'valor.numeric' => 'Informe um valor em reais.',
            'valor.decimal' => 'Informe o valor com até duas casas decimais.',
            'valor.min' => 'O valor mínimo é R$ 0,01.',
        ]);

        return redirect()->route('ficha.admin.pedido', $pedido)
            ->with('status', $this->pedidos->agir($request->user(), $pedido, $acao, $dados));
    }

    private function encontrarPedido(string $pedido): FichaPedido
    {
        $id = filter_var($pedido, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        abort_if($id === false, 404);

        return FichaPedido::findOrFail($id);
    }

    private function caminhoPdf(FichaPedido $pedido): ?string
    {
        if ($pedido->status !== FichaPedido::PRONTO || $pedido->pdfExpiraEm()?->isPast()) {
            return null;
        }

        $caminho = $pedido->pdf();

        return $caminho && Storage::disk('local')->exists($caminho) ? $caminho : null;
    }

    private function tela(string $view, string $titulo, array $dados, ?string $aba = null): Response
    {
        return response()->view('ficha.admin.'.$view, $dados + [
            'titulo' => $titulo.' | Admin da '.MarcaFicha::NOME,
            'descricao' => 'Área administrativa da Ficha do Imóvel.',
            'canonical' => url()->current(),
            'privado' => true,
            'adminAba' => $aba ?? $view,
            'totalFila' => $dados['totalFila'] ?? $this->pedidos->fila()->count(),
        ]);
    }
}
