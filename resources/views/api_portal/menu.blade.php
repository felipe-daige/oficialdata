@php
    $itensPortal = [
        ['portal.api.inicio', '/', 'Visão geral', '◫'],
        ['portal.api.catalogo', '/catalogo', 'APIs e preços', '⊞'],
        ['portal.api.tokens', '/tokens', 'Tokens', '⌘'],
        ['portal.api.chamadas', '/chamadas', 'Chamadas', '↔'],
        ['portal.api.webhook', '/webhook', 'Webhook', '↗'],
    ];
@endphp
<nav class="portal-nav" aria-label="Navegação da API">
    @foreach($itensPortal as [$rotaPortal, $caminhoPortal, $nomePortal, $iconePortal])
        <a href="{{ \App\Support\Api\PortalApi::url($caminhoPortal) }}" @if(request()->routeIs($rotaPortal) || ($rotaPortal === 'portal.api.catalogo' && request()->routeIs('portal.api.doc'))) aria-current="page" @endif><span aria-hidden="true">{{ $iconePortal }}</span>{{ $nomePortal }}@if($nomePortal === 'Webhook')<small>Em breve</small>@endif</a>
    @endforeach
    <div class="portal-nav-divider"></div>
    @if($portalContexto->isOwner())
        <a href="{{ \App\Support\Api\PortalApi::url('/saldo') }}" @if(request()->routeIs('portal.api.saldo')) aria-current="page" @endif><span aria-hidden="true">◇</span>Saldo e extrato</a>
    @endif
    <a href="{{ \App\Support\Marca::urlApi('/docs') }}" target="_blank" rel="noopener"><span aria-hidden="true">≡</span>Documentação <span class="portal-external" aria-hidden="true">↗</span></a>
    <a href="{{ \App\Support\Api\PortalApi::url('/suporte') }}" @if(request()->routeIs('portal.api.suporte')) aria-current="page" @endif><span aria-hidden="true">?</span>Suporte</a>
</nav>
