<!doctype html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="csrf-token" content="{{ csrf_token() }}">
<title>Investigações · OficialData</title>
<link rel="stylesheet" href="/css/estudio.css?v={{ filemtime(public_path('css/estudio.css')) }}">
<link rel="stylesheet" href="/css/estudio-acervo.css?v={{ filemtime(public_path('css/estudio-acervo.css')) }}">
<script src="/js/estudio-acervo.js?v={{ filemtime(public_path('js/estudio-acervo.js')) }}" defer></script>
<script src="/js/estudio.js?v={{ filemtime(public_path('js/estudio.js')) }}" defer></script>
</head>
<body data-account="{{ $conta }}">
<div id="odstudio" hidden></div>
<aside id="rail">
<button id="brand" title="Expandir menu"><img src="/binary_files/logo/oficialdata-symbol-white.png" alt="OficialData"><strong>OficialData</strong></button>
<nav id="routes"></nav>
<footer><button id="theme" title="Alternar tema"></button><a href="/app/dashboard" title="Versão atual" id="back"></a></footer>
</aside>
<main>
<header><button id="menu" aria-label="Menu"></button><div id="title"></div><div id="actions"></div></header>
<section id="content"></section>
</main>
<dialog id="newCase">
<form id="create">
<div class="line"><h2>Nova investigação</h2><button type="button" class="close" aria-label="Fechar">×</button></div>
<label>CPF ou CNPJ<input name="documento" required autocomplete="off" placeholder="Digite o documento" maxlength="20"></label>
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
