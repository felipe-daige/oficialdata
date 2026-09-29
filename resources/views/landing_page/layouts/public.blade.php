<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    @include('partials.theme-head')
    @include('partials.tracking-base')
    @include('partials.captura-origem')
    @php
        $brandName = \App\Support\Marca::nome();
        $ogImage = $seo['og_image'] ?? asset('binary_files/og/oficialdata-consulte-monitore-og.png');
        $ogImageAlt = $seo['og_image_alt'] ?? 'OficialData — Consulte uma vez. Acompanhe o que muda.';
        $pageScript = match (true) {
            ($initialView ?? '') === 'paginas.inicio' => 'inicio',
            str_starts_with(($initialView ?? ''), 'solucoes.') => 'solucoes',
            ($initialView ?? '') === 'paginas.precos' => 'precos',
            str_starts_with(($initialView ?? ''), 'blog.') => 'conteudos',
            ($initialView ?? '') === 'auth.login' => 'login',
            ($initialView ?? '') === 'auth.criar-conta' => 'criar-conta',
            ($initialView ?? '') === 'auth.agendar' => 'agendar',
            ($initialView ?? '') === 'auth.esqueci-senha' => 'esqueci-senha',
            ($initialView ?? '') === 'auth.redefinir-senha' => 'redefinir-senha',
            ($initialView ?? '') === 'auth.aceitar-convite' => 'convite',
            default => null,
        };
        $usesInputMasks = in_array(($initialView ?? ''), ['auth.criar-conta', 'auth.agendar'], true);
    @endphp
    <title>{{ $seo['title'] ?? 'OficialData | Consultas e monitoramento contínuo' }}</title>
    <meta name="description" content="{{ $seo['description'] ?? 'Consulte fontes oficiais e monitore mudanças em uma plataforma para contadores, advogados e imobiliárias.' }}">
    <link rel="canonical" href="{{ $seo['canonical'] ?? url()->current() }}">
    <meta name="robots" content="{{ $seo['robots'] ?? 'index,follow,max-image-preview:large' }}">

    <!-- Favicon -->
    <link rel="icon" type="image/png" sizes="256x256" href="{{ asset('binary_files/logo/oficialdata-icon-256.png') }}">
    <link rel="apple-touch-icon" sizes="512x512" href="{{ asset('binary_files/logo/oficialdata-icon-512.png') }}">

    <!-- Open Graph (WhatsApp, Facebook) -->
    <meta property="og:type" content="{{ $seo['og_type'] ?? 'website' }}">
    <meta property="og:site_name" content="{{ $brandName }}">
    <meta property="og:locale" content="pt_BR">
    <meta property="og:url" content="{{ $seo['canonical'] ?? url()->current() }}">
    <meta property="og:title" content="{{ $seo['og_title'] ?? $seo['title'] ?? 'OficialData | Consultas e monitoramento contínuo' }}">
    <meta property="og:description" content="{{ $seo['og_description'] ?? $seo['description'] ?? 'Consulte fontes oficiais e monitore mudanças em uma plataforma para contadores, advogados e imobiliárias.' }}">
    <meta property="og:image" content="{{ $ogImage }}">
    <meta property="og:image:secure_url" content="{{ $ogImage }}">
    <meta property="og:image:type" content="{{ $seo['og_image_type'] ?? 'image/png' }}">
    <meta property="og:image:width" content="{{ $seo['og_image_width'] ?? 1200 }}">
    <meta property="og:image:height" content="{{ $seo['og_image_height'] ?? 630 }}">
    <meta property="og:image:alt" content="{{ $ogImageAlt }}">

    <!-- Twitter Card (X) -->
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="{{ $seo['og_title'] ?? $seo['title'] ?? 'OficialData | Consultas e monitoramento contínuo' }}">
    <meta name="twitter:description" content="{{ $seo['og_description'] ?? $seo['description'] ?? 'Consulte fontes oficiais e monitore mudanças em uma plataforma para contadores, advogados e imobiliárias.' }}">
    <meta name="twitter:image" content="{{ $ogImage }}">
    <meta name="twitter:image:alt" content="{{ $ogImageAlt }}">

    <!-- Tipografia: Instrument Sans (corpo, design system) + Fraunces (headline editorial do hero) -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Fraunces:opsz,wght@9..144,500;9..144,600;9..144,700&family=Instrument+Sans:wght@400;500;600;700&display=swap">

    <!-- Fallback crítico do CTA (caso o CSS do Vite não carregue) -->
    <style>
        .btn-cta{display:inline-flex;align-items:center;justify-content:center;gap:.5rem;border-radius:8px;padding:.875rem 1.5rem;min-height:48px;font-size:1rem;border:2px solid #facc15;background:#facc15;color:#0b1f3a;font-weight:700;letter-spacing:normal;line-height:1.1;text-decoration:none;transform:translateY(0);box-shadow:0 20px 50px -20px rgba(250,204,21,.55);transition:transform .16s ease,box-shadow .16s ease,background-color .16s ease,border-color .16s ease;-webkit-tap-highlight-color:transparent}
        .btn-cta:hover{background:#eab308;border-color:#eab308;transform:translateY(-1px);box-shadow:0 26px 60px -22px rgba(250,204,21,.65)}
        .btn-cta:active{background:#ca8a04;border-color:#ca8a04;transform:translateY(0);box-shadow:0 14px 35px -22px rgba(250,204,21,.55)}
        .btn-cta:focus-visible{outline:none;box-shadow:0 0 0 4px rgba(250,204,21,.35),0 20px 50px -20px rgba(250,204,21,.55)}
        .btn-cta--nav{border-radius:6px;min-height:40px;padding:.625rem 1.2rem;font-size:.875rem;line-height:1.2;font-weight:700}
        .btn-cta--block{width:100%;justify-content:center}
        @media (prefers-reduced-motion:reduce){.btn-cta{transition:none}}
    </style>

    {{-- Portão do sistema de movimento. Inline e antes do CSS: os estados de repouso
         (`[data-motion-reveal]` nasce em `opacity: 0`) só valem sob `html.motion-js`, e
         escrever a classe depois faria o conteúdo aparecer e sumir. Sem JS nada fica invisível. --}}
    <script>document.documentElement.classList.add('motion-js');</script>

    @vite(['resources/css/app.css', 'resources/js/spa.js'])
    <!-- Configuração e scripts carregados somente quando a página usa o recurso. -->
    <script>
        window.systemSupportConfig = @json([
            'whatsappUrl' => config('support.comercial_whatsapp_url'),
            'contactLabel' => config('support.comercial_label'),
        ]);
    </script>
    @if($usesInputMasks)
        <script src="https://code.jquery.com/jquery-3.6.0.min.js" defer></script>
        <script src="https://cdnjs.cloudflare.com/ajax/libs/jquery.mask/1.14.16/jquery.mask.min.js" defer></script>
    @endif
    <script src="{{ asset('js/layout.js') }}?v={{ filemtime(public_path('js/layout.js')) }}" defer></script>
    @if($pageScript)
        <script src="{{ asset('js/'.$pageScript.'.js') }}?v={{ file_exists(public_path('js/'.$pageScript.'.js')) ? filemtime(public_path('js/'.$pageScript.'.js')) : '1' }}" defer></script>
    @endif
    <script src="{{ asset('js/toast.js') }}?v={{ filemtime(public_path('js/toast.js')) }}" defer></script>
</head>
<body class="{{ $themeClass ?? 'bg-surface text-slate-900 font-sans antialiased' }}">
    {{-- Progresso de navegação. Cobre o clique que resolve antes do esqueleto aparecer. --}}
    <div id="motion-progresso" class="motion-progresso" aria-hidden="true"></div>
    @include('landing_page.partials.header')

    <!-- Toast Container -->
    <div id="toast-container" class="fixed top-4 right-4 z-50 space-y-2"></div>

    <!-- Main Content Area -->
    <main id="app">
        @if(isset($initialView))
            @include("landing_page.$initialView")
        @else
            @include('landing_page.paginas.inicio')
        @endif
    </main>

    <!-- Footer (identidade editorial escura — autocontido, usado por todas as páginas públicas) -->
    <style>
        .lp-footer {
            position: relative;
            background-color: #07111f;
            border-top: 1px solid rgba(148, 197, 255, 0.14);
            overflow: hidden;
        }
        .lp-footer::before {
            content: "";
            position: absolute;
            inset: 0;
            pointer-events: none;
            background-image:
                linear-gradient(to right, rgba(148, 197, 255, 0.05) 1px, transparent 1px),
                linear-gradient(to bottom, rgba(148, 197, 255, 0.05) 1px, transparent 1px);
            background-size: 46px 46px;
            -webkit-mask-image: radial-gradient(110% 130% at 50% 0%, #000 20%, transparent 78%);
            mask-image: radial-gradient(110% 130% at 50% 0%, #000 20%, transparent 78%);
        }
        .lp-footer-inner { position: relative; z-index: 1; }
        .lp-footer-logo {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 3rem;
            height: 3rem;
            border-radius: 0.7rem;
            background-color: #14294a;
            box-shadow: 0 0 0 1px rgba(148, 197, 255, 0.18);
            flex-shrink: 0;
        }
        .lp-footer-brand-name {
            font-family: 'Instrument Sans', ui-sans-serif, system-ui, sans-serif;
            font-weight: 750;
            font-size: 1.25rem;
            letter-spacing: -0.035em;
            line-height: 1.1;
            color: #ffffff;
        }
        .lp-footer-tagline {
            font-family: ui-monospace, 'SF Mono', Menlo, Consolas, 'Liberation Mono', monospace;
            font-size: 0.875rem;
            font-weight: 600;
            letter-spacing: 0.2em;
            text-transform: uppercase;
            color: rgba(253, 230, 138, 0.85);
        }
        @media (max-width: 430px) {
            /* `.brand-lockup__tagline` é `white-space: nowrap`, e em mono maiúsculo com 0.2em de
               tracking a frase mede ~310px contra ~298px de coluna: 12px vazando pra direita no
               celular. Deixa quebrar em vez de exigir rolagem lateral. */
            .lp-footer-tagline { white-space: normal; letter-spacing: 0.14em; }
        }
        .lp-footer-h {
            display: flex;
            align-items: center;
            gap: 0.6rem;
            font-family: ui-monospace, 'SF Mono', Menlo, Consolas, 'Liberation Mono', monospace;
            font-size: 0.875rem;
            font-weight: 600;
            letter-spacing: 0.22em;
            text-transform: uppercase;
            color: rgba(255, 255, 255, 0.5);
            margin-bottom: 1.15rem;
        }
        .lp-footer-h::before {
            content: "";
            width: 1.2rem;
            height: 1px;
            background: rgba(255, 255, 255, 0.25);
        }
        .lp-footer-link {
            font-size: 0.875rem;
            color: rgba(255, 255, 255, 0.72);
            transition: color 0.15s ease;
        }
        .lp-footer-link:hover { color: #fde68a; }
        .lp-footer-contact {
            display: flex;
            align-items: center;
            gap: 0.75rem;
            font-size: 0.875rem;
            color: rgba(255, 255, 255, 0.72);
            transition: color 0.15s ease;
        }
        a.lp-footer-contact:hover { color: #fde68a; }
        .lp-footer-contact svg { color: rgba(253, 230, 138, 0.7); }
        .lp-footer-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            border-radius: 0.375rem;
            border: 1px solid rgba(255, 255, 255, 0.28);
            padding: 0.5rem 1rem;
            font-size: 0.875rem;
            font-weight: 600;
            color: #ffffff;
            transition: background-color 0.15s ease, border-color 0.15s ease;
        }
        .lp-footer-btn:hover {
            background-color: rgba(255, 255, 255, 0.08);
            border-color: rgba(255, 255, 255, 0.45);
        }
        .lp-footer-legal {
            font-family: ui-monospace, 'SF Mono', Menlo, Consolas, 'Liberation Mono', monospace;
            font-size: 0.875rem;
            letter-spacing: 0.16em;
            text-transform: uppercase;
            color: rgba(255, 255, 255, 0.4);
        }
        a.lp-footer-legal { transition: color 0.15s ease; }
        a.lp-footer-legal:hover { color: rgba(255, 255, 255, 0.8); }
    </style>
    <footer class="lp-footer py-12 sm:py-16">
        <div class="lp-footer-inner max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="grid grid-cols-1 md:grid-cols-3 gap-10 mb-10">
                <!-- Company Info -->
                <div>
                    <x-brand-lockup
                        :href="route('inicio')"
                        size="lg"
                        tone="inverse"
                        tagline="Consulte uma vez · acompanhe o que muda"
                        tagline-class="lp-footer-tagline"
                        class="mb-4"
                    />
                    <p class="text-sm leading-relaxed max-w-xs" style="color: rgba(255, 255, 255, 0.6);">
                        Consultas e monitoramento contínuo para operações contábeis, jurídicas e imobiliárias.
                    </p>
                </div>

                <!-- Quick Links -->
                <div class="md:flex md:justify-center">
                    <div>
                        <h3 class="lp-footer-h">Navegação</h3>
                        <div class="grid grid-cols-2 gap-x-8 gap-y-3">
                            <a href="/" class="lp-footer-link">Home</a>
                            <a href="/sobre" class="lp-footer-link">Sobre a OficialData</a>
                            <a href="/solucoes" class="lp-footer-link">Soluções</a>
                            <a href="/precos" class="lp-footer-link">Preços</a>
                            <a href="/apis" class="lp-footer-link">APIs</a>
                            <a href="/conteudos" class="lp-footer-link">Conteúdos</a>
                            <a href="/duvidas" class="lp-footer-link">Dúvidas</a>
                            <a href="/agendar" class="lp-footer-link">Contato</a>
                            <a href="/cadastro" class="lp-footer-link">Criar conta</a>
                            <a href="/login" class="lp-footer-link">Login</a>
                        </div>
                    </div>
                </div>

                <!-- Contact -->
                <div>
                    <h3 class="lp-footer-h">Contato</h3>
                    <a href="mailto:{{ \App\Support\Marca::emailContato() }}" class="lp-footer-contact mb-3">
                        <svg class="w-5 h-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"></path>
                        </svg>
                        <span>{{ \App\Support\Marca::emailContato() }}</span>
                    </a>
                    <a href="{{ config('support.comercial_whatsapp_url') }}" target="_blank" rel="noopener" class="lp-footer-contact mb-3">
                        <svg class="w-5 h-5 shrink-0" fill="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                            <path d="M19.05 4.91A9.82 9.82 0 0012.03 2C6.55 2 2.1 6.46 2.1 11.93c0 1.75.46 3.47 1.33 4.98L2 22l5.24-1.37a9.9 9.9 0 004.77 1.22h.01c5.47 0 9.92-4.45 9.92-9.92 0-2.65-1.03-5.13-2.89-7.02zM12.03 20.17h-.01a8.2 8.2 0 01-4.18-1.15l-.3-.18-3.11.82.83-3.03-.2-.31a8.21 8.21 0 01-1.27-4.39c0-4.52 3.68-8.2 8.21-8.2 2.19 0 4.24.85 5.79 2.4a8.14 8.14 0 012.4 5.8c0 4.52-3.68 8.2-8.16 8.2zm4.5-6.16c-.25-.13-1.47-.72-1.7-.8-.23-.09-.39-.13-.56.12-.16.25-.64.8-.78.96-.14.17-.28.19-.53.07-.25-.13-1.05-.39-2-1.24a7.46 7.46 0 01-1.39-1.73c-.15-.25-.02-.38.11-.51.11-.11.25-.28.37-.42.12-.14.16-.25.25-.41.08-.17.04-.32-.02-.45-.06-.13-.56-1.34-.76-1.84-.2-.47-.4-.41-.56-.42h-.48c-.16 0-.42.06-.64.31s-.84.82-.84 2 .86 2.32.98 2.48c.13.17 1.69 2.58 4.09 3.62.57.25 1.02.4 1.37.5.58.18 1.1.16 1.51.1.46-.07 1.47-.6 1.68-1.19.21-.58.21-1.08.15-1.19-.06-.1-.23-.16-.48-.29z"/>
                        </svg>
                        <span>{{ config('support.comercial_telefone') }}</span>
                    </a>
                    <a href="{{ route('agendar') }}" class="lp-footer-btn mt-4">
                        Falar com especialista
                    </a>
                </div>
            </div>

            <div class="flex flex-col sm:flex-row sm:justify-between sm:items-center gap-3 pt-8" style="border-top: 1px solid rgba(255, 255, 255, 0.1);">
                <p class="lp-footer-legal">&copy; <span id="current-year"></span> {{ $brandName }}. Todos os direitos reservados.</p>
                <div class="flex items-center gap-4">
                    <a href="{{ route('termos') }}" class="lp-footer-legal">Termos de Uso</a>
                    <span style="color: rgba(255, 255, 255, 0.25);">·</span>
                    <a href="{{ route('privacidade') }}" class="lp-footer-legal">Privacidade</a>
                </div>
            </div>
        </div>
    </footer>

    @include('landing_page.partials.cookie-consent')
    @include('partials.tracking-events')

    @include('landing_page.partials.identidade-schema')
    @stack('structured-data')
</body>
</html>
