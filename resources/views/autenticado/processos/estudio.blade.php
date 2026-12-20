<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light dark">
    <meta name="theme-color" content="#102642">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <script defer src="/js/estudio-titulos.js?v={{ filemtime(public_path('js/estudio-titulos.js')) }}"></script>
    <script defer src="/js/estudio-identidade.js?v={{ filemtime(public_path('js/estudio-identidade.js')) }}"></script>
    <script defer src="/js/estudio-paginacao.js?v={{ filemtime(public_path('js/estudio-paginacao.js')) }}"></script>
    <script defer src="/js/estudio-navegacao.js?v={{ filemtime(public_path('js/estudio-navegacao.js')) }}"></script>
    <title>Processos · Estúdio OficialData</title>
    <link rel="stylesheet" href="/css/estudio-base.css?v={{ filemtime(public_path('css/estudio-base.css')) }}">
    <link rel="stylesheet" href="/css/estudio.css?v={{ filemtime(public_path('css/estudio.css')) }}">
    <link rel="stylesheet" href="/css/estudio-processos.css?v={{ filemtime(public_path('css/estudio-processos.css')) }}">
    <script id="dados-estudio" type="application/json">{!! Illuminate\Support\Js::encode($dados) !!}</script>
    <script src="/js/estudio-processos.js?v={{ filemtime(public_path('js/estudio-processos.js')) }}" defer></script>
    <link rel="stylesheet" href="/css/estudio-navegacao.css?v={{ filemtime(public_path('css/estudio-navegacao.css')) }}">
    <link rel="stylesheet" href="/css/estudio-identidade.css?v={{ filemtime(public_path('css/estudio-identidade.css')) }}">
</head>
<body>
    <x-estudio.sidebar />
    <x-estudio.header />
    <main>
        <nav id="appbar" aria-label="Processos">
            <div class="sectionNav"></div>
            <a href="#alertas" class="prefs" aria-label="OAB e Alertas" title="OAB e Alertas">
                <span>OAB e Alertas</span><span class="tiny">Alertas</span>
            </a>
        </nav>
        <section id="content" aria-label="Área de trabalho">
            <noscript>Ative o JavaScript ou <a href="{{ route('app.processos.index') }}">abra a versão atual de Processos</a>.</noscript>
        </section>
    </main>
    <dialog id="modal" aria-labelledby="modalTitle"></dialog>
    <div id="toast" role="status" hidden></div>
</body>
</html>
