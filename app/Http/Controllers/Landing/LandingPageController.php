<?php

namespace App\Http\Controllers\Landing;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Dashboard\ClearanceController;
use App\Models\LandingLead;
use App\Models\SubscriptionPlan;
use App\Services\Api\CatalogoApisProprias;
use App\Services\PricingCatalogService;
use App\Services\ValidacaoContabilService;
use App\Support\Landing\HomeAoVivo;
use App\Support\Landing\PaginasPublico;
use App\Support\Landing\ResumoFontesPublicas;
use App\Support\Landing\VerticaisSolucoes;
use App\Support\Marca;
use App\Support\Planos\MatrizPlanos;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;

class LandingPageController extends Controller
{
    /**
     * Tema padrão usado nas páginas públicas.
     */
    protected string $themeClass = 'theme-default';

    public function inicio(Request $request, CatalogoApisProprias $catalogoApis)
    {
        // A home compara preços e cotas reais dos planos ativos; /precos aprofunda as condições.
        $planos = SubscriptionPlan::allActive();
        $catalogo = ResumoFontesPublicas::catalogoComDestaques();

        return $this->renderLanding($request, 'paginas.inicio', [
            'title' => 'OficialData | Investigação de pessoas, empresas e imóveis com dados oficiais',
            'description' => 'Investigue pessoas, empresas, imóveis e veículos: cadastro, bens, processos, protestos e dívidas, com o documento oficial de cada resultado.',
            'canonical' => Marca::url().'/',
            'og_type' => 'website',
            'og_title' => 'Investigue antes de decidir. OficialData',
        ], [
            'verticais' => VerticaisSolucoes::all(),
            'planosLanding' => $planos,
            'apisAbertas' => count($catalogoApis->abertasNaVitrine()),
            'homeAoVivo' => HomeAoVivo::dados($catalogo, $planos),
            'totalFontes' => ResumoFontesPublicas::totalCatalogo(),
            // Busca, contagens e modal da D2 compartilham o catálogo público e seus preços vivos.
            'catalogoFontes' => $catalogo,
            'catalogoFontesPj' => count(ResumoFontesPublicas::catalogoPublico('PJ')),
            'catalogoFontesPf' => count(ResumoFontesPublicas::catalogoPublico('PF')),
        ]);
    }

    public function sobre()
    {
        // Referência institucional acessível também a clientes autenticados.
        return view('landing_page.layouts.public', [
            'initialView' => 'paginas.sobre',
            'themeClass' => $this->themeClass,
            'seo' => [
                'title' => 'Sobre a OficialData: consultas, relatórios e escritório',
                'description' => 'Conheça a OficialData: consultas, investigação, processos, cálculos, relatórios e organização de escritórios. Recursos, disponibilidade, preços e contato.',
                'canonical' => Marca::url('/sobre'),
            ],
            'verticais' => VerticaisSolucoes::all(),
        ]);
    }

    /**
     * Vitrine do cartório (`/solucoes/imoveis`), a única página de ferramenta que segue no ar desde 10/12/2026;
     * as outras sete viraram 301 em `routes/web.php`.
     */
    public function ferramenta(Request $request, string $ferramenta)
    {
        $produto = \App\Support\Landing\FerramentasPublicas::all()[$ferramenta] ?? abort(404);

        return $this->renderLanding($request, 'solucoes.imoveis', [
            'title' => 'Matrícula, certidões e registro de imóveis online | OficialData',
            'description' => $produto['resumo'],
            'canonical' => Marca::url('/solucoes/imoveis'),
        ], [
            'produto' => $produto,
            'slug' => $ferramenta,
            'secoes' => \App\Support\Landing\ImoveisPublicos::secoes(),
            'catalogoFontes' => ResumoFontesPublicas::catalogoPublico(),
            'catalogoFontesPj' => count(ResumoFontesPublicas::catalogoPublico('PJ')),
            'catalogoFontesPf' => count(ResumoFontesPublicas::catalogoPublico('PF')),
        ]);
    }

    /**
     * Página por público (`/advocacia`, `/imobiliarias`, `/credito-e-cobranca`, `/empresas`): o mesmo
     * molde da home, com o texto de `PaginasPublico` e os números do catálogo público de hoje.
     */
    public function publico(Request $request, string $publico)
    {
        $catalogoPublico = ResumoFontesPublicas::catalogoPublico();
        $pagina = PaginasPublico::dados($publico, $catalogoPublico);
        $planos = SubscriptionPlan::allActive();
        $catalogo = ResumoFontesPublicas::catalogoComDestaques();

        return $this->renderLanding($request, 'paginas.publico', [
            'title' => $pagina['seo_title'],
            'description' => $pagina['seo_description'],
            'canonical' => Marca::url('/'.$publico),
            'og_type' => 'website',
            'og_title' => $pagina['og_title'],
        ], [
            'pagina' => $pagina,
            'homeAoVivo' => HomeAoVivo::dados($catalogo, $planos),
            'catalogoFontes' => $catalogo,
            'catalogoFontesPj' => count(ResumoFontesPublicas::catalogoPublico('PJ')),
            'catalogoFontesPf' => count(ResumoFontesPublicas::catalogoPublico('PF')),
        ]);
    }

