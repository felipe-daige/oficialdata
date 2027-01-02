<!doctype html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="csrf-token" content="{{ csrf_token() }}">
@include('partials.modulos-estudio')
<script defer src="/js/estudio-titulos.js?v={{ filemtime(public_path('js/estudio-titulos.js')) }}"></script>
<script defer src="/js/estudio-identidade.js?v={{ filemtime(public_path('js/estudio-identidade.js')) }}"></script>
<script defer src="/js/estudio-paginacao.js?v={{ filemtime(public_path('js/estudio-paginacao.js')) }}"></script>
<script defer src="/js/estudio-esqueleto.js?v={{ filemtime(public_path('js/estudio-esqueleto.js')) }}"></script>
<script data-relogio-cota="{{ json_encode(\App\Support\Consultas\ContadorCota::relogioEstudio(auth()->user())) }}" src="/js/estudio-relogio-cota.js?v={{ filemtime(public_path('js/estudio-relogio-cota.js')) }}" defer></script>
<script defer src="/js/consulta-cota.js?v={{ filemtime(public_path('js/consulta-cota.js')) }}"></script>
<script defer src="/js/estudio-consumo.js?v={{ filemtime(public_path('js/estudio-consumo.js')) }}"></script>
<script defer src="/js/estudio-navegacao.js?v={{ filemtime(public_path('js/estudio-navegacao.js')) }}"></script>
<script defer data-processos="/css/estudio.css?v={{ filemtime(public_path('css/estudio.css')) }} /css/estudio-processos.css?v={{ filemtime(public_path('css/estudio-processos.css')) }} /css/estudio-processos-ajustes.css?v={{ filemtime(public_path('css/estudio-processos-ajustes.css')) }}" data-estilo="/css/estudio-paineis.css?v={{ filemtime(public_path('css/estudio-paineis.css')) }}" src="/js/estudio-esqueleto-paineis.js?v={{ filemtime(public_path('js/estudio-esqueleto-paineis.js')) }}"></script>
<title>Investigações, OficialData</title>
<link rel="stylesheet" href="/css/consulta-cota.css?v={{ filemtime(public_path('css/consulta-cota.css')) }}">
<link rel="stylesheet" href="/css/estudio-base.css?v={{ filemtime(public_path('css/estudio-base.css')) }}">
<link rel="stylesheet" href="/css/estudio.css?v={{ filemtime(public_path('css/estudio.css')) }}">
<link rel="stylesheet" href="/css/estudio-acervo.css?v={{ filemtime(public_path('css/estudio-acervo.css')) }}">
<link rel="stylesheet" href="/css/estudio-inicio.css?v={{ filemtime(public_path('css/estudio-inicio.css')) }}">
<link rel="stylesheet" href="/css/estudio-casos.css?v={{ filemtime(public_path('css/estudio-casos.css')) }}">
<link rel="stylesheet" href="/css/estudio-gaveta.css?v={{ filemtime(public_path('css/estudio-gaveta.css')) }}">
<link rel="stylesheet" href="/css/estudio-resultados.css?v={{ filemtime(public_path('css/estudio-resultados.css')) }}">
<link rel="stylesheet" href="/css/estudio-proximo-passo.css?v={{ filemtime(public_path('css/estudio-proximo-passo.css')) }}">
<link rel="stylesheet" href="/css/estudio-resultado.css?v={{ filemtime(public_path('css/estudio-resultado.css')) }}">
<link rel="stylesheet" href="/css/estudio-pacote.css?v={{ filemtime(public_path('css/estudio-pacote.css')) }}">
<template id="atalhosConsultas" data-script="/js/estudio-consultas-diretas.js?v={{ filemtime(public_path('js/estudio-consultas-diretas.js')) }}">
    <link rel="stylesheet" href="/css/estudio-consultas.css?v={{ filemtime(public_path('css/estudio-consultas.css')) }}">
</template>
<script src="/js/ficha-mascaras.js?v={{ filemtime(public_path('js/ficha-mascaras.js')) }}" defer></script>
<script src="/js/estudio-rodape-preco.js?v={{ filemtime(public_path('js/estudio-rodape-preco.js')) }}" defer></script>
<script src="/js/estudio-pedido.js?v={{ filemtime(public_path('js/estudio-pedido.js')) }}" defer></script>
<script src="/js/estudio-gaveta.js?v={{ filemtime(public_path('js/estudio-gaveta.js')) }}" defer></script>
<script src="/js/estudio-particulas.js?v={{ filemtime(public_path('js/estudio-particulas.js')) }}" defer></script>
<link rel="stylesheet" href="/css/estudio-modos.css?v={{ filemtime(public_path('css/estudio-modos.css')) }}">
<script src="/js/estudio-modos.js?v={{ filemtime(public_path('js/estudio-modos.js')) }}" defer></script>
<script src="/js/estudio-tela.js?v={{ filemtime(public_path('js/estudio-tela.js')) }}" defer></script>
<script src="/js/estudio-resultados.js?v={{ filemtime(public_path('js/estudio-resultados.js')) }}" defer></script>
<script src="/js/estudio-proximo-passo.js?v={{ filemtime(public_path('js/estudio-proximo-passo.js')) }}" defer></script>
<script src="/js/estudio-resultado.js?v={{ filemtime(public_path('js/estudio-resultado.js')) }}" defer></script>
<script src="/js/estudio-processo-gaveta.js?v={{ filemtime(public_path('js/estudio-processo-gaveta.js')) }}" defer
    @if (\App\Services\Monitoramento\Estudio\CarteiraEstudio::permitido())
        data-tribunais="{{ json_encode(\App\Support\LogoTribunal::mapa()) }}"
        @unless ($accountContext->isReadOnly()) data-tarefa-processo @endunless
    @endif
