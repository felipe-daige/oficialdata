<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    @include('partials.modulos-estudio')
    <script defer src="/js/estudio-titulos.js?v={{ filemtime(public_path('js/estudio-titulos.js')) }}"></script>
    <script defer src="/js/estudio-identidade.js?v={{ filemtime(public_path('js/estudio-identidade.js')) }}"></script>
    @if(($comFichas ?? false) || ($arquivos ?? $paginacao ?? $assuntos ?? null)?->hasPages())
        <script defer src="/js/estudio-paginacao.js?v={{ filemtime(public_path('js/estudio-paginacao.js')) }}"></script>
    @endif
    <script defer src="/js/estudio-esqueleto.js?v={{ filemtime(public_path('js/estudio-esqueleto.js')) }}"></script>
    <script data-relogio-cota="{{ json_encode(\App\Support\Consultas\ContadorCota::relogioEstudio(auth()->user())) }}" src="/js/estudio-relogio-cota.js?v={{ filemtime(public_path('js/estudio-relogio-cota.js')) }}" defer></script>
    <script defer src="/js/consulta-cota.js?v={{ filemtime(public_path('js/consulta-cota.js')) }}"></script>
    <link rel="stylesheet" href="/css/consulta-cota.css?v={{ filemtime(public_path('css/consulta-cota.css')) }}">
    <script defer src="/js/estudio-consumo.js?v={{ filemtime(public_path('js/estudio-consumo.js')) }}"></script>
    <script defer src="/js/estudio-navegacao.js?v={{ filemtime(public_path('js/estudio-navegacao.js')) }}"></script>
    <script defer data-processos="/css/estudio.css?v={{ filemtime(public_path('css/estudio.css')) }} /css/estudio-processos.css?v={{ filemtime(public_path('css/estudio-processos.css')) }} /css/estudio-processos-ajustes.css?v={{ filemtime(public_path('css/estudio-processos-ajustes.css')) }}" data-estilo="/css/estudio-paineis.css?v={{ filemtime(public_path('css/estudio-paineis.css')) }}" src="/js/estudio-esqueleto-paineis.js?v={{ filemtime(public_path('js/estudio-esqueleto-paineis.js')) }}"></script>
    <title>{{ $titulo }} · OficialData</title>
    @foreach(['estudio-base','estudio-paineis'] as $css)
        <link rel="stylesheet" href="/css/{{ $css }}.css?v={{ filemtime(public_path("css/$css.css")) }}">
    @endforeach
    @if($comPainelLateral ?? false)
        <link rel="stylesheet" href="/css/estudio-modos.css?v={{ filemtime(public_path('css/estudio-modos.css')) }}">
        <script defer src="/js/estudio-modos.js?v={{ filemtime(public_path('js/estudio-modos.js')) }}"></script>
        <script defer src="/js/estudio-paineis.js?v={{ filemtime(public_path('js/estudio-paineis.js')) }}"></script>
    @endif
    <link rel="stylesheet" href="/css/estudio-navegacao.css?v={{ filemtime(public_path('css/estudio-navegacao.css')) }}">
    <link rel="stylesheet" href="/css/estudio-identidade.css?v={{ filemtime(public_path('css/estudio-identidade.css')) }}">
    <link rel="stylesheet" href="/css/estudio-esqueleto.css?v={{ filemtime(public_path('css/estudio-esqueleto.css')) }}">
    <link rel="stylesheet" href="/css/estudio-gaveta.css?v={{ filemtime(public_path('css/estudio-gaveta.css')) }}">
    <script src="/js/estudio-rodape-preco.js?v={{ filemtime(public_path('js/estudio-rodape-preco.js')) }}" defer></script>
    <script src="/js/estudio-pedido.js?v={{ filemtime(public_path('js/estudio-pedido.js')) }}" defer></script>
    <script src="/js/estudio-gaveta.js?v={{ filemtime(public_path('js/estudio-gaveta.js')) }}" defer></script>
    <link rel="stylesheet" href="/css/estudio-adicionar-alvo.css?v={{ filemtime(public_path('css/estudio-adicionar-alvo.css')) }}">
    <script type="module" src="/js/estudio-adicionar-alvo.js?v={{ filemtime(public_path('js/estudio-adicionar-alvo.js')) }}"></script>
    <link rel="stylesheet" href="/css/confirmar.css?v={{ filemtime(public_path('css/confirmar.css')) }}">
    <script src="/js/confirmar.js?v={{ filemtime(public_path('js/confirmar.js')) }}" defer></script>
    @stack('painel-head')
    <meta name="finalidade-min" content="{{ (int) config('advocacia.sensivel.finalidade_min', 10) }}">
    @include('partials.motivo-atalhos')
    <link rel="stylesheet" href="/css/finalidade-contador.css?v={{ filemtime(public_path('css/finalidade-contador.css')) }}">
    <script src="/js/finalidade-contador.js?v={{ filemtime(public_path('js/finalidade-contador.js')) }}" defer></script>
</head>
<body data-painel="{{ $painel ?? $titulo }}">
<x-estudio.sidebar />
<x-estudio.header>
    @isset($voltar)
        <a class="studioBack" href="{{ $voltar['href'] }}" title="{{ $voltar['rotulo'] }}" aria-label="Voltar para {{ $voltar['rotulo'] }}"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M20 12H4m7-7-7 7 7 7"/></svg><span>{{ $voltar['rotulo'] }}</span></a>
        <h1 class="studioTitle" aria-current="page" title="{{ $titulo }}">{{ $titulo }}</h1>
    @else
        <h1>{{ $titulo }}</h1>
    @endisset
    <x-slot:actions>@yield('acao')</x-slot:actions>
</x-estudio.header>
<div class="workspace" role="main">
    <div class="wrap">
        <div class="line intro">
            @isset($descricao)<p>{{ $descricao }}</p>@endisset
            @hasSection('resumo')<div id="summary">@yield('resumo')</div>@endif
        </div>
        @if(session('success'))<p role="status">{{ session('success') }}</p>@endif
        @if(session('error'))<p role="alert">{{ session('error') }}</p>@endif
        @foreach($errors->all() as $erro)<p role="alert">{{ $erro }}</p>@endforeach
        @yield('painel')
    </div>
</div>
</body>
</html>
