<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $titulo }} · OficialData</title>
    @foreach(['estudio','estudio-paineis'] as $css)
        <link rel="stylesheet" href="/css/{{ $css }}.css?v={{ filemtime(public_path("css/$css.css")) }}">
    @endforeach
    @foreach(['estudio-paineis','estudio'] as $js)
        <script defer src="/js/{{ $js }}.js?v={{ filemtime(public_path("js/$js.js")) }}"></script>
    @endforeach
</head>
<body data-painel="{{ $titulo }}">
@include('autenticado.investigacao._sidebar-estudio')
<div class="workspace" role="main">
    <div class="topbar">
        <div class="line wrap">
            <button id="menu" hidden></button>
            <button id="acervoMenu" aria-label="Menu da OficialData"><span data-icon="menu"></span><img src="/binary_files/logo/oficialdata-symbol-white.png" alt="">OficialData</button>
            <button id="mode" aria-label="Alternar tema"></button>
            @yield('acao')
        </div>
    </div>
    <div class="wrap">
        <div class="line intro">
            <div><h1>{{ $titulo }}</h1><p>{{ $descricao }}</p></div>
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
