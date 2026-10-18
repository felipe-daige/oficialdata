<!DOCTYPE html>
<html lang="pt-BR">
{{--
    Layout de TELA PRÓPRIA das telas de auth: cadastro em fases (2026-08-16), login,
    recuperação de senha e aceite de convite (2026-08-19).

    Por que não reusa `layouts/public`: lá o cadastro dividia a tela com header, dropdown de
    soluções, preços, login e rodapé inteiro — cada um uma porta de saída no meio de um fluxo
    de cinco fases. Aqui sobra um link discreto de volta ao site e o link de login (quem já tem
    conta precisa dele, e negar isso rende cadastro duplicado, não conversão).

    Continua carregando o mesmo `js/{$pageScript}.js` do layout público, então a tela segue
    servindo qualquer view de auth que precise de foco total (login, convite) sem duplicar shell.
--}}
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
        $ogImage = $seo['og_image'] ?? asset('images/og/oficialdata-plataforma-20261018-contato-hq.png');
        $pageScript = match (($initialView ?? '')) {
            'auth.criar-conta' => 'criar-conta',
            'auth.login' => 'login',
            'auth.login-api' => 'login',
            'auth.esqueci-senha' => 'esqueci-senha',
            'auth.redefinir-senha' => 'redefinir-senha',
            'auth.aceitar-convite' => 'convite',
            default => null,
        };
        $usesInputMasks = ($initialView ?? '') === 'auth.criar-conta';
    @endphp
    <title>{{ $seo['title'] ?? 'Criar conta — '.$brandName }}</title>
    <meta name="description" content="{{ $seo['description'] ?? '' }}">
    <link rel="canonical" href="{{ $seo['canonical'] ?? url()->current() }}">
    <meta name="robots" content="{{ $seo['robots'] ?? 'index,follow' }}">

    @if(($initialView ?? '') === 'auth.login-api')
        <x-api-favicon />
    @else
        <link rel="icon" type="image/png" sizes="256x256" href="{{ asset('binary_files/logo/oficialdata-icon-256.png') }}">
        <link rel="apple-touch-icon" sizes="512x512" href="{{ asset('binary_files/logo/oficialdata-icon-512.png') }}">
    @endif

    <meta property="og:type" content="{{ $seo['og_type'] ?? 'website' }}">
    <meta property="og:site_name" content="{{ $brandName }}">
    <meta property="og:locale" content="pt_BR">
    <meta property="og:url" content="{{ $seo['canonical'] ?? url()->current() }}">
    <meta property="og:title" content="{{ $seo['og_title'] ?? $seo['title'] ?? $brandName }}">
    <meta property="og:description" content="{{ $seo['og_description'] ?? $seo['description'] ?? '' }}">
    <meta property="og:image" content="{{ $ogImage }}">
    <meta property="og:image:width" content="2400">
    <meta property="og:image:height" content="1260">
    <meta property="og:image:alt" content="OficialData — Sua análise no centro de tudo.">
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:image" content="{{ $ogImage }}">

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Fraunces:opsz,wght@9..144,500;9..144,600;9..144,700&display=swap">

    {{-- Portão do sistema de movimento. Inline e antes do CSS: os estados de repouso
         (`[data-motion-reveal]` nasce em `opacity: 0`) só valem sob `html.motion-js`, e
         escrever a classe depois faria o conteúdo aparecer e sumir. Sem JS nada fica invisível. --}}
    <script>document.documentElement.classList.add('motion-js');</script>

    @vite(['resources/css/app.css', 'resources/js/motion.js'])
    <script>
        window.systemSupportConfig = @json([
            'whatsappUrl' => config('support.comercial_whatsapp_url'),
            'contactLabel' => config('support.comercial_label'),
        ]);
    </script>
    {{-- jQuery e jquery.mask SERVIDOS DAQUI, não de CDN de terceiro. Esta é a tela que coleta
         CPF, CNPJ, telefone e a senha da conta: um script de host alheio roda com acesso total a
         esses campos, e o `<script>` sem `integrity` aceitava qualquer resposta que chegasse.
         Como bônus, some a falha em que o cdnjs caía (adblock, proxy corporativo) e o cadastro
         inteiro parava. Os arquivos são os oficiais, conferidos por hash antes de entrar:
         jQuery 3.6.0 bate com o SRI publicado (sha256-/xUj+3OJU5yExlq6GSYGSHk7tPXikynS7ogEvDej/m4=). --}}
    @if($usesInputMasks)
        <script src="{{ asset('js/vendor/jquery-3.6.0.min.js') }}?v={{ filemtime(public_path('js/vendor/jquery-3.6.0.min.js')) }}" defer></script>
        <script src="{{ asset('js/vendor/jquery.mask-1.14.16.min.js') }}?v={{ filemtime(public_path('js/vendor/jquery.mask-1.14.16.min.js')) }}" defer></script>
    @endif
    @if($pageScript)
        <script src="{{ asset('js/'.$pageScript.'.js') }}?v={{ file_exists(public_path('js/'.$pageScript.'.js')) ? filemtime(public_path('js/'.$pageScript.'.js')) : '1' }}" defer></script>
    @endif
    <script src="{{ asset('js/toast.js') }}?v={{ filemtime(public_path('js/toast.js')) }}" defer></script>

    @include('landing_page.partials.auth-estilos')
</head>
<body class="auth-ui bg-white text-slate-900 font-sans antialiased">
    <x-theme-toggle class="theme-toggle--floating" />
    <div id="toast-container" class="fixed top-16 right-4 z-50 space-y-2"></div>

    <main id="app" class="min-h-dvh">
        @includeWhen(isset($initialView), "landing_page.$initialView")
    </main>

    @include('landing_page.partials.cookie-consent')
    @include('partials.tracking-events')

    @stack('structured-data')
</body>
</html>
