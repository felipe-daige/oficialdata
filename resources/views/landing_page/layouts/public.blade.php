<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <script src="{{ asset('js/mascaras-formulario.js') }}?v={{ filemtime(public_path('js/mascaras-formulario.js')) }}" defer></script>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    @include('partials.theme-head')
    @include('partials.tracking-base')
    @include('partials.captura-origem')
    @php
        $brandName = \App\Support\Marca::nome();
        $navegacao = \App\Support\Landing\NavegacaoPublica::site();
        $ogImage = $seo['og_image'] ?? asset('images/og/oficialdata-plataforma-20261018-hq.png');
        $ogImageAlt = $seo['og_image_alt'] ?? 'OficialData, Sua análise no centro de tudo. Consultas, certidões e processos em um só lugar.';
        $pageScript = match (true) {
            in_array(($initialView ?? ''), ['paginas.inicio', 'paginas.publico'], true) => 'home-ao-vivo',
            str_starts_with(($initialView ?? ''), 'solucoes.') => 'solucoes',
            ($initialView ?? '') === 'paginas.precos' => 'precos',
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
    <title>{{ $seo['title'] ?? 'OficialData | Consultas, processos e gestão do escritório' }}</title>
    <meta name="description" content="{{ $seo['description'] ?? 'Consultas de CPF/CNPJ, investigação, processos, cálculos judiciais, relatórios e organização do escritório para advogados, contadores e imobiliárias.' }}">
    <link rel="canonical" href="{{ $seo['canonical'] ?? url()->current() }}">
    <meta name="robots" content="{{ $seo['robots'] ?? 'index,follow,max-image-preview:large' }}">

    @unless($navegacao['consultaCnpj'])
        <link rel="alternate" type="text/plain" href="{{ \App\Support\Marca::url('/llms.txt') }}" title="Referência da OficialData para IAs">
    @endunless

    <!-- Favicon -->
    <x-favicon />
    <link rel="apple-touch-icon" sizes="512x512" href="{{ asset('binary_files/logo/oficialdata-icon-512.png') }}">

    <!-- Open Graph (WhatsApp, Facebook) -->
    <meta property="og:type" content="{{ $seo['og_type'] ?? 'website' }}">
    <meta property="og:site_name" content="{{ $brandName }}">
    <meta property="og:locale" content="pt_BR">
    <meta property="og:url" content="{{ $seo['canonical'] ?? url()->current() }}">
    <meta property="og:title" content="{{ $seo['og_title'] ?? $seo['title'] ?? 'OficialData | Consultas, processos e gestão do escritório' }}">
    <meta property="og:description" content="{{ $seo['og_description'] ?? $seo['description'] ?? 'Consultas de CPF/CNPJ, investigação, processos, cálculos judiciais, relatórios e organização do escritório para advogados, contadores e imobiliárias.' }}">
    <meta property="og:image" content="{{ $ogImage }}">
    <meta property="og:image:secure_url" content="{{ $ogImage }}">
    <meta property="og:image:type" content="{{ $seo['og_image_type'] ?? 'image/png' }}">
    <meta property="og:image:width" content="{{ $seo['og_image_width'] ?? 2400 }}">
    <meta property="og:image:height" content="{{ $seo['og_image_height'] ?? 1260 }}">
    <meta property="og:image:alt" content="{{ $ogImageAlt }}">

    <!-- Twitter Card (X) -->
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="{{ $seo['og_title'] ?? $seo['title'] ?? 'OficialData | Consultas, processos e gestão do escritório' }}">
    <meta name="twitter:description" content="{{ $seo['og_description'] ?? $seo['description'] ?? 'Consultas de CPF/CNPJ, investigação, processos, cálculos judiciais, relatórios e organização do escritório para advogados, contadores e imobiliárias.' }}">
    <meta name="twitter:image" content="{{ $ogImage }}">
    <meta name="twitter:image:alt" content="{{ $ogImageAlt }}">

    <!-- Tipografia: Inter (corpo, design system) + Fraunces (headline editorial do hero) -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Fraunces:opsz,wght@9..144,500;9..144,600;9..144,700&display=swap">

    <!-- Fallback crítico do CTA (caso o CSS do Vite não carregue) -->
    <style>
        .btn-cta{display:inline-flex;align-items:center;justify-content:center;gap:.5rem;border-radius:8px;padding:.875rem 1.5rem;min-height:48px;font-size:1rem;border:2px solid #1e4679;background:#1e4679;color:#fff;font-weight:700;letter-spacing:normal;line-height:1.1;text-decoration:none;transform:translateY(0);box-shadow:none;transition:transform .16s ease,box-shadow .16s ease,background-color .16s ease,border-color .16s ease;-webkit-tap-highlight-color:transparent}
        .btn-cta:hover{background:#285990;border-color:#285990;transform:translateY(-1px);box-shadow:none}
        .btn-cta:active{background:#17385f;border-color:#17385f;transform:translateY(0);box-shadow:none}
        .btn-cta:focus-visible{outline:2px solid #7fb0ff;outline-offset:3px;box-shadow:none}
        .btn-cta--nav{border-radius:6px;min-height:40px;padding:.625rem 1.2rem;font-size:.875rem;line-height:1.2;font-weight:700}
        .btn-cta--block{width:100%;justify-content:center}
        @media (prefers-reduced-motion:reduce){.btn-cta{transition:none}}
    </style>

    {{-- Portão do sistema de movimento. Inline e antes do CSS: os estados de repouso
         (`[data-motion-reveal]` nasce em `opacity: 0`) só valem sob `html.motion-js`, e
         escrever a classe depois faria o conteúdo aparecer e sumir. Sem JS nada fica invisível. --}}
    <script>document.documentElement.classList.add('motion-js');</script>

    @vite(['resources/css/app.css', 'resources/js/spa.js'])
    @if(in_array(($initialView ?? ''), ['paginas.inicio', 'paginas.publico'], true))
        <link rel="stylesheet" href="{{ asset('css/home-ao-vivo.css') }}?v={{ filemtime(public_path('css/home-ao-vivo.css')) }}">
        <link rel="stylesheet" href="{{ asset('css/home-topo.css') }}?v={{ filemtime(public_path('css/home-topo.css')) }}">
        <link rel="stylesheet" href="{{ asset('css/home-planos.css') }}?v={{ filemtime(public_path('css/home-planos.css')) }}">
    @endif
    @if(($initialView ?? '') === 'paginas.inicio')
        <link rel="stylesheet" href="{{ asset('css/home-processos.css') }}?v={{ filemtime(public_path('css/home-processos.css')) }}">
        <link rel="stylesheet" href="{{ asset('css/home-duvidas.css') }}?v={{ filemtime(public_path('css/home-duvidas.css')) }}">
    @elseif(($initialView ?? '') === 'paginas.publico')
        <link rel="stylesheet" href="{{ asset('css/publico.css') }}?v={{ filemtime(public_path('css/publico.css')) }}">
    @endif
    <link rel="stylesheet" href="{{ asset('css/navegacao-publica.css') }}?v={{ filemtime(public_path('css/navegacao-publica.css')) }}">
    <script src="{{ asset('js/navegacao-publica.js') }}?v={{ filemtime(public_path('js/navegacao-publica.js')) }}" defer></script>
    @if (\App\Support\ConviteFicha::habilitado() && (in_array($initialView ?? '', ['paginas.inicio', 'solucoes.imoveis'], true) || ($pagina['slug'] ?? '') === 'imobiliarias'))
        <link rel="stylesheet" href="{{ asset('css/convite-ficha.css') }}?v={{ filemtime(public_path('css/convite-ficha.css')) }}">
    @endif
    <!-- Configuração e scripts carregados somente quando a página usa o recurso. -->
    @unless($navegacao['consultaCnpj'])
        <script>
            window.systemSupportConfig = @json([
                'whatsappUrl' => config('support.comercial_whatsapp_url'),
                'contactLabel' => config('support.comercial_label'),
            ]);
        </script>
    @endunless
    @if($usesInputMasks)
        <script src="https://code.jquery.com/jquery-3.6.0.min.js" defer></script>
        <script src="https://cdnjs.cloudflare.com/ajax/libs/jquery.mask/1.14.16/jquery.mask.min.js" defer></script>
    @endif
    <script src="{{ asset('js/layout.js') }}?v={{ filemtime(public_path('js/layout.js')) }}" defer></script>
    @if(($initialView ?? '') === 'paginas.inicio')
        <script src="{{ asset('js/estudio-particulas.js') }}?v={{ filemtime(public_path('js/estudio-particulas.js')) }}" defer></script>
    @endif
    @if($pageScript)
        <script src="{{ asset('js/'.$pageScript.'.js') }}?v={{ file_exists(public_path('js/'.$pageScript.'.js')) ? filemtime(public_path('js/'.$pageScript.'.js')) : '1' }}" defer></script>
    @endif
    <script src="{{ asset('js/toast.js') }}?v={{ filemtime(public_path('js/toast.js')) }}" defer></script>
</head>
<body id="inicio-pagina" class="public-site {{ $themeClass ?? 'bg-surface text-slate-900 font-sans antialiased' }}">
    {{-- Progresso de navegação. Cobre o clique que resolve antes do esqueleto aparecer. --}}
    <div id="motion-progresso" class="motion-progresso" aria-hidden="true"></div>
    @include('landing_page.partials.home.icones-assuntos')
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

    {{-- Rodapé único compartilhado pela home e por todas as páginas públicas. --}}
    @include('landing_page.partials.rodape-home')

    @include('landing_page.partials.cookie-consent')
    @include('partials.tracking-events')

    {{-- O dossiê publica a própria Organization. A institucional traria os contatos da plataforma. --}}
    @unless($navegacao['consultaCnpj'])
        @include('landing_page.partials.identidade-schema')
    @endunless
    @stack('structured-data')
</body>
</html>
