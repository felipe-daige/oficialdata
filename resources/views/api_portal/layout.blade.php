@php
    $portalContexto = app(\App\Support\AccountContext::class);
    $portalEntrada = ($initialView ?? '') === 'api_portal.espacos';
    $portalCota = \App\Support\Consultas\FranquiaConsumo::paraUsuario($portalContexto->owner()->id);
    $portalPlano = app(\App\Services\Entitlements\EntitlementService::class)->planFor($portalContexto->owner());
    $portalEscolha = request()->routeIs('portal.api.*') ? route('portal.api.espacos.escolher') : route('app.espacos.escolher');
@endphp
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="robots" content="noindex,nofollow">
    <title>{{ $portalEntrada ? 'Escolha seu espaço' : 'Portal da API' }} — OficialData</title>
    @include('partials.theme-head')
    @vite(['resources/css/app.css'])
    @include('partials.layout-canonico')
    @include('api_docs.partials.paleta')
    <script>document.documentElement.classList.add('sidebar-rail');</script>
    <script src="{{ asset('js/layout.js') }}?v={{ filemtime(public_path('js/layout.js')) }}" defer></script>
    <link rel="stylesheet" href="{{ asset('css/api-portal.css') }}?v={{ filemtime(public_path('css/api-portal.css')) }}">
    <link rel="icon" href="{{ asset('binary_files/logo/oficialdata-icon-256.png') }}">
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
        <x-layout.header class="portal-topbar">
            @unless($portalEntrada)
                <button id="sidebar-open-btn" class="mobile-auth-topbar__button portal-menu-toggle" type="button" aria-label="Abrir menu da API" aria-controls="sidebar" aria-expanded="false"><svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" d="M4 6h16M4 12h16M4 18h16"/></svg></button>
            @endunless
            <x-brand-lockup :href="\App\Support\Api\PortalApi::url()" size="xs" mark-class="mobile-auth-topbar__brand-logo" class="mobile-auth-topbar__brand portal-mobile-brand" />
            <div class="portal-identidade">
                <strong class="portal-conta">{{ $portalContexto->account()->nome ?: $portalContexto->actor()->name }}</strong>
                <span class="portal-plan">{{ $portalPlano->nome }} · @brl($portalContexto->owner()->credits) de saldo</span>
                @if($portalCota['consultas']['limite'] !== null)<span class="portal-plan">{{ max(0, $portalCota['consultas']['limite'] - $portalCota['consultas']['usado']) }} de {{ $portalCota['consultas']['limite'] }} consultas restantes</span>@endif
            </div>
            <div class="portal-topbar-actions">
                @unless($portalEntrada)
                    <form method="POST" action="{{ $portalEscolha }}">@csrf<input type="hidden" name="espaco" value="plataforma"><button class="portal-btn portal-btn--quiet" type="submit" title="Ir para a plataforma">Trocar para Plataforma <span aria-hidden="true">↗</span></button></form>
                @endunless
                <x-theme-toggle />
                <a class="portal-avatar" href="{{ \App\Support\Marca::url('/app/perfil') }}" target="_blank" rel="noopener" title="Minha conta" aria-label="Minha conta: {{ $portalContexto->actor()->name }}">{{ mb_strtoupper(mb_substr($portalContexto->actor()->name, 0, 1)) }}</a>
                @unless($portalEntrada)
                    <form method="POST" action="{{ route('portal.api.sair') }}">@csrf<button class="portal-btn portal-btn--quiet" type="submit">Sair</button></form>
                @endunless
            </div>
        </x-layout.header>
        <main id="conteudo-api" class="portal-content" tabindex="-1">
            @if($errors->any() && ! str_contains($initialView ?? '', 'tokens'))
                <div class="portal-notice portal-notice--error" role="alert">{{ $errors->first() }}</div>
            @endif
            @include($initialView)
        </main>
        <footer class="portal-footer">OficialData · API pública <a href="{{ \App\Support\Marca::urlApi('/docs') }}" target="_blank" rel="noopener">Documentação ↗</a></footer>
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
