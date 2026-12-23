<!doctype html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="csrf-token" content="{{ csrf_token() }}">
<script defer src="/js/estudio-titulos.js?v={{ filemtime(public_path('js/estudio-titulos.js')) }}"></script>
<script defer src="/js/estudio-identidade.js?v={{ filemtime(public_path('js/estudio-identidade.js')) }}"></script>
<script defer src="/js/estudio-paginacao.js?v={{ filemtime(public_path('js/estudio-paginacao.js')) }}"></script>
<script defer src="/js/estudio-esqueleto.js?v={{ filemtime(public_path('js/estudio-esqueleto.js')) }}"></script>
<script data-relogio-cota="{{ json_encode(\App\Support\Consultas\ContadorCota::relogioEstudio(auth()->user())) }}" src="/js/estudio-relogio-cota.js?v={{ filemtime(public_path('js/estudio-relogio-cota.js')) }}" defer></script>
<script defer src="/js/estudio-consumo.js?v={{ filemtime(public_path('js/estudio-consumo.js')) }}"></script>
<script defer src="/js/estudio-navegacao.js?v={{ filemtime(public_path('js/estudio-navegacao.js')) }}"></script>
<script defer data-estilo="/css/estudio-paineis.css?v={{ filemtime(public_path('css/estudio-paineis.css')) }}" src="/js/estudio-esqueleto-paineis.js?v={{ filemtime(public_path('js/estudio-esqueleto-paineis.js')) }}"></script>
<title>Investigações, OficialData</title>
<link rel="stylesheet" href="/css/consulta-cota.css?v={{ filemtime(public_path('css/consulta-cota.css')) }}">
<link rel="stylesheet" href="/css/estudio-base.css?v={{ filemtime(public_path('css/estudio-base.css')) }}">
<link rel="stylesheet" href="/css/estudio.css?v={{ filemtime(public_path('css/estudio.css')) }}">
<link rel="stylesheet" href="/css/estudio-acervo.css?v={{ filemtime(public_path('css/estudio-acervo.css')) }}">
<link rel="stylesheet" href="/css/estudio-casos.css?v={{ filemtime(public_path('css/estudio-casos.css')) }}">
<link rel="stylesheet" href="/css/estudio-gaveta.css?v={{ filemtime(public_path('css/estudio-gaveta.css')) }}">
<link rel="stylesheet" href="/css/estudio-resultados.css?v={{ filemtime(public_path('css/estudio-resultados.css')) }}">
<link rel="stylesheet" href="/css/estudio-proximo-passo.css?v={{ filemtime(public_path('css/estudio-proximo-passo.css')) }}">
<link rel="stylesheet" href="/css/estudio-pacote.css?v={{ filemtime(public_path('css/estudio-pacote.css')) }}">
<template id="atalhosConsultas" data-script="/js/estudio-consultas-diretas.js?v={{ filemtime(public_path('js/estudio-consultas-diretas.js')) }}">
    <link rel="stylesheet" href="/css/estudio-consultas.css?v={{ filemtime(public_path('css/estudio-consultas.css')) }}">
</template>
<script src="/js/ficha-mascaras.js?v={{ filemtime(public_path('js/ficha-mascaras.js')) }}" defer></script>
<script src="/js/consulta-cota.js?v={{ filemtime(public_path('js/consulta-cota.js')) }}" defer></script>
<script src="/js/estudio-rodape-preco.js?v={{ filemtime(public_path('js/estudio-rodape-preco.js')) }}" defer></script>
<script src="/js/estudio-pedido.js?v={{ filemtime(public_path('js/estudio-pedido.js')) }}" defer></script>
<script src="/js/estudio-gaveta.js?v={{ filemtime(public_path('js/estudio-gaveta.js')) }}" defer></script>
<script src="/js/estudio-particulas.js?v={{ filemtime(public_path('js/estudio-particulas.js')) }}" defer></script>
<link rel="stylesheet" href="/css/estudio-modos.css?v={{ filemtime(public_path('css/estudio-modos.css')) }}">
<script src="/js/estudio-modos.js?v={{ filemtime(public_path('js/estudio-modos.js')) }}" defer></script>
<script src="/js/estudio-tela.js?v={{ filemtime(public_path('js/estudio-tela.js')) }}" defer></script>
<script src="/js/estudio-resultados.js?v={{ filemtime(public_path('js/estudio-resultados.js')) }}" defer></script>
<script src="/js/estudio-proximo-passo.js?v={{ filemtime(public_path('js/estudio-proximo-passo.js')) }}" defer></script>
<script src="/js/estudio-pacote.js?v={{ filemtime(public_path('js/estudio-pacote.js')) }}" defer></script>
<script src="/js/estudio-estados.js?v={{ filemtime(public_path('js/estudio-estados.js')) }}" defer></script>
<script src="/js/estudio-lotes.js?v={{ filemtime(public_path('js/estudio-lotes.js')) }}" defer></script>
<script id="consultasAssets" src="/js/estudio-consultas.js?v={{ filemtime(public_path('js/estudio-consultas.js')) }}" defer
    data-catalogo="/js/estudio-catalogo.js?v={{ filemtime(public_path('js/estudio-catalogo.js')) }}"
    data-campos="/js/campos-consulta.js?v={{ filemtime(public_path('js/campos-consulta.js')) }}"
    data-ilustracoes="/js/estudio-alvo-ilustracoes.js?v={{ filemtime(public_path('js/estudio-alvo-ilustracoes.js')) }}"
    data-prefeituras="{{ json_encode(\App\Support\Consultas\CidadesImovel::opcoes()) }}"
    data-exemplos="/js/estudio-exemplos.js?v={{ filemtime(public_path('js/estudio-exemplos.js')) }}"></script>