    /**
     * Página pública de uma vertical (`/solucoes/contadores`; advogados e imobiliárias viraram páginas por público).
     *
     * O slug já chega restrito pela rota (`whereIn` sobre `VerticaisSolucoes::SLUGS`), então o
     * 404 aqui cobre só o caso de a constante e o catálogo divergirem.
     */
    public function solucaoVertical(Request $request, string $vertical)
    {
        $meta = VerticaisSolucoes::find($vertical);

        if ($meta === null) {
            abort(404);
        }

        return $this->renderLanding($request, 'solucoes.'.$vertical, [
            'title' => $meta['seo_title'],
            'description' => $meta['seo_description'],
            'canonical' => Marca::url().'/solucoes/'.$vertical,
            'og_type' => 'website',
            'og_title' => $meta['og_title'],
        ], [
            'vertical' => $meta,
            'fontesPorGrupo' => ResumoFontesPublicas::porGrupo(),
            'totalFontes' => ResumoFontesPublicas::totalCatalogo(),
        ]);
    }

    public function precos(Request $request, PricingCatalogService $pricingCatalogService)
    {
        $planos = SubscriptionPlan::allActive();

        return $this->renderLanding($request, 'paginas.precos', [
            'title' => 'Preços | OficialData | Assinaturas, consultas e saldo em reais',
            'description' => 'Entenda assinaturas, recursos recorrentes e consultas por uso na OficialData. Comece com saldo grátis, sem cartão.',
            'canonical' => Marca::url().'/precos',
            'og_type' => 'website',
            'og_title' => 'Planos e preços transparentes | OficialData',
        ], [
            'pricingData' => $pricingCatalogService->getLandingPricingData(),
            'subscriptionPlans' => $planos,
            // A MESMA matriz de /app/planos. Sem código de plano atual: visitante não tem
            // assinatura para comparar.
            'matrizColunas' => MatrizPlanos::colunas($planos),
            // A matriz comparativa é da escada jurídica; os investigativos ficam só nos cards (2026-10-14).
            'matrizJuridica' => MatrizPlanos::daCategoria(MatrizPlanos::colunas($planos), 'juridico'),
            'matrizGrupos' => MatrizPlanos::grupos(),
            'matrizInclusoEmTodos' => MatrizPlanos::inclusoEmTodos(),
            'clearancePricing' => [
                'batch_basic' => (ValidacaoContabilService::custoUnitarioPorTier('basico')),
                'search' => (ClearanceController::CLEARANCE_NFE_AVULSA_CUSTO),
                'search_enabled' => (bool) config('clearance.busca_avulsa.habilitada'),
                'full_enabled' => (bool) config('clearance.full.habilitado'),
            ],
        ]);
    }

    /**
     * Captura lead enviado pelo formulário inline do banner #contato da LP.
     * Salva o e-mail e redireciona para /cadastro com o campo pré-preenchido.
     */
    public function capturarLead(Request $request)
    {
        $validated = $request->validate([
            'email' => ['required', 'email', 'max:255'],
        ]);

        $email = mb_strtolower(trim($validated['email']));

        $rateKey = 'landing-lead:'.$request->ip();
        if (RateLimiter::tooManyAttempts($rateKey, 5)) {
            return back()
                ->withErrors(['email' => 'Muitas tentativas. Tente novamente em alguns instantes.'])
                ->withInput();
        }
        RateLimiter::hit($rateKey, 60);

        LandingLead::create([
            'email' => $email,
            'origem' => $request->input('origem', 'banner_contato'),
            'user_agent' => mb_substr((string) $request->userAgent(), 0, 500),
            'ip' => $request->ip(),
        ]);

        return redirect()->route('signup', ['email' => $email]);
    }

    /**
     * Renderiza uma view da landing page aplicando o tema padrão e redirecionando
     * usuários autenticados para o dashboard.
     */
    private function renderLanding(Request $request, string $viewName, array $seo = [], array $viewData = [])
    {
        $fullViewName = "landing_page.$viewName";

        if (! view()->exists($fullViewName)) {
            abort(404);
        }

        if (Auth::check()) {
            if ($request->ajax()) {
                return response()->json([
                    'success' => true,
                    'message' => 'Você já está logado',
                    'redirect' => '/app/dashboard',
                ]);
            }

            return redirect('/app/dashboard');
        }

        if ($request->ajax()) {
            return view($fullViewName, $viewData);
        }

        return view('landing_page.layouts.public', array_merge([
            'initialView' => $viewName,
            'themeClass' => $this->themeClass,
            'seo' => $seo,
        ], $viewData));
    }
}
