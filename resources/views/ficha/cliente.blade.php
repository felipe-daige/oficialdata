<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Matrícula explicada</title>
    <meta property="og:title" content="Matrícula explicada">
    <meta property="og:description" content="Matrícula explicada">
    <meta name="description" content="Matrícula explicada">
    @include('partials.theme-head', ['themeScriptUrl' => '/js/theme.js'])
    @foreach (['ficha','ficha-area','ficha-tela'] as $css)
        <link rel="stylesheet" href="/css/{{ $css }}.css?v={{ filemtime(public_path('css/'.$css.'.css')) }}">
    @endforeach
</head>
<body class="fi">
<main class="a a--avulso t-pagina mat-publica">
    <header class="t-topo">
        <strong>Enviado por {{ $nome }}</strong>
        @include('ficha.partials.tema')
        <div class="mat-contato"><a class="mat-enviar" href="{{ $contato }}">Falar com {{ $nome }}</a></div>
    </header>
    <div id="ficha-tela" class="t-tela" data-tela="abrindo" data-nome="resultado-matricula" data-status="pronto">
        <div class="t-palco" data-palco></div>
    </div>
    <footer>Ficha do Imóvel</footer>
</main>
@include('ficha.telas.resultado-matricula', ['publica' => true])
<script type="application/json" id="ficha-dados">@json($tela['dados'], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE)</script>
@foreach (['ficha-tela','ficha-telas/resultado-matricula'] as $js)
    <script src="/js/{{ $js }}.js?v={{ filemtime(public_path('js/'.$js.'.js')) }}" defer></script>
@endforeach
</body>
</html>
