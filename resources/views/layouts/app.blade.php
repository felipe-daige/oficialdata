<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    @include('partials.theme-head')

    {{-- Portão do sistema de movimento. Inline e antes do CSS de propósito: os estados de
         repouso (`[data-motion-reveal]` nasce em `opacity: 0`) só valem sob `html.motion-js`,
         e escrever a classe depois faria o conteúdo aparecer e sumir. Sem JS a classe nunca
         chega e nada fica invisível. --}}
    <script>document.documentElement.classList.add('motion-js');</script>
    <title>{{ \App\Support\Marca::nome() }} | Plataforma operacional</title>
    <meta name="description" content="Consultas, monitoramento e gestão operacional para contabilidade, advocacia e imobiliárias.">
    
    <!-- Favicon -->
    <link rel="icon" type="image/png" href="{{ asset('binary_files/logo/oficialdata-icon-256.png') }}">

    <!-- Open Graph (WhatsApp, Facebook) -->
    <meta property="og:type" content="website">
    <meta property="og:title" content="{{ \App\Support\Marca::nome() }} | Plataforma operacional">
    <meta property="og:description" content="Consultas, monitoramento e gestão operacional em uma plataforma.">
    <meta property="og:image" content="{{ asset('images/og/oficialdata-plataforma-20261018-contato-hq.png') }}">
    <meta property="og:image:width" content="2400">
    <meta property="og:image:height" content="1260">
    <meta property="og:image:width" content="1200">
    <meta property="og:image:height" content="630">

    <!-- Twitter Card (X) -->
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="{{ \App\Support\Marca::nome() }} | Plataforma operacional">
    <meta name="twitter:description" content="Consultas, monitoramento e gestão operacional em uma plataforma.">
    <meta name="twitter:image" content="{{ asset('images/og/oficialdata-plataforma-20261018-contato-hq.png') }}">

    @vite(['resources/css/app.css', 'resources/js/spa.js'])
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/swiper@11/swiper-bundle.min.css">
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" integrity="sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=" crossorigin="">
    {{-- Auto-recuperação de CSRF (419): precisa rodar antes de qualquer script que use fetch --}}
    <script src="{{ asset('js/csrf-recovery.js') }}?v={{ filemtime(public_path('js/csrf-recovery.js')) }}"></script>
    <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" integrity="sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=" crossorigin=""></script>
    <script src="{{ asset('js/layout.js') }}?v={{ filemtime(public_path('js/layout.js')) }}"></script>
    <script src="{{ asset('js/toast.js') }}?v={{ filemtime(public_path('js/toast.js')) }}"></script>
</head>
<body class="{{ $themeClass ?? 'bg-surface text-slate-900 font-sans antialiased' }}">
    {{-- Progresso de navegação. Cobre o clique que resolve antes do esqueleto aparecer. --}}
    <div id="motion-progresso" class="motion-progresso" aria-hidden="true"></div>
    <div class="min-h-screen md:flex">
        @include('autenticado.partials.sidebar')

        <div id="layout-shell" class="layout-shell layout-with-sidebar layout-sidebar-expanded flex-1 min-w-0 flex flex-col">
            <div class="mobile-auth-topbar">
                <div class="mobile-auth-topbar__inner">
                    <button id="sidebar-open-btn" type="button" class="mobile-auth-topbar__button" aria-label="Abrir menu">
                        <svg width="24" height="24" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"></path>
                        </svg>
                    </button>

                    <x-brand-lockup
                        href="/app/dashboard"
                        size="xs"
                        mark-class="mobile-auth-topbar__brand-logo"
                        class="mobile-auth-topbar__brand"
                        data-link
                        data-no-active
                    />
                </div>
            </div>

            <!-- Toast Container -->
            <div id="toast-container" class="fixed top-4 right-4 z-50 space-y-2"></div>

            <!-- Main Content Area -->
            <main id="app" class="flex-1">
                @if(isset($initialView))
                    @include($initialView)
                @endif
            </main>

        </div>
    </div>
</body>
</html>
