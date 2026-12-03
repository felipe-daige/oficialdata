<?php

namespace App\Http\Controllers\Ficha;

use App\Http\Controllers\Controller;
use App\Services\Ficha\AssinaturaFicha;
use App\Support\Ficha\MarcaFicha;
use App\Support\Ficha\ProdutosFicha;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Páginas públicas da Ficha do Imóvel: início, um produto e as certidões avulsas. */
class SiteFichaController extends Controller
{
    public function inicio(Request $request): View|RedirectResponse
    {
        // O campo do topo é um formulário GET: funciona sem JavaScript. Só slug conhecido redireciona.
        $ficha = $request->query('ficha');
        if (is_string($ficha) && ProdutosFicha::buscar($ficha) !== null) {
            return redirect()->to(MarcaFicha::url('/produtos/'.$ficha));
        }

        return view('ficha.inicio', [
            'titulo' => MarcaFicha::NOME.': confira o imóvel antes de fechar negócio',
            'descricao' => 'Matrícula explicada, dívidas e processos do vendedor, IPTU e certidões do imóvel, em português simples.',
            'canonical' => MarcaFicha::url('/'),
            'produtos' => ProdutosFicha::todos(),
            'certidoes' => ProdutosFicha::certidoes(),
            // Os planos só aparecem quando dá para assinar: com a venda desligada, /planos não existe.
            'planos' => config('app.ficha_compra') ? app(AssinaturaFicha::class)->planos() : collect(),
        ]);
    }

    public function produto(string $slug): View
    {
        $produto = ProdutosFicha::buscar($slug) ?? abort(404);

        return view('ficha.produto', [
            'titulo' => $produto['nome'].' | '.MarcaFicha::NOME,
            'descricao' => $produto['pergunta'],
            'canonical' => MarcaFicha::url('/produtos/'.$slug),
            'produto' => $produto,
            'outros' => array_values(array_filter(ProdutosFicha::todos(), fn (array $p) => $p['slug'] !== $slug)),
        ]);
    }

    public function certidoes(): View
    {
        return view('ficha.certidoes', [
            'titulo' => 'Documentos avulsos | '.MarcaFicha::NOME,
            'descricao' => 'Matrícula, inteiro teor, lista de donos anteriores e IPTU, pedidos pela internet.',
            'canonical' => MarcaFicha::url('/certidoes'),
            'certidoes' => ProdutosFicha::certidoes(),
        ]);
    }
}
