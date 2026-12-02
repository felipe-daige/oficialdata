<?php

namespace App\Http\Controllers\Ficha;

use App\Http\Controllers\Controller;
use App\Models\FichaPedido;
use App\Services\Consultas\Fontes\Advocacia\CndImovelMunicipalFonte;
use App\Services\Ficha\PedidoFichaService;
use App\Services\Relatorios\ComposicaoEssencial;
use App\Support\Ficha\MarcaFicha;
use App\Support\Ficha\ProdutosFicha;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

/** Compra avulsa sem login. Quem tem o token do pedido vê o pedido: não há sessão nem conta na tela. */
class CompraFichaController extends Controller
{
    public function __construct(private PedidoFichaService $pedidos) {}

    public function formulario(string $produto): Response
    {
        $this->exigirCompra();
        $item = $this->produto($produto);

        $bens = PedidoFichaService::PRODUTOS[$produto] === 'bens';
        $precosUf = $bens ? app(\App\Services\Relatorios\ComposicaoBens::class)->precosPorUf(new \App\Models\User) : [];

        return $this->semCache(response()->view($bens ? 'ficha.pedir-bens' : 'ficha.pedir', [
            'precosUf' => $precosUf,
            'finalidadeMin' => (int) config('advocacia.sensivel.finalidade_min', 10),
            'titulo' => 'Pedir: '.$item['nome'].' | '.MarcaFicha::NOME,
            'descricao' => 'Informe o imóvel e o vendedor, veja o preço e pague no Pix.',
            'canonical' => MarcaFicha::url('/produtos/'.$produto),
            'privado' => true,
            'produto' => $item,
            'rotuloPessoa' => PedidoFichaService::PRODUTOS[$produto] === 'anunciar' ? 'Quem é o dono' : 'Quem está vendendo',
            'ufs' => ComposicaoEssencial::UFS,
            'cidadesIptu' => CndImovelMunicipalFonte::opcoesPrefeitura(),
        ]));
    }

    public function cotar(Request $request, string $produto): JsonResponse
    {
        $this->exigirCompra();
        $this->produto($produto);
        $dados = $this->validar($request, false, $produto);
        // Cada cotação nova consulta o RI Digital pelo mesmo IP de saída dos clientes pagantes.
        if (! RateLimiter::attempt('ficha-cotar-global', (int) config('app.ficha_teto_cotacoes_minuto', 60), fn () => true, 60)) {
            return response()->json(['erro' => 'Muitas consultas agora. Tente de novo em um minuto.'], 429);
        }

        try {
            $preco = $this->pedidos->cotar($dados, $produto);
        } catch (RuntimeException $e) {
            return response()->json(['erro' => $e->getMessage()], 422);
        }

        return response()->json(['nosso' => $this->brl($preco['nosso']), 'cartorio' => $this->brl($preco['emolumento']), 'total' => $this->brl($preco['total'])]);
    }

    public function pagar(Request $request, string $produto): JsonResponse
    {
        $this->exigirCompra();
        $this->produto($produto);
        $dados = $this->validar($request, true, $produto);

        try {
            $pedido = $this->pedidos->criar($dados, $request->ip(), $request->userAgent(), $produto);
        } catch (RuntimeException $e) {
            return response()->json(['erro' => $e->getMessage()], 422);
        }

        return response()->json(['url' => MarcaFicha::url('/pedidos/'.$pedido->token)]);
    }

    public function pedido(string $token): Response
    {
        $pedido = $this->achar($token);

        return $this->semCache(response()->view('ficha.pedido', [
            'titulo' => 'Seu pedido | '.MarcaFicha::NOME,
            'descricao' => 'Acompanhe o seu pedido.',
            'canonical' => MarcaFicha::url('/'),
            'privado' => true,
            'pedido' => $pedido,
            'pix' => $pedido->status === FichaPedido::AGUARDANDO_PAGAMENTO ? (array) data_get($pedido->pagamento?->payload, 'pix', []) : [],
        ]));
    }

    public function situacao(string $token): Response
    {
        return $this->semCache(response()->json(['status' => $this->achar($token)->status]));
    }

    public function documento(string $token): Response
    {
        $pedido = $this->achar($token);
        $caminho = (string) $pedido->relatorio?->arquivo_path;
        abort_unless($pedido->status === FichaPedido::PRONTO && $caminho !== '' && Storage::disk('local')->exists($caminho), 404);

        return $this->semCache(Storage::disk('local')->response($caminho, 'ficha-do-imovel-'.$pedido->id.'.pdf', ['Content-Type' => 'application/pdf'], 'attachment'));
    }

