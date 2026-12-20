<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <script defer src="/js/estudio-titulos.js?v={{ filemtime(public_path('js/estudio-titulos.js')) }}"></script>
    <script defer src="/js/estudio-identidade.js?v={{ filemtime(public_path('js/estudio-identidade.js')) }}"></script>
    <script defer src="/js/estudio-paginacao.js?v={{ filemtime(public_path('js/estudio-paginacao.js')) }}"></script>
    <script defer src="/js/estudio-navegacao.js?v={{ filemtime(public_path('js/estudio-navegacao.js')) }}"></script>
    <title>{{ $titulo }} · OficialData</title>
    @foreach(['estudio','estudio-paineis'] as $css)
        <link rel="stylesheet" href="/css/{{ $css }}.css?v={{ filemtime(public_path("css/$css.css")) }}">
    @endforeach
    @foreach(['estudio-paineis','estudio'] as $js)
        <script defer src="/js/{{ $js }}.js?v={{ filemtime(public_path("js/$js.js")) }}"></script>
    @endforeach
    <link rel="stylesheet" href="/css/estudio-navegacao.css?v={{ filemtime(public_path('css/estudio-navegacao.css')) }}">
    <link rel="stylesheet" href="/css/estudio-identidade.css?v={{ filemtime(public_path('css/estudio-identidade.css')) }}">
</head>
<body data-painel="{{ $titulo }}">
<x-estudio.sidebar />
<x-estudio.header>
    <h1>{{ $titulo }}</h1>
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
