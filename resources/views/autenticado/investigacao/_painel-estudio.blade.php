<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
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
</head>
<body data-painel="{{ $titulo }}">
<x-estudio.sidebar />
<x-estudio.header />
<div class="workspace" role="main">
    <div class="wrap">
        <div class="line intro">
            <div class="panelIntro">
                <div class="panelHeading"><h1>{{ $titulo }}</h1>@yield('acao')</div>
                @isset($descricao)<p>{{ $descricao }}</p>@endisset
            </div>
            <div id="summary">@yield('resumo')</div>
        </div>
        @if(session('success'))<p role="status">{{ session('success') }}</p>@endif
        @if(session('error'))<p role="alert">{{ session('error') }}</p>@endif
        @foreach($errors->all() as $erro)<p role="alert">{{ $erro }}</p>@endforeach
        @yield('painel')
    </div>
</div>
</body>
</html>
