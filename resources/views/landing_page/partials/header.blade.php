{{-- Header público (identidade editorial escura — par do footer; autocontido, o CSS da inicio não carrega nas outras páginas) --}}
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
    .lp-header-mobile-sub .lp-header-mobile-link { gap: 0.7rem; }
    .lp-header-tools { display: grid; grid-template-columns: 1fr 1fr; gap: 0.35rem; }
    .lp-header-dropdown a { display: flex; align-items: center; gap: 0.7rem; min-height: 48px; padding: 0.65rem; border-radius: 0.5rem; color: #fff; font-size: 1rem; line-height: 1.4; }
    .lp-header-dropdown a:hover, .lp-header-dropdown a:focus-visible { background-color: #14294a; }
    .lp-header-resources { display: flex; gap: 0.5rem; margin-top: 0.75rem; border-top: 1px solid #25354c; padding-top: 0.5rem; }
    .lp-header summary:focus-visible, .lp-header a:focus-visible { outline: 2px solid #93c5fd; outline-offset: 3px; }
    .lp-header-mobile-sub { padding-left: 0.9rem; border-left: 1px solid rgba(148, 197, 255, 0.18); display: flex; flex-direction: column; }
    .lp-header-mobile-solutions summary { cursor: pointer; list-style: none; justify-content: space-between; }
    .lp-header-mobile-solutions summary::-webkit-details-marker { display: none; }
    .lp-header-mobile-solutions summary::after { content: '+'; font-size: 1.25rem; }
    .lp-header-mobile-solutions[open] summary::after { content: '−'; }
    .lp-header-mobile-actions { display: flex; flex-direction: column; gap: 0.5rem; margin-top: 0.5rem; padding-top: 0.75rem; border-top: 1px solid rgba(255, 255, 255, 0.12); }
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
    .lp-header-mobile-link {
        display: flex;
        align-items: center;
        min-height: 44px;
        padding: 0.5rem 0;
        font-weight: 500;
        color: rgba(255, 255, 255, 0.8);
        transition: color 0.15s ease;
    }
    .lp-header-mobile-link:hover { color: #ffffff; }
    .lp-header-mobile-link--active { color: #fde68a; }
    @media (prefers-reduced-motion: reduce) {
        .lp-header-link, .lp-header-btn, .lp-header-burger, .lp-header-mobile-link { transition: none; }
    }
    .lp-header-mobile-spacer { display: none; }
    @media (max-width: 1023px) {
        .lp-header-burger { display: inline-flex; }
    }
    @media (max-width: 767px) {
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
            max-height: calc(100dvh - var(--lp-header-mobile-height) - env(safe-area-inset-top));
            overflow-y: auto;
            overscroll-behavior: contain;
            padding-bottom: max(1rem, env(safe-area-inset-bottom));
            -webkit-overflow-scrolling: touch;
        }
    }
</style>
<header class="lp-header">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <nav class="flex justify-between items-center py-3.5">
            <x-brand-lockup href="/inicio" size="md" tone="inverse" />

            <ul class="hidden lg:flex items-center gap-6">
                <li>
                    <details class="lp-header-menu" id="solutions-menu">
                        <summary class="lp-header-link {{ request()->is('solucoes*') ? 'lp-header-link--active' : '' }}">Soluções<svg class="lp-header-chevron" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m6 9 6 6 6-6" /></svg></summary>
                        <div class="lp-header-dropdown" aria-label="Ferramentas e soluções por perfil">
                            <div>
                                <p class="lp-header-group-title">Ferramentas</p>
                                <div class="lp-header-tools">
                                    @foreach(\App\Support\Landing\FerramentasPublicas::all() as $slugHeader => $ferramentaHeader)
                                        <a href="{{ route('solucoes.ferramenta', ['ferramenta' => $slugHeader]) }}"><svg class="lp-header-solution-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">{!! $ferramentaHeader['icone'] !!}</svg><strong>{{ $ferramentaHeader['nome'] }}</strong></a>
                                    @endforeach
                                </div>
                                <div class="lp-header-resources"><a href="/consulta">Consulta CNPJ grátis ↗</a><a href="/apis">APIs ↗</a></div>
                            </div>
                            <div>
                                <p class="lp-header-group-title">Para seu escritório</p>
                                @foreach(\App\Support\Landing\VerticaisSolucoes::all() as $verticalHeader)
                                    <a href="/solucoes/{{ $verticalHeader['slug'] }}"><strong>{{ $verticalHeader['nav'] }}</strong></a>
                                @endforeach
                            </div>
                        </div>
                    </details>
                </li>
                <li class="flex items-center"><a href="/precos" class="lp-header-link {{ request()->is('precos') ? 'lp-header-link--active' : '' }}">Preços</a></li>
                <li class="flex items-center"><a href="/conteudos" class="lp-header-link {{ request()->is('conteudos*') ? 'lp-header-link--active' : '' }}">Conteúdos</a></li>
                <li class="flex items-center"><x-theme-toggle class="theme-toggle--inverse" /></li>
                <li class="flex items-center" aria-hidden="true"><span class="select-none" style="color: rgba(255, 255, 255, 0.2);">|</span></li>
                <li class="flex items-center"><a href="/login" class="lp-header-link {{ request()->is('login') ? 'lp-header-link--active' : '' }}">Entrar</a></li>
                <li class="flex items-center">
                    <a href="/cadastro" class="btn-cta btn-cta--nav">
                        Criar conta grátis
                    </a>
                </li>

            </ul>

            <button id="mobile-menu-btn" class="lg:hidden p-2 lp-header-burger" aria-label="Abrir menu" aria-controls="mobile-menu" aria-expanded="false">
                <svg width="24" height="24" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"></path>
                </svg>
            </button>
        </nav>

        <div id="mobile-menu" class="hidden lg:hidden flex-col py-2" style="border-top: 1px solid rgba(255, 255, 255, 0.12);">
            <details class="lp-header-mobile-solutions">
                <summary class="lp-header-mobile-link {{ request()->is('solucoes*') ? 'lp-header-mobile-link--active' : '' }}">Soluções</summary>
                <div class="lp-header-mobile-sub">
                    @foreach(\App\Support\Landing\FerramentasPublicas::all() as $slugHeader => $ferramentaHeader)
                        <a href="{{ route('solucoes.ferramenta', ['ferramenta' => $slugHeader]) }}" class="lp-header-mobile-link {{ request()->is('solucoes/'.$slugHeader) ? 'lp-header-mobile-link--active' : '' }}"><svg class="lp-header-solution-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">{!! $ferramentaHeader['icone'] !!}</svg><span>{{ $ferramentaHeader['nome'] }}</span></a>
                    @endforeach
                    @foreach(\App\Support\Landing\VerticaisSolucoes::all() as $verticalHeader)
                        <a href="/solucoes/{{ $verticalHeader['slug'] }}" class="lp-header-mobile-link {{ request()->is('solucoes/'.$verticalHeader['slug']) ? 'lp-header-mobile-link--active' : '' }}">{{ $verticalHeader['nav'] }}</a>
                    @endforeach
                    <a href="/consulta" class="lp-header-mobile-link">Consulta CNPJ grátis</a>
                    <a href="/apis" class="lp-header-mobile-link">APIs</a>
                </div>
            </details>
            <a href="/precos" class="lp-header-mobile-link {{ request()->is('precos') ? 'lp-header-mobile-link--active' : '' }}">Preços</a>
            <a href="/conteudos" class="lp-header-mobile-link {{ request()->is('conteudos*') ? 'lp-header-mobile-link--active' : '' }}">Conteúdos</a>
            <x-theme-toggle class="theme-toggle--inverse theme-toggle--text self-start" :label="true" />
            <div class="lp-header-mobile-actions">
                <a href="/login" class="lp-header-btn w-full">Entrar</a>
                <a href="/cadastro" class="btn-cta btn-cta--block">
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