></script>
<script src="/js/estudio-pacote.js?v={{ filemtime(public_path('js/estudio-pacote.js')) }}" defer></script>
<script src="/js/estudio-estados.js?v={{ filemtime(public_path('js/estudio-estados.js')) }}" defer></script>
<script src="/js/estudio-lotes.js?v={{ filemtime(public_path('js/estudio-lotes.js')) }}" defer></script>
<script id="consultasAssets" src="/js/estudio-consultas.js?v={{ filemtime(public_path('js/estudio-consultas.js')) }}" defer
    data-catalogo="/js/estudio-catalogo.js?v={{ filemtime(public_path('js/estudio-catalogo.js')) }}"
    data-fichas="/js/estudio-fichas.js?v={{ filemtime(public_path('js/estudio-fichas.js')) }}"
    data-campos="/js/campos-consulta.js?v={{ filemtime(public_path('js/campos-consulta.js')) }}"
    data-ilustracoes="/js/estudio-alvo-ilustracoes.js?v={{ filemtime(public_path('js/estudio-alvo-ilustracoes.js')) }}"
    data-prefeituras="{{ json_encode(\App\Support\Consultas\CidadesImovel::opcoes()) }}"
    data-familias="{{ json_encode(\App\Support\Estudio\FamiliaEstudio::mapa()) }}"
    data-marcas-credito="{{ json_encode(config('orgaos.estudio')) }}"
    data-categorias="{{ json_encode(\App\Support\Estudio\FamiliaEstudio::categorias()) }}"
    data-exemplos="/js/estudio-exemplos.js?v={{ filemtime(public_path('js/estudio-exemplos.js')) }}"></script>
<script src="/js/estudio-familias.js?v={{ filemtime(public_path('js/estudio-familias.js')) }}" defer></script>
<script src="/js/estudio-inicio.js?v={{ filemtime(public_path('js/estudio-inicio.js')) }}" defer></script>
<script src="/js/estudio-ligados.js?v={{ filemtime(public_path('js/estudio-ligados.js')) }}" defer></script>
<script src="/js/estudio-acervo.js?v={{ filemtime(public_path('js/estudio-acervo.js')) }}" defer></script>
<script src="/js/estudio-casos.js?v={{ filemtime(public_path('js/estudio-casos.js')) }}" defer></script>
<script type="module" src="/js/estudio-adicionar-alvo.js?v={{ filemtime(public_path('js/estudio-adicionar-alvo.js')) }}"></script>
<link rel="stylesheet" href="/css/estudio-conta.css?v={{ filemtime(public_path('css/estudio-conta.css')) }}">
<link rel="stylesheet" href="/css/confirmar.css?v={{ filemtime(public_path('css/confirmar.css')) }}">
<script defer src="/js/confirmar.js?v={{ filemtime(public_path('js/confirmar.js')) }}"></script>
<script defer src="/js/estudio-tarefa.js?v={{ filemtime(public_path('js/estudio-tarefa.js')) }}"></script>
<script defer src="/js/estudio-conta.js?v={{ filemtime(public_path('js/estudio-conta.js')) }}"></script>
<script defer src="/js/estudio-saldo.js?v={{ filemtime(public_path('js/estudio-saldo.js')) }}"></script>
<link rel="stylesheet" href="/css/estudio-alertas.css?v={{ filemtime(public_path('css/estudio-alertas.css')) }}">
<script defer src="/js/estudio-alertas.js?v={{ filemtime(public_path('js/estudio-alertas.js')) }}"></script>
<script defer src="/js/suporte-atendimentos.js?v={{ filemtime(public_path('js/suporte-atendimentos.js')) }}"></script>
<link rel="stylesheet" href="/css/estudio-imovel.css?v={{ filemtime(public_path('css/estudio-imovel.css')) }}">
<script defer src="/js/estudio-maquete.js?v={{ filemtime(public_path('js/estudio-maquete.js')) }}"></script>
<script defer src="/js/estudio-imovel.js?v={{ filemtime(public_path('js/estudio-imovel.js')) }}"></script>
<link rel="stylesheet" href="/css/estudio-ficha-partes.css?v={{ filemtime(public_path('css/estudio-ficha-partes.css')) }}">
<link rel="stylesheet" href="/css/estudio-processo-gaveta.css?v={{ filemtime(public_path('css/estudio-processo-gaveta.css')) }}">
<link rel="stylesheet" href="/css/estudio-ficha-pessoa.css?v={{ filemtime(public_path('css/estudio-ficha-pessoa.css')) }}">
<link rel="stylesheet" href="/css/estudio-ficha-risco.css?v={{ filemtime(public_path('css/estudio-ficha-risco.css')) }}">
<link rel="stylesheet" href="/css/estudio-ficha-credito.css?v={{ filemtime(public_path('css/estudio-ficha-credito.css')) }}">
<link rel="stylesheet" href="/css/estudio-ficha-contatos.css?v={{ filemtime(public_path('css/estudio-ficha-contatos.css')) }}">
<script id="investigacaoAssets" src="/js/estudio.js?v={{ filemtime(public_path('js/estudio.js')) }}" defer
    data-quadro="/js/estudio-quadro.js?v={{ filemtime(public_path('js/estudio-quadro.js')) }}"
    data-quadro-css="/css/estudio-quadro.css?v={{ filemtime(public_path('css/estudio-quadro.css')) }}"
    data-perfil="/js/estudio-perfil.js?v={{ filemtime(public_path('js/estudio-perfil.js')) }}"
    data-perfil-css="/css/estudio-perfil.css?v={{ filemtime(public_path('css/estudio-perfil.css')) }}"></script>
