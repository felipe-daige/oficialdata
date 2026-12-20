<!doctype html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="csrf-token" content="{{ csrf_token() }}">
<script defer src="/js/estudio-paginacao.js?v={{ filemtime(public_path('js/estudio-paginacao.js')) }}"></script>
<script defer src="/js/estudio-navegacao.js?v={{ filemtime(public_path('js/estudio-navegacao.js')) }}"></script>
<title>Investigações · OficialData</title>
<link rel="stylesheet" href="/css/estudio.css?v={{ filemtime(public_path('css/estudio.css')) }}">
<link rel="stylesheet" href="/css/estudio-acervo.css?v={{ filemtime(public_path('css/estudio-acervo.css')) }}">
<link rel="stylesheet" href="/css/estudio-consultas.css?v={{ filemtime(public_path('css/estudio-consultas.css')) }}">
<script src="/js/ficha-mascaras.js?v={{ filemtime(public_path('js/ficha-mascaras.js')) }}" defer></script>
<script src="/js/estudio-exemplos.js?v={{ filemtime(public_path('js/estudio-exemplos.js')) }}" defer></script>
<script src="/js/estudio-catalogo.js?v={{ filemtime(public_path('js/estudio-catalogo.js')) }}" defer></script>
<script src="/js/estudio-consultas.js?v={{ filemtime(public_path('js/estudio-consultas.js')) }}" defer></script>
<script src="/js/estudio-acervo.js?v={{ filemtime(public_path('js/estudio-acervo.js')) }}" defer></script>
<script src="/js/estudio.js?v={{ filemtime(public_path('js/estudio.js')) }}" defer></script>
</head>
<body data-account="{{ $conta }}">
<template id="catalogTemplate">
<link rel="stylesheet" href="/css/estudio-catalogo.css?v={{ filemtime(public_path('css/estudio-catalogo.css')) }}">
<div class="surface">
<div class="catalogBar">
    <x-estudio.header class="wrap flex">
        <button class="brand flex" data-a="menu" id="catalogMenu" aria-label="Menu da OficialData"><svg viewBox="0 0 24 24"><path d="M3 5h18M3 12h18M3 19h18"/></svg><img src="/binary_files/logo/oficialdata-symbol-white.png" class="logo" alt="">OficialData</button>
        <span class="tag">Estúdio · Preços de referência</span>
        <button data-a="history" id="history"></button>
    </x-estudio.header>
</div>
<main class="wrap" hidden id="archive"></main><main class="wrap" id="main"><div class="between title"><div><h1>Consultas</h1><p class="muted">Escolha o que investigar. Consulte os resultados salvos sem pagar de novo.</p></div><div id="shortcuts"></div></div>
<div class="columns"><section class="catalog"><div id="target"></div><div class="field"><span class="flex" id="lens"></span><input type="search" id="search" placeholder="Buscar consultas" aria-label="Buscar consultas"><span class="key">/</span></div><div class="filters" id="filters"></div><div id="caption"></div><div class="panel" id="list"><p class="empty" role="status">Carregando consultas…</p></div><div class="between more" id="more"></div></section>
<section class="panel order"><div class="head"><h2 id="who"></h2><div class="field"><span id="whoIcon" class="flex"></span><input type="search" id="q" maxlength="120" placeholder="Nome, CPF ou CNPJ" aria-label="Nome, CPF ou CNPJ"></div></div><div id="people"></div><div id="bottom" class="bottom"></div></section></div>
<div id="cart" class="mobile cart between"></div></main>
<dialog id="drawer" aria-labelledby="drawerTitle"></dialog>
</div>
</template>
<template id="acervoHeader">
    <x-estudio.header class="wrap flex" tema="acervoTheme">
        <button type="button" class="brand" id="acervoMenu" data-act="menu" aria-controls="rail" aria-expanded="false" aria-label="Menu da OficialData"><svg viewBox="0 0 24 24"><path d="M3 5h18M3 12h18M3 19h18"/></svg><img src="/binary_files/logo/oficialdata-symbol-white.png" class="logo" alt="">OficialData</button>
        <button type="button" data-act="new" class="primary newcase">Novo caso</button>
    </x-estudio.header>
</template>
<div id="odstudio" hidden></div>
<x-estudio.sidebar />
<main>
<x-estudio.header>
    <button id="menu" aria-label="Menu"></button>
    <div id="title"></div>
    <div id="actions"></div>
</x-estudio.header>
<section id="content"></section>
</main>
<dialog id="newCase">
<form id="create">
<div class="line"><h2>Nova investigação</h2><button type="button" class="close" aria-label="Fechar">×</button></div>
<label>CPF ou CNPJ<input name="documento" data-mascara="documento" required autocomplete="off" placeholder="Digite o documento" maxlength="20"></label>
<label>Nome do caso <small>Opcional</small><input name="nome" maxlength="120" placeholder="Em branco para retomar o último caso"></label>
<label>Próxima ação <small>Opcional · novo caso</small><input name="tarefa" maxlength="140" placeholder="Ex. Confirmar endereço"></label>
<label id="reason">Finalidade da investigação<input name="finalidade" maxlength="2000" placeholder="Descreva o motivo da busca"></label>
<p role="alert" id="invalid"></p>
<div class="line"><a href="/app/investigacao">Outros tipos de busca</a><button class="primary">Abrir quadro</button></div>
</form>
</dialog>
<div role="status" id="toast" hidden></div>
</body>
</html>