    /** @return array<string, mixed> o produto, se ele se vende pela Ficha; senão 404 */
    private function produto(string $slug): array
    {
        abort_unless(array_key_exists($slug, PedidoFichaService::PRODUTOS), 404);

        return ProdutosFicha::buscar($slug) ?? abort(404);
    }

    private function exigirCompra(): void
    {
        abort_unless((bool) config('app.ficha_compra'), 404);
    }

    private function achar(string $token): FichaPedido
    {
        return FichaPedido::with(['pagamento', 'relatorio'])->where('token', $token)->firstOrFail();
    }

    /** O token é a chave do pedido: não fica em cache nem segue no Referer dos links do rodapé. */
    private function semCache(Response $resposta): Response
    {
        $resposta->headers->set('Cache-Control', 'no-store, private');
        $resposta->headers->set('Referrer-Policy', 'no-referrer');

        return $resposta;
    }

    private function brl(float $valor): string
    {
        return 'R$ '.number_format($valor, 2, ',', '.');
    }

    /** @return array<string, mixed> */
    private function validar(Request $request, bool $comprador, string $produto): array
    {
        $comum = $comprador ? [
            'comprador.nome' => 'required|string|min:3|max:120',
            'comprador.email' => 'required|email:rfc|max:190',
            'comprador.documento' => 'required|string|max:20',
            'comprador.telefone' => 'nullable|string|max:20',
            'aceite_termos' => 'accepted',
        ] : [];
        if (PedidoFichaService::PRODUTOS[$produto] === 'bens') {
            $min = (int) config('advocacia.sensivel.finalidade_min', 10);

            return $request->validate([
                'pessoa.documento' => 'required|string|max:20',
                'pessoa.nome' => 'required|string|min:3|max:200',
                'pessoa.finalidade' => "required|string|min:{$min}|max:500",
                'ufs' => 'required|array|min:1|max:27',
                'ufs.*' => ['required', Rule::in(ComposicaoEssencial::UFS)],
            ] + $comum, [
                'required' => 'Preencha todos os campos obrigatórios.',
                'ufs.required' => 'Escolha pelo menos um estado.',
                'pessoa.finalidade.min' => "Conte em pelo menos {$min} letras para que você vai usar a busca.",
                'comprador.email.email' => 'Confira o seu e-mail.',
                'aceite_termos.accepted' => 'Aceite os termos de uso para continuar.',
            ]);
        }

        return $request->validate([
            'imovel.matricula' => 'required|string|max:30',
            'imovel.cartorio' => 'required|string|max:10',
            'imovel.municipio' => 'required|string|max:100',
            'imovel.uf' => ['required', Rule::in(ComposicaoEssencial::UFS)],
            'iptu_prefeitura' => ['nullable', 'string', 'max:60', 'required_with:iptu_inscricao', Rule::in(array_column(CndImovelMunicipalFonte::opcoesPrefeitura(), 'valor'))],
            'iptu_inscricao' => 'nullable|string|max:40|required_with:iptu_prefeitura',
            'vendedor.documento' => 'required|string|max:20',
            'vendedor.nome' => 'required|string|min:3|max:200',
            // O R2 para e pede a data quando a Receita não a confirma, e o comprador sem login não tem
            // onde responder: para pessoa física ela vem no pedido.
            'vendedor.nascimento' => ['nullable', 'date_format:Y-m-d', 'before:today',
                Rule::requiredIf(fn () => strlen((string) preg_replace('/\D/', '', (string) $request->input('vendedor.documento'))) === 11)],
        ] + ($comprador ? [
            'comprador.nome' => 'required|string|min:3|max:120',
            'comprador.email' => 'required|email:rfc|max:190',
            'comprador.documento' => 'required|string|max:20',
            'comprador.telefone' => 'nullable|string|max:20',
            'aceite_termos' => 'accepted',
            'aceite_interesse' => 'accepted',
        ] : []), [
            'required' => 'Preencha todos os campos obrigatórios.',
            'comprador.email.email' => 'Confira o seu e-mail.',
            'imovel.uf.in' => 'Escolha o estado do imóvel.',
            'vendedor.nascimento.required' => 'Informe a data de nascimento do vendedor.',
            'required_with' => 'Para o IPTU, informe a cidade e a inscrição do carnê.',
            'aceite_termos.accepted' => 'Aceite os termos de uso para continuar.',
            'aceite_interesse.accepted' => 'Confirme o interesse na compra deste imóvel.',
        ]);
    }
}
