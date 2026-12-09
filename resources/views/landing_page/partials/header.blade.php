{{-- Header público (identidade editorial escura — par do footer; autocontido, o CSS da inicio não carrega nas outras páginas) --}}
@php
    $headerApi = $headerApi ?? false;
    $headerLogin = $headerApi ? \App\Support\Api\PortalApi::url('/entrar') : '/login';
    $headerCadastro = $headerApi ? \App\Support\Marca::url('/cadastro') : '/cadastro';
    $headerLinksApi = $headerApi ? [
        ['rotulo' => 'Documentação', 'url' => \App\Support\Marca::urlApi('/docs'), 'ativo' => request()->is('docs', 'docs/*')],
        ['rotulo' => 'Guia', 'url' => \App\Support\Marca::urlApi('/guia'), 'ativo' => request()->is('guia')],
        ['rotulo' => 'Preços', 'url' => \App\Support\Marca::urlApi('/precos-por-volume'), 'ativo' => request()->is('precos-por-volume')],
        ['rotulo' => 'OpenAPI', 'url' => \App\Support\Marca::urlApi('/openapi.json'), 'ativo' => false],
    ] : [];
@endphp
<style>
    .lp-header {
        position: sticky;
        top: 0;
        z-index: 50;
        background-color: rgba(7, 17, 31, 0.94);
        -webkit-backdrop-filter: blur(10px);
        backdrop-filter: blur(10px);
        border-bottom: 1px solid rgba(148, 197, 255, 0.14);
    }
    .lp-header-logo {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 2.65rem;
        height: 2.65rem;
        border-radius: 0.65rem;
        background-color: #14294a;
        box-shadow: 0 0 0 1px rgba(148, 197, 255, 0.18);
        flex-shrink: 0;
    }
    .lp-header-brand {
        font-family: var(--font-sans);
        font-weight: 750;
        font-size: 1.22rem;
        letter-spacing: -0.035em;
        line-height: 1.1;
        color: #ffffff;
    }
    .lp-header nav { position: relative; }
    .lp-header-menu { position: static; }
    .lp-header-menu summary { cursor: pointer; list-style: none; gap: 0.4rem; }
    .lp-header-menu summary::-webkit-details-marker { display: none; }
    .lp-header-chevron { width: 14px; height: 14px; flex-shrink: 0; }
    .lp-header-menu[open] .lp-header-chevron { transform: rotate(180deg); }
    .lp-header-dropdown {
        position: absolute; top: 100%; left: 0; right: 0; z-index: 60;
        padding: 1.1rem; display: grid; grid-template-columns: 2fr 1fr; gap: 1.5rem;
        border: 1px solid rgba(148, 197, 255, 0.16); border-radius: 0.85rem;
        background-color: #0b1424; box-shadow: 0 24px 48px -28px rgba(0, 0, 0, 0.8);
        max-height: calc(100dvh - 100px); overflow-y: auto;
    }
    .lp-header-menu:not([open]) .lp-header-dropdown { display: none; }
    .lp-header-group-title { margin: 0 0 0.6rem; color: #94c5ff; font-size: 0.875rem; font-weight: 600; }
    .lp-header-solution-icon { width: 22px; height: 22px; flex-shrink: 0; color: #94c5ff; }
    .lp-header-dropdown strong { font-weight: 500; }
    .lp-header-tools { display: grid; grid-template-columns: 1fr 1fr; gap: 0.35rem; }
    .lp-header-dropdown a { display: flex; align-items: center; gap: 0.7rem; min-height: 48px; padding: 0.65rem; border-radius: 0.5rem; color: #fff; font-size: 1rem; line-height: 1.4; }
    .lp-header-dropdown a:hover, .lp-header-dropdown a:focus-visible { background-color: #14294a; }
    .lp-header-resources { display: flex; gap: 0.5rem; margin-top: 0.75rem; border-top: 1px solid #25354c; padding-top: 0.5rem; }
    .lp-header summary:focus-visible, .lp-header a:focus-visible { outline: 2px solid #93c5fd; outline-offset: 3px; }
    @media (prefers-reduced-motion: reduce) { .lp-header-dropdown { transition: none; } }

    .lp-header-link {
        position: relative;
        display: inline-flex;
        align-items: center;
        min-height: 40px;
        line-height: 1.2;
        font-size: 0.9rem;
        font-weight: 500;
        color: rgba(255, 255, 255, 0.75);
        transition: color 0.15s ease;
    }
    .lp-header-link:hover { color: #ffffff; }
    .lp-header-link--active { color: #fde68a; }
    .lp-header-link--active::after {
        content: "";
        position: absolute;
        left: 0;
        right: 0;
        bottom: 2px;
        height: 2px;
        border-radius: 1px;
        background-color: #facc15;
    }
    .lp-header-btn {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        min-height: 40px;
        border-radius: 0.375rem;
        border: 1px solid rgba(255, 255, 255, 0.28);
        padding: 0.5rem 1rem;
        font-size: 0.875rem;
        font-weight: 600;
        color: #ffffff;
        transition: background-color 0.15s ease, border-color 0.15s ease;
    }
    .lp-header-btn:hover {
        background-color: rgba(255, 255, 255, 0.08);
        border-color: rgba(255, 255, 255, 0.45);
    }
    .lp-header .btn-cta {
        background-color: var(--od-cta-primary, #1e4679);
        border-color: var(--od-cta-primary, #1e4679);
        color: #ffffff;
        box-shadow: none;
    }
    .lp-header .btn-cta:hover {
        background-color: var(--od-cta-hover, #285990);
        border-color: var(--od-cta-hover, #285990);
        box-shadow: none;
    }
    .lp-header .btn-cta:active {
        background-color: var(--od-cta-active, #17385f);
        border-color: var(--od-cta-active, #17385f);
        box-shadow: none;
    }
    .lp-header .btn-cta:focus-visible {
        outline: 2px solid #93c5fd;
        outline-offset: 3px;
        box-shadow: none;
    }
    .lp-header-burger {
        display: none;
        align-items: center;
        justify-content: center;
        width: 44px;
        height: 44px;
        color: rgba(255, 255, 255, 0.8);
        transition: color 0.15s ease;
    }
    .lp-header-burger:hover { color: #ffffff; }
    .lp-header-mobile-controls { display: none; }
    .lp-header-burger .lp-header-close { display: none; }
    .lp-header-burger[aria-expanded="true"] .lp-header-hamburger { display: none; }
    .lp-header-burger[aria-expanded="true"] .lp-header-close { display: block; }
    .lp-header-burger:focus-visible { outline: 2px solid #93c5fd; outline-offset: 2px; }
    @media (prefers-reduced-motion: reduce) {
        .lp-header-link, .lp-header-btn, .lp-header-burger, .lp-header-mobile-link { transition: none; }
    }
    .lp-header-mobile-spacer { display: none; }
    @media (max-width: 1023px) {
        .lp-header-burger { display: inline-flex; }
        .lp-header-mobile-controls { display: flex; align-items: center; gap: 8px; }
        .lp-header-mobile-controls .lp-header-btn { min-height: 44px; padding: 8px 12px; font-size: 1rem; }
        :root { --lp-header-mobile-height: 72px; }
        html { scroll-padding-top: calc(var(--lp-header-mobile-height) + env(safe-area-inset-top)); }
        .lp-header {
            position: fixed;
            inset: 0 0 auto;
            z-index: 60;
            width: 100%;
            padding-top: env(safe-area-inset-top);
            box-shadow: 0 10px 28px -22px rgba(2, 8, 23, .9);
            transform: translateZ(0);
        }
        .lp-header-mobile-spacer {
            display: block;
            height: calc(var(--lp-header-mobile-height) + env(safe-area-inset-top));
        }
        #mobile-menu {
            --menu-bg: #ffffff;
            --menu-tile: #f8fafd;
            --menu-text: #14243a;
            --menu-border: #d8e2ef;
            --menu-accent: #1e4679;
            --menu-hover: #eaf1fa;
            --menu-muted: #586a80;
            --menu-icon: #eef3fa;
            position: absolute;
            top: 100%;
            left: 0;
            width: 100%;
            height: calc(100dvh - var(--lp-header-mobile-height) - env(safe-area-inset-top));
            max-height: calc(100dvh - var(--lp-header-mobile-height) - env(safe-area-inset-top));
            background: var(--menu-bg);
            color: var(--menu-text);
            border-top: 1px solid var(--menu-border);
        }
        [data-theme="dark"] #mobile-menu {
            --menu-bg: #0b1424;
            --menu-tile: #101e31;
            --menu-text: #edf4ff;
            --menu-border: #2d415b;
            --menu-accent: #94c5ff;
            --menu-hover: #172d49;
            --menu-muted: #a7b7cc;
            --menu-icon: #172a43;
        }
        .lp-header-mobile-scroll {
            flex: 1;
            min-height: 0;
            overflow-y: auto;
            overscroll-behavior: contain;
            padding: 24px max(20px, calc((100% - 560px) / 2)) 16px;
            scroll-padding: 16px;
            -webkit-overflow-scrolling: touch;
        }
        .lp-header-mobile-title { margin: 0 0 18px; font-size: 1.375rem; font-weight: 650; letter-spacing: -0.035em; line-height: 1.3; }
        .lp-header-mobile-grid { display: grid; gap: 2px; margin: 0 -8px 16px; }
        .lp-header-mobile-tile {
            display: flex; align-items: center; gap: 12px; min-height: 48px; padding: 6px 8px;
            border-radius: 10px; background: var(--menu-bg);
            color: var(--menu-text); font-size: 1rem; font-weight: 500; line-height: 1.4;
            transition: background-color .15s ease;
        }
        .lp-header-mobile-tile span { flex: 1; min-width: 0; }
        #mobile-menu .lp-header-solution-icon { width: 36px; height: 36px; padding: 8px; border-radius: 10px; background: var(--menu-icon); color: var(--menu-accent); }
        .lp-header-mobile-tile::after, .lp-header-mobile-profiles summary::after {
            content: ''; width: 7px; height: 7px; flex-shrink: 0; margin-right: 5px;
            border-top: 1.5px solid var(--menu-muted); border-right: 1.5px solid var(--menu-muted); transform: rotate(45deg);
        }
        .lp-header-mobile-profiles { border-top: 1px solid var(--menu-border); margin-bottom: 12px; }
        .lp-header-mobile-profiles summary { cursor: pointer; list-style: none; justify-content: space-between; gap: 12px; }
        .lp-header-mobile-profiles summary::-webkit-details-marker { display: none; }
        .lp-header-mobile-profiles summary::after { transform: rotate(135deg); margin-top: -4px; }
        .lp-header-mobile-profiles[open] summary::after { transform: rotate(-45deg); margin-top: 4px; }
        .lp-header-mobile-profile-links { padding: 0 12px 8px; border-left: 2px solid var(--menu-border); margin-left: 2px; }
        .lp-header-mobile-link {
            display: flex; align-items: center; gap: 10px; min-height: 48px; padding: 10px 0;
            font-size: 1rem; font-weight: 500; line-height: 1.4; color: var(--menu-text);
        }
        .lp-header-mobile-shortcut { justify-content: space-between; padding: 12px 14px; border-radius: 10px; background: var(--menu-icon); color: var(--menu-accent); }
        .lp-header-mobile-shortcut svg { width: 20px; height: 20px; flex-shrink: 0; color: var(--menu-accent); }
        .lp-header-mobile-links { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 4px; padding: 10px 0; border-bottom: 1px solid var(--menu-border); }
        .lp-header-mobile-links .lp-header-mobile-link { justify-content: center; border-radius: 8px; font-size: .875rem; }
        #mobile-menu a:hover, #mobile-menu summary:hover { background: var(--menu-hover); }
        #mobile-menu a[aria-current="page"] { background: var(--menu-hover); box-shadow: inset 0 0 0 1px var(--menu-accent); }
        #mobile-menu :is(a, summary, button):focus-visible { outline: 2px solid var(--menu-accent); outline-offset: 2px; }
        .lp-header-mobile-theme { display: flex; align-items: center; justify-content: space-between; min-height: 60px; font-size: .875rem; color: var(--menu-muted); }
        #mobile-menu .theme-toggle { min-width: 44px; min-height: 44px; background: var(--menu-tile); color: var(--menu-accent); border-color: var(--menu-border); }
        .lp-header-mobile-actions { flex-shrink: 0; border-top: 1px solid var(--menu-border); padding: 16px max(20px, calc((100% - 560px) / 2)) max(20px, env(safe-area-inset-bottom)); background: var(--menu-bg); }
        .lp-header-mobile-actions .btn-cta { width: 100%; min-height: 48px; border-radius: 10px; }
        #mobile-menu .btn-cta:hover { background: var(--od-cta-hover, #285990); }
        @media (prefers-reduced-motion: reduce) { .lp-header-mobile-tile { transition: none; } }
    }
    @media (max-width: 359px) {
        .lp-header .brand-lockup { gap: 8px; }
        .lp-header .brand-lockup__name { font-size: 1rem; }
        .lp-header .brand-lockup__mark { width: 36px; height: 36px; }
        .lp-header-mobile-controls { gap: 4px; }
        .lp-header-mobile-controls .lp-header-btn { padding-inline: 8px; }
    }
</style>
@php
    // Home "Investigação" (09/12/2026): o menu leva às seis categorias da home e aos públicos,
    // na ordem advogado, imobiliária, contador. As ferramentas moram no rodapé.
    $categoriasHeader = [
        'pessoas' => ['Pessoas', 'M15 8a3 3 0 1 1-6 0 3 3 0 0 1 6 0ZM5 20v-2a7 7 0 0 1 14 0v2Z'],
        'empresas' => ['Empresas', 'M3 21h18M5 21V3h11v18m0-14h4v14M8 7h1m3 0h1m-5 4h1m3 0h1m-5 4h1m3 0h1'],
        'imoveis' => ['Imóveis', 'm2 11 10-8 10 8M5 10v11h14V10M10 21v-7h4v7'],
        'veiculos' => ['Veículos', 'm4 10 2-6h12l2 6M3 11l1-1h16l1 1v7H3Zm2 7v2m14-2v2M6 14h2m8 0h2'],
        'juridico' => ['Jurídico', 'M12 3v17M5 21h14M3 7h18M6 8l-4 8h8L6 8Zm12 0-4 8h8l-4-8Z'],
        'dividas' => ['Dívidas e restrições', 'M6 3h12v18l-3-2-3 2-3-2-3 2V3ZM9 8h6M9 12h6M9 16h3'],
    ];
    // Contabilidade desvinculada da vitrine (09/12/2026): o contador sai do "Para quem".
    $ordemPublicos = ['advogados', 'imobiliarias'];
    $verticaisHeader = collect(\App\Support\Landing\VerticaisSolucoes::all())
        ->filter(fn ($v) => in_array($v['slug'], $ordemPublicos, true))
        ->sortBy(fn ($v) => array_search($v['slug'], $ordemPublicos, true))->values();
@endphp
<header class="lp-header" @if($headerApi) data-public-header="api" @endif>
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <nav class="flex justify-between items-center py-3.5">
            <x-brand-lockup :href="$headerApi ? \App\Support\Marca::urlApi('/docs') : '/inicio'" size="md" tone="inverse" :tagline="$headerApi ? 'API' : null" />

            <ul class="hidden lg:flex items-center gap-6">
                @if($headerApi)
                    @foreach($headerLinksApi as $linkHeaderApi)
                        <li class="flex items-center"><a href="{{ $linkHeaderApi['url'] }}" class="lp-header-link {{ $linkHeaderApi['ativo'] ? 'lp-header-link--active' : '' }}" @if($linkHeaderApi['ativo']) aria-current="page" @endif>{{ $linkHeaderApi['rotulo'] }}</a></li>
                    @endforeach
                @else
                <li>
                    <details class="lp-header-menu" id="solutions-menu">
                        <summary class="lp-header-link {{ request()->is('solucoes*') ? 'lp-header-link--active' : '' }}">Soluções<svg class="lp-header-chevron" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m6 9 6 6 6-6" /></svg></summary>
                        <div class="lp-header-dropdown" aria-label="O que consultar e para quem">
                            <div>
                                <p class="lp-header-group-title">O que consultar</p>
                                <div class="lp-header-tools">
                                    @foreach($categoriasHeader as $slugCat => [$nomeCat, $iconeCat])
                                        <a href="{{ route('home') }}#cat-{{ $slugCat }}"><svg class="lp-header-solution-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $iconeCat }}"/></svg><strong>{{ $nomeCat }}</strong></a>
                                    @endforeach
                                </div>
                                <div class="lp-header-resources"><a href="/consulta">Consulta CNPJ grátis ↗</a><a href="/apis">APIs ↗</a></div>
                            </div>
                            <div data-menu-para-quem>
                                <p class="lp-header-group-title">Para quem</p>
                                @foreach($verticaisHeader as $verticalHeader)
                                    <a href="/solucoes/{{ $verticalHeader['slug'] }}"><strong>{{ $verticalHeader['nav'] }}</strong></a>
                                @endforeach
                            </div>
                        </div>
                    </details>
                </li>
                <li class="flex items-center"><a href="/precos" class="lp-header-link {{ request()->is('precos') ? 'lp-header-link--active' : '' }}">Preços</a></li>
                <li class="flex items-center"><a href="/conteudos" class="lp-header-link {{ request()->is('conteudos*') ? 'lp-header-link--active' : '' }}">Conteúdos</a></li>
                @endif
                <li class="flex items-center"><x-theme-toggle class="theme-toggle--inverse" /></li>
                <li class="flex items-center" aria-hidden="true"><span class="select-none" style="color: rgba(255, 255, 255, 0.2);">|</span></li>
                <li class="flex items-center"><a href="{{ $headerLogin }}" class="lp-header-link {{ request()->is('login') ? 'lp-header-link--active' : '' }}">Entrar</a></li>
                <li class="flex items-center">
                    <a href="{{ $headerCadastro }}" class="btn-cta btn-cta--nav">
                        Criar conta grátis
                    </a>
                </li>

            </ul>

            <div class="lp-header-mobile-controls">
                <a href="{{ $headerLogin }}" class="lp-header-btn">Entrar</a>
                <button type="button" id="mobile-menu-btn" class="lp-header-burger" aria-label="Abrir menu" aria-controls="mobile-menu" aria-expanded="false">
                    <svg class="lp-header-hamburger" width="24" height="24" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"></path>
                    </svg>
                    <svg class="lp-header-close" width="24" height="24" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-width="2" d="m6 6 12 12M6 18 18 6"></path>
                    </svg>
                </button>
            </div>
        </nav>

        <div id="mobile-menu" class="hidden lg:hidden flex-col" role="navigation" aria-label="Navegação principal mobile">
            <div class="lp-header-mobile-scroll">
                <p class="lp-header-mobile-title">{{ $headerApi ? 'Integre com a OficialData' : 'Explore a OficialData' }}</p>
                @if($headerApi)
                    <div class="lp-header-mobile-grid">
                        @foreach($headerLinksApi as $linkHeaderApi)
                            <a href="{{ $linkHeaderApi['url'] }}" class="lp-header-mobile-tile" @if($linkHeaderApi['ativo']) aria-current="page" @endif><x-icone-api class="lp-header-solution-icon" /><span>{{ $linkHeaderApi['rotulo'] }}</span></a>
                        @endforeach
                    </div>
                    <a href="{{ \App\Support\Marca::url() }}" class="lp-header-mobile-link">Conhecer a plataforma</a>
                @else
                <div class="lp-header-mobile-grid">
                    @foreach($categoriasHeader as $slugCat => [$nomeCat, $iconeCat])
                        <a href="{{ route('home') }}#cat-{{ $slugCat }}" class="lp-header-mobile-tile"><svg class="lp-header-solution-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $iconeCat }}"/></svg><span>{{ $nomeCat }}</span></a>
                    @endforeach
                </div>
                <details class="lp-header-mobile-profiles" @if(request()->is('solucoes/contadores', 'solucoes/advogados', 'solucoes/imobiliarias')) open @endif>
                    <summary class="lp-header-mobile-link">Para quem</summary>
                    <div class="lp-header-mobile-profile-links">
                        @foreach($verticaisHeader as $verticalHeader)
                            <a href="/solucoes/{{ $verticalHeader['slug'] }}" class="lp-header-mobile-link" @if(request()->is('solucoes/'.$verticalHeader['slug'])) aria-current="page" @endif>{{ $verticalHeader['nav'] }}</a>
                        @endforeach
                    </div>
                </details>
                <a href="/consulta" class="lp-header-mobile-link lp-header-mobile-shortcut">Consulta CNPJ grátis<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m9 5 7 7-7 7" /></svg></a>
                <div class="lp-header-mobile-links">
                    <a href="/precos" class="lp-header-mobile-link" @if(request()->is('precos')) aria-current="page" @endif>Preços</a>
                    <a href="/conteudos" class="lp-header-mobile-link" @if(request()->is('conteudos*')) aria-current="page" @endif>Conteúdos</a>
                    <a href="/apis" class="lp-header-mobile-link" @if(request()->is('apis')) aria-current="page" @endif>APIs</a>
                </div>
                @endif
                <div class="lp-header-mobile-theme"><span>Tema</span><x-theme-toggle /></div>
            </div>
            <div class="lp-header-mobile-actions">
                <a href="{{ $headerCadastro }}" class="btn-cta btn-cta--block">
                    Criar conta grátis
                </a>
            </div>
        </div>
    </div>
</header>
<div class="lp-header-mobile-spacer" aria-hidden="true"></div>

<script>
(() => {
    const menu = document.getElementById('solutions-menu');
    if (!menu) return;
    document.addEventListener('click', event => {
        if (menu.open && !menu.contains(event.target)) menu.open = false;
    });
    document.addEventListener('keydown', event => {
        if (event.key === 'Escape' && menu.open) {
            menu.open = false;
            menu.querySelector('summary').focus();
        }
    });
    menu.addEventListener('focusout', () => {
        setTimeout(() => { if (!menu.contains(document.activeElement)) menu.open = false; }, 0);
    });
    window.matchMedia('(max-width: 1023px)').addEventListener('change', () => { menu.open = false; });
})();
</script>
