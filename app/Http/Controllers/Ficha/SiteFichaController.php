<?php

namespace App\Http\Controllers\Ficha;

use App\Http\Controllers\Controller;
use App\Services\Ficha\AssinaturaFicha;
use App\Services\Ficha\Motor\MotorRelatorios;
use App\Services\Ficha\PedidoFichaService;
use App\Support\Ficha\CoberturaFicha;
use App\Support\Ficha\DocumentosFicha;
use App\Support\Ficha\DocumentosFichaPagina;
use App\Support\Ficha\MarcaFicha;
use App\Support\Ficha\PaginaFicha;
use App\Support\Ficha\PrecosVitrine;
use App\Support\Ficha\ProdutosFicha;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Páginas públicas da Ficha do Imóvel: início, um produto e as certidões avulsas. */
class SiteFichaController extends Controller
{
    private const UFS = ['AC' => 'Acre', 'AL' => 'Alagoas', 'AP' => 'Amapá', 'AM' => 'Amazonas', 'BA' => 'Bahia', 'CE' => 'Ceará',
        'DF' => 'Distrito Federal', 'ES' => 'Espírito Santo', 'GO' => 'Goiás', 'MA' => 'Maranhão', 'MT' => 'Mato Grosso',
        'MS' => 'Mato Grosso do Sul', 'MG' => 'Minas Gerais', 'PA' => 'Pará', 'PB' => 'Paraíba', 'PR' => 'Paraná', 'PE' => 'Pernambuco',
        'PI' => 'Piauí', 'RJ' => 'Rio de Janeiro', 'RN' => 'Rio Grande do Norte', 'RS' => 'Rio Grande do Sul', 'RO' => 'Rondônia',
        'RR' => 'Roraima', 'SC' => 'Santa Catarina', 'SP' => 'São Paulo', 'SE' => 'Sergipe', 'TO' => 'Tocantins'];

    public function inicio(Request $request): View|RedirectResponse
    {
        // O campo do topo é um formulário GET: funciona sem JavaScript. Só slug conhecido redireciona.
        $ficha = $request->query('ficha');
        if (is_string($ficha) && ProdutosFicha::buscar($ficha) !== null) {
            $uf = $request->query('uf');
            $pedir = config('app.ficha_compra') && array_key_exists($ficha, PedidoFichaService::PRODUTOS) && ProdutosFicha::buscar($ficha)['disponivel']
                && is_string($uf) && array_key_exists($uf, self::UFS);

            // Com o estado escolhido, vai direto ao pedido; sem ele (ou com a venda desligada), à página.
            return redirect()->to(MarcaFicha::url('/produtos/'.$ficha.($pedir ? '/pedir?uf='.$uf : '')));
        }

        return view('ficha.inicio', [
            'titulo' => MarcaFicha::NOME.': confira o imóvel antes de fechar negócio',
            'descricao' => 'Matrícula explicada, dívidas e processos do vendedor, '.(ProdutosFicha::possoAlugar() ? 'análise do inquilino, ' : '').'IPTU e certidões do imóvel, em português simples.',
            'canonical' => MarcaFicha::url('/'),
            'produtos' => ProdutosFicha::todos(),
            'documentos' => \App\Support\Ficha\DocumentosFicha::todos(),
            'paginas' => PaginaFicha::todas(),
            'precos' => self::precos(),
            'ufs' => self::UFS,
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
            'pagina' => PaginaFicha::de($slug),
            'precos' => $precos = self::precos(),
            'preco' => $preco = $precos[$slug] ?? null,
            // A busca de bens só oferece estado com preço; o kit e o vigia, só estado aceso no mapa; os outros, os 27.
            'ufs' => match (true) {
                $slug === 'imoveis-da-pessoa' && ($preco['ufs'] ?? []) !== [] => array_intersect_key(self::UFS, $preco['ufs']),
                $slug === 'kit-da-escritura' => array_intersect_key(self::UFS, array_filter(
                    (array) (app(MotorRelatorios::class)->opcoes()['escritura_ufs'] ?? []), fn ($u) => (bool) ($u['acesa'] ?? false))),
                // Vigia: só estado aceso no mapa do vigia (matrícula, processos do TJ e protestos).
                $slug === 'vigia-ate-a-escritura' => array_intersect_key(self::UFS, array_filter(
                    (array) (app(MotorRelatorios::class)->opcoes()['vigia_ufs'] ?? []), fn ($u) => (bool) ($u['acesa'] ?? false))),
                default => self::UFS,
            },
            'outros' => array_values(array_filter(ProdutosFicha::todos(), fn (array $p) => $p['slug'] !== $slug)),
        ]);
    }

    /** @return array<string, array{base: float, ufs: array<string, array{taxa: float, busca: float}>}> vazio com a venda desligada */
    private static function precos(): array
    {
        return config('app.ficha_compra') ? PrecosVitrine::todos() : [];
    }

    /** Página de uma consulta avulsa: o que vem, para que serve, onde atende. O pedido segue em `/documentos/{slug}/pedir`. */
    public function documento(string $documento): View
    {
        $doc = DocumentosFicha::buscar($documento);
        abort_if($doc === null || ! $doc['disponivel'], 404);
        $pagina = DocumentosFichaPagina::de($documento);
        $ficha = $pagina['ficha'] !== null ? ProdutosFicha::buscar($pagina['ficha']) : null;

        return view('ficha.documento', [
            'titulo' => $doc['nome'].' | '.MarcaFicha::NOME,
            'descricao' => $doc['descricao'],
            'canonical' => MarcaFicha::url('/documentos/'.$documento),
            'doc' => $doc,
            'pagina' => $pagina,
            'cobertura' => CoberturaFicha::de($documento),
            // A faixa da ficha relacionada só aparece se ela puder ser pedida por quem olha.
            'ficha' => $ficha !== null && $ficha['disponivel'] ? $ficha : null,
            'venda' => (bool) config('app.ficha_compra'),
        ]);
    }

    public function certidoes(): View
    {
        return view('ficha.certidoes', [
            'titulo' => 'Documentos avulsos | '.MarcaFicha::NOME,
            'descricao' => 'Matrícula, certidão de inteiro teor e pesquisa prévia de imóveis, pedidas pela internet.',
            'canonical' => MarcaFicha::url('/certidoes'),
            'documentos' => \App\Support\Ficha\DocumentosFicha::todos(),
            // Com a venda desligada nenhum link leva a pedir (como nas fichas).
            'venda' => (bool) config('app.ficha_compra'),
        ]);
    }
}
