<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light dark">
    <meta name="theme-color" content="#102642">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Processos · Estúdio OficialData</title>
    <link rel="stylesheet" href="/css/estudio.css?v={{ filemtime(public_path('css/estudio.css')) }}">
    <link rel="stylesheet" href="/css/estudio-processos.css?v={{ filemtime(public_path('css/estudio-processos.css')) }}">
    <script id="dados-estudio" type="application/json">{!! Illuminate\Support\Js::encode($dados) !!}</script>
    <script src="/js/estudio-processos.js?v={{ filemtime(public_path('js/estudio-processos.js')) }}" defer></script>
</head>
<body>
    @include('autenticado.investigacao._sidebar-estudio')
    <main>
        <header id="appbar"><button id="menu" aria-label="Abrir menu"></button></header>
        <section id="content" aria-label="Área de trabalho">
            <noscript>Ative o JavaScript ou <a href="{{ route('app.processos.index') }}">abra a versão atual de Processos</a>.</noscript>
        </section>
    </main>
    <dialog id="modal" aria-labelledby="modalTitle"></dialog>
    <div id="toast" role="status" hidden></div>
</body>
</html>
