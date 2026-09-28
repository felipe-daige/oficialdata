<?php

namespace App\Http\Controllers\Landing;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Dashboard\ClearanceController;
use App\Models\LandingLead;
use App\Models\SubscriptionPlan;
use App\Services\PricingCatalogService;
use App\Services\ValidacaoContabilService;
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

    public function inicio(Request $request, PricingCatalogService $pricingCatalogService)
    {
        // Preço do plano de entrada e da consulta mais barata: a seção "Preço sem armadilha"
        // prometia transparência e entregava "Planos mensais transparentes", que é adjetivo, não
        // preço. Os dois números saem do banco e do catálogo — nada digitado na view.
        $planoDeEntrada = SubscriptionPlan::allActive()
            ->filter(fn ($plano) => $plano->preco_mensal_centavos > 0)
            ->sortBy('preco_mensal_centavos')
            ->first();

        $consultaMaisBarata = collect($pricingCatalogService->getLandingPricingData()['products'] ?? [])
            ->reject(fn ($produto) => ($produto['is_gratuito'] ?? false) || ! ($produto['price'] ?? 0))
            ->min('price');

        return $this->renderLanding($request, 'paginas.inicio', [
            'title' => 'OficialData | Consultas e monitoramento contínuo',
            'description' => 'Consulte fontes cadastrais, fiscais, processuais e patrimoniais e mantenha clientes, documentos, processos, prazos e alertas organizados na mesma plataforma.',
            'canonical' => Marca::url().'/',
            'og_type' => 'website',
            'og_title' => 'Consulte uma vez. Acompanhe o que muda. — OficialData',
        ], [
            'verticais' => VerticaisSolucoes::all(),
            'totalFontes' => ResumoFontesPublicas::totalCatalogo(),
            'planoDeEntradaMensal' => $planoDeEntrada ? $planoDeEntrada->preco_mensal_centavos / 100 : null,
            'consultaMaisBarata' => $consultaMaisBarata,
            // A seção "Catálogo aberto" mostra o catálogo DE VERDADE (a mesma vitrine do modal da
            // `/consulta` e da `/precos`), não uma captura de tela dele: print envelhece calado —
            // preço muda no banco e a imagem segue anunciando o antigo.
            //
            // `catalogoComDestaques()` e não `catalogoPublico()`: a lista é a mesma e completa, o
            // que muda é a ORDEM. A home corta a exibição nos primeiros cartões, então quem vem na
            // frente é quem explica o produto a quem chega — critério em `DESTAQUES_LANDING`.
            'catalogoFontes' => ResumoFontesPublicas::catalogoComDestaques(),
            'catalogoDestaques' => ResumoFontesPublicas::totalDestaques(),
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
                'title' => 'Sobre a OficialData — consultas e monitoramento no Brasil',
                'description' => 'O que é a OficialData, para quem serve, como funcionam as consultas em fontes oficiais e onde conferir preços, cobertura e contato.',
                'canonical' => Marca::url('/sobre'),
            ],
            'verticais' => VerticaisSolucoes::all(),
        ]);
    }

    public function solucoes(Request $request)
    {
        return $this->renderLanding($request, 'solucoes.index', [
            'title' => 'Soluções — OficialData | Fiscal, Processual e Due Diligence',
            'description' => 'Consultas, evidências e monitoramento para contadores, advogados e imobiliárias. '.ResumoFontesPublicas::totalCatalogo().' fontes mapeadas no catálogo da OficialData.',
            'canonical' => Marca::url().'/solucoes',
            'og_type' => 'website',
            'og_title' => 'Toda a operação, do arquivo à decisão — OficialData',
        ], [
            'verticais' => VerticaisSolucoes::all(),
            'totalFontes' => ResumoFontesPublicas::totalCatalogo(),
        ]);
    }

    /**
     * Página pública de uma vertical (`/solucoes/contadores`, `/advogados`, `/imobiliarias`).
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

    public function duvidas(Request $request, PricingCatalogService $pricingCatalogService)
    {
        return $this->renderLanding($request, 'paginas.duvidas', [
            'title' => 'Dúvidas Frequentes — OficialData',
            'description' => 'Respostas sobre consultas, monitoramento, SPED, processos, certidões, preços em reais e segurança dos dados na OficialData.',
            'canonical' => Marca::url().'/duvidas',
            'og_type' => 'website',
            'og_title' => 'Perguntas frequentes — OficialData',
        ], [
            // As respostas citam preço, fontes e disponibilidade de módulo: puxamos do catálogo
            // para o FAQ não virar uma segunda fonte de verdade que envelhece sozinha.
            'pricingData' => $pricingCatalogService->getLandingPricingData(),
            'clearancePricing' => [
                'batch_basic' => (ValidacaoContabilService::custoUnitarioPorTier('basico')),
                'search' => (ClearanceController::CLEARANCE_NFE_AVULSA_CUSTO),
                'search_enabled' => (bool) config('clearance.busca_avulsa.habilitada'),
            ],
            'totalFontes' => ResumoFontesPublicas::totalCatalogo(),
        ]);
    }

    public function precos(Request $request, PricingCatalogService $pricingCatalogService)
    {
        $planos = SubscriptionPlan::allActive();

        return $this->renderLanding($request, 'paginas.precos', [
            'title' => 'Preços — OficialData | Assinaturas, consultas e saldo em reais',
            'description' => 'Entenda assinaturas, recursos recorrentes e consultas por uso na OficialData. Comece com saldo grátis, sem cartão.',
            'canonical' => Marca::url().'/precos',
            'og_type' => 'website',
            'og_title' => 'Planos e preços transparentes — OficialData',
        ], [
            'pricingData' => $pricingCatalogService->getLandingPricingData(),
            'subscriptionPlans' => $planos,
            // A MESMA matriz de /app/planos. Sem código de plano atual: visitante não tem
            // assinatura para comparar.
            'matrizColunas' => MatrizPlanos::colunas($planos),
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