<script src="/js/estudio-familias.js?v={{ filemtime(public_path('js/estudio-familias.js')) }}" defer></script>
<script src="/js/estudio-acervo.js?v={{ filemtime(public_path('js/estudio-acervo.js')) }}" defer></script>
<script src="/js/estudio-casos.js?v={{ filemtime(public_path('js/estudio-casos.js')) }}" defer></script>
<script type="module" src="/js/estudio-adicionar-alvo.js?v={{ filemtime(public_path('js/estudio-adicionar-alvo.js')) }}"></script>
<script src="/js/estudio-comecar.js?v={{ filemtime(public_path('js/estudio-comecar.js')) }}" defer></script>
<script id="investigacaoAssets" src="/js/estudio.js?v={{ filemtime(public_path('js/estudio.js')) }}" defer
    data-quadro="/js/estudio-quadro.js?v={{ filemtime(public_path('js/estudio-quadro.js')) }}"
    data-quadro-css="/css/estudio-quadro.css?v={{ filemtime(public_path('css/estudio-quadro.css')) }}"
    data-perfil="/js/estudio-perfil.js?v={{ filemtime(public_path('js/estudio-perfil.js')) }}"
    data-perfil-css="/css/estudio-perfil.css?v={{ filemtime(public_path('css/estudio-perfil.css')) }}"></script>
<link rel="stylesheet" href="/css/estudio-navegacao.css?v={{ filemtime(public_path('css/estudio-navegacao.css')) }}">
<link rel="stylesheet" href="/css/estudio-identidade.css?v={{ filemtime(public_path('css/estudio-identidade.css')) }}">
<link rel="stylesheet" href="/css/estudio-esqueleto.css?v={{ filemtime(public_path('css/estudio-esqueleto.css')) }}">
<link rel="stylesheet" href="/css/estudio-adicionar-alvo.css?v={{ filemtime(public_path('css/estudio-adicionar-alvo.css')) }}">
</head>
<body data-account="{{ $conta }}" data-dossie="{{ \App\Support\BuscaBens::dossieLiberado() ? 1 : 0 }}" data-saldo="{{ app(\App\Services\SaldoService::class)->getBalance(auth()->user()) }}"
      data-minimo="{{ (int) config('advocacia.sensivel.finalidade_min', 10) }}">
<template id="catalogTemplate">
<link rel="stylesheet" href="/css/consulta-cota.css?v={{ filemtime(public_path('css/consulta-cota.css')) }}">
<link rel="stylesheet" href="/css/estudio-catalogo.css?v={{ filemtime(public_path('css/estudio-catalogo.css')) }}">
<link rel="stylesheet" href="/css/estudio-identidade.css?v={{ filemtime(public_path('css/estudio-identidade.css')) }}">
<link rel="stylesheet" href="/css/estudio-esqueleto.css?v={{ filemtime(public_path('css/estudio-esqueleto.css')) }}">
<link rel="stylesheet" href="/css/estudio-gaveta.css?v={{ filemtime(public_path('css/estudio-gaveta.css')) }}">
<div class="surface">
<div class="wrap catalogTools flex"><div id="shortcuts"></div></div>
<main class="wrap" hidden id="archive"></main><main class="wrap" id="main">
<div class="columns"><section class="catalog"><div id="target"></div><div class="field"><span class="flex" id="lens"></span><input type="search" id="search" placeholder="Buscar consultas" aria-label="Buscar consultas"><span class="key">/</span></div><div class="filters" id="filters"></div><div id="caption"></div><div class="panel" id="list" role="region" aria-label="Catálogo de consultas" tabindex="0"></div><div class="between more" id="more"></div></section>
<section class="panel order"><div class="head"><h2 id="who"></h2><div class="field"><span id="whoIcon" class="flex"></span><input type="search" id="q" maxlength="120" placeholder="Nome, CPF ou CNPJ" aria-label="Nome, CPF ou CNPJ"></div></div><div id="people"></div><div id="pickLinks" class="between pickLinks"></div><div id="bottom" class="bottom"></div></section></div>
<div id="cart" class="mobile cart between"></div></main>
<dialog id="drawer" aria-labelledby="drawerTitle"></dialog>
</div>
</template>
<x-estudio.sidebar />
<x-estudio.header />
<div id="odstudio" hidden></div>
<main>
<section id="content"></section>
</main>
<template id="newCase">
    <form id="create" class="modoEstudio">
        <label>CPF, CNPJ ou Nome
            <input name="documento" required autocomplete="off" maxlength="100" spellcheck="false"
                   placeholder="Digite um documento ou nome" aria-describedby="invalid">
        </label>
        <div id="previaCaso" aria-live="polite"></div>
        <div id="escolhaCaso" hidden>
            <label>Caso<select id="casoDestino"></select></label>
            <div id="dadosCaso">
                <label><span>Nome do Caso <small>Opcional</small></span>
                    <input name="nome" maxlength="120" placeholder="Em branco para retomar o último caso">
                </label>
                <label id="reason"><span>Finalidade da Investigação <small>Opcional</small></span>
                    <input name="finalidade" maxlength="2000" placeholder="Descreva o motivo da busca">
                </label>
                <label><span>Próxima Ação <small>Opcional</small></span>
                    <input name="tarefa" maxlength="140" placeholder="Ex. Confirmar endereço">
                </label>
            </div>
        </div>
        <p role="alert" id="invalid"></p>
        <a href="/app/investigacao">Outros Tipos de Busca</a>
    </form>
</template>
<div role="status" id="toast" hidden></div>
</body>
</html>
