@php
    $portalContexto = app(\App\Support\AccountContext::class);
    $portalEntrada = ($initialView ?? '') === 'api_portal.espacos';
    $portalEscolha = request()->routeIs('portal.api.*') ? route('portal.api.espacos.escolher') : route('app.espacos.escolher');
@endphp
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="robots" content="noindex,nofollow">
    <title>{{ $portalEntrada ? 'Escolha seu espaço' : 'Portal da API' }} | OficialData</title>
    @include('partials.theme-head')
    @vite(['resources/css/app.css'])
    <link rel="stylesheet" href="{{ asset('css/aviso-cadastro.css') }}?v={{ filemtime(public_path('css/aviso-cadastro.css')) }}">
    @include('partials.layout-canonico')
    <script src="{{ asset('js/topbar.js') }}?v={{ filemtime(public_path('js/topbar.js')) }}" defer></script>
    @include('api_docs.partials.paleta')
    @if(request()->routeIs('portal.api.documentacao', 'portal.api.documentacao.*'))
        @include('api_docs.partials.estilo')
    @endif
    <script>document.documentElement.classList.add('sidebar-rail');</script>
    <script src="{{ asset('js/layout.js') }}?v={{ filemtime(public_path('js/layout.js')) }}" defer></script>
    <link rel="stylesheet" href="{{ asset('css/api-portal.css') }}?v={{ filemtime(public_path('css/api-portal.css')) }}">
    <x-api-favicon />
    <link rel="stylesheet" href="{{ asset('css/confirmar.css') }}?v={{ filemtime(public_path('css/confirmar.css')) }}">
    <script src="{{ asset('js/confirmar.js') }}?v={{ filemtime(public_path('js/confirmar.js')) }}"></script>
    <script src="{{ asset('js/toast.js') }}?v={{ filemtime(public_path('js/toast.js')) }}"></script>
    <script src="{{ asset('js/api-portal.js') }}?v={{ filemtime(public_path('js/api-portal.js')) }}" defer></script>
</head>
<body class="portal auth-ui">
<a class="portal-skip" href="#conteudo-api">Ir para o conteúdo</a>
<div class="portal-shell {{ $portalEntrada ? 'portal-shell--entrada' : '' }}">
    @unless($portalEntrada)
        @include('api_portal.partials.sidebar')
    @endunless
    <div class="portal-body">
        @include('autenticado.partials.topbar-mobile', ['espacoApi' => true])
        @include('autenticado.partials.topbar', ['espacoApi' => true])
        {{-- Telas de cartões (referência, contrato da fonte, catálogo) usam a largura toda
             (Felipe, 12/11/2026); o guia é prosa e mantém a medida de leitura. --}}
        @php
            $portalLarga = in_array($initialView ?? '', ['api_portal.documentacao', 'autenticado.apis.index', 'autenticado.apis.doc'], true)
                && ($documentacaoView ?? null) !== 'api_docs.guia';
        @endphp
        <main id="conteudo-api" class="portal-content{{ $portalLarga ? ' portal-content--larga' : '' }}" tabindex="-1">
            @if($errors->any() && ! str_contains($initialView ?? '', 'tokens'))
                <div class="portal-notice portal-notice--error" role="alert">{{ $errors->first() }}</div>
            @endif
            @include($initialView)
        </main>
        <footer class="portal-footer">OficialData · API pública <a href="{{ \App\Support\Api\PortalApi::url('/documentacao') }}">Documentação</a></footer>
    </div>
</div>
@unless($portalEntrada)
<dialog class="portal-palette" id="portal-palette" aria-labelledby="portal-palette-titulo">
    <div class="portal-section-head"><h2 id="portal-palette-titulo">Ir para</h2><form method="dialog"><button class="portal-btn" type="submit" aria-label="Fechar busca de páginas">Fechar</button></form></div>
    <label for="portal-palette-busca">Buscar uma página</label>
    <input id="portal-palette-busca" type="search" autocomplete="off" placeholder="Tokens, chamadas, saldo…">
    @include('api_portal.menu')
    <form method="POST" action="{{ $portalEscolha }}">@csrf<input type="hidden" name="espaco" value="plataforma"><button class="portal-btn" type="submit">Voltar à plataforma ↗</button></form>
</dialog>
@endunless
<div id="toast-container" class="fixed top-4 right-4 z-50 space-y-2" aria-live="polite"></div>
</body>
</html>