<link rel="stylesheet" href="/css/estudio-navegacao.css?v={{ filemtime(public_path('css/estudio-navegacao.css')) }}">
<link rel="stylesheet" href="/css/estudio-identidade.css?v={{ filemtime(public_path('css/estudio-identidade.css')) }}">
<link rel="stylesheet" href="/css/estudio-esqueleto.css?v={{ filemtime(public_path('css/estudio-esqueleto.css')) }}">
<link rel="stylesheet" href="/css/estudio-adicionar-alvo.css?v={{ filemtime(public_path('css/estudio-adicionar-alvo.css')) }}">
<meta name="finalidade-min" content="{{ (int) config('advocacia.sensivel.finalidade_min', 10) }}">
@include('partials.motivo-atalhos')
<link rel="stylesheet" href="/css/finalidade-contador.css?v={{ filemtime(public_path('css/finalidade-contador.css')) }}">
<script src="/js/finalidade-contador.js?v={{ filemtime(public_path('js/finalidade-contador.js')) }}" defer></script>
</head>
<body data-account="{{ $conta }}" data-titular="{{ $accountContext->isOwner() ? 1 : 0 }}" data-gestor="{{ $accountContext->canManageTeam() ? 1 : 0 }}" data-dossie="{{ \App\Support\BuscaBens::dossieLiberado() ? 1 : 0 }}" data-saldo="{{ app(\App\Services\SaldoService::class)->getBalance(auth()->user()) }}"
      data-minimo="{{ (int) config('advocacia.sensivel.finalidade_min', 10) }}" data-sugestoes-dispensadas="{{ json_encode(\App\Models\EventoUso::sugestoesDispensadas(auth()->id())) }}">
<template id="catalogTemplate">
<link rel="stylesheet" href="/css/estudio-base.css?v={{ filemtime(public_path('css/estudio-base.css')) }}">
<link rel="stylesheet" href="/css/consulta-cota.css?v={{ filemtime(public_path('css/consulta-cota.css')) }}">
<link rel="stylesheet" href="/css/estudio-catalogo.css?v={{ filemtime(public_path('css/estudio-catalogo.css')) }}">
<link rel="stylesheet" href="/css/estudio-identidade.css?v={{ filemtime(public_path('css/estudio-identidade.css')) }}">
<link rel="stylesheet" href="/css/estudio-esqueleto.css?v={{ filemtime(public_path('css/estudio-esqueleto.css')) }}">
<link rel="stylesheet" href="/css/estudio-gaveta.css?v={{ filemtime(public_path('css/estudio-gaveta.css')) }}">
<link rel="stylesheet" href="/css/estudio-resultados.css?v={{ filemtime(public_path('css/estudio-resultados.css')) }}">
<div class="surface">
<div class="wrap catalogTools flex"><div id="shortcuts"></div></div>
<main class="wrap" hidden id="archive"></main><main class="wrap" id="main">
<div class="columns"><section class="catalog"><div id="target"></div><div class="field"><span class="flex" id="lens"></span><input type="search" id="search" placeholder="Buscar consultas" aria-label="Buscar consultas"><span class="key">/</span></div><div class="filters odPilulas" id="filters"></div><div id="caption"></div><div class="panel" id="list" role="region" aria-label="Catálogo de consultas" tabindex="0"></div><div class="between more" id="more"></div></section>
<x-estudio.fichas /></div>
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
<div role="status" id="toast" hidden></div>
</body>
</html>
