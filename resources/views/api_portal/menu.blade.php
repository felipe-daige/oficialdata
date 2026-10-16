@php
    $itensPortal = [
        ['portal.api.inicio', '/', 'Visão geral', 'M3 3h7v7H3zM14 3h7v7h-7zM3 14h7v7H3zM14 14h7v7h-7z'],
        ['portal.api.catalogo', '/catalogo', 'APIs e preços', 'M4 4h16v16H4zM4 10h16M10 10v10'],
        ['portal.api.tokens', '/tokens', 'Tokens', 'M14 7a4 4 0 1 0 0 8 4 4 0 0 0 0-8ZM10 11H3v5h3v-2h4'],
        ['portal.api.chamadas', '/chamadas', 'Chamadas', 'M4 7h16m-4-4 4 4-4 4M20 17H4m4-4-4 4 4 4'],
        ['portal.api.webhook', '/webhook', 'Webhook', 'M8 5H5v6m0-3a7 7 0 1 1 0 8M12 8v4l3 2'],
    ];
    if ($portalContexto->isOwner()) {
        $itensPortal[] = ['portal.api.saldo', '/saldo', 'Saldo e extrato', 'M3 6h18v14H3zM3 6l14-3v3M16 11h5v5h-5z'];
    }
    $itensPortal[] = ['docs', '/docs', 'Documentação', 'M4 3h12l4 4v14H4zM15 3v5h5M8 12h8M8 16h8'];
    $itensPortal[] = ['portal.api.suporte', '/suporte', 'Suporte', 'M4 13v-1a8 8 0 0 1 16 0v5h-4v-6h4M4 11h4v6H4zM20 17v2h-6'];
@endphp
@if($lateral ?? false)
<div class="portal-menu-lateral">
@else
<nav class="portal-nav" aria-label="Navegação da API">
@endif
    @foreach($itensPortal as [$rotaPortal, $caminhoPortal, $nomePortal, $iconePortal])
        @php
            $externoPortal = $rotaPortal === 'docs';
            $ativoPortal = request()->routeIs($rotaPortal) || ($rotaPortal === 'portal.api.catalogo' && request()->routeIs('portal.api.doc'));
            $urlPortal = $externoPortal ? \App\Support\Marca::urlApi('/docs') : \App\Support\Api\PortalApi::url($caminhoPortal);
        @endphp
        @if($lateral ?? false)
            <x-sidebar.item :href="$urlPortal" :class="$ativoPortal ? 'sidebar__item--active' : ''" :aria-current="$ativoPortal ? 'page' : null" :target="$externoPortal ? '_blank' : null" :rel="$externoPortal ? 'noopener' : null">
                <x-slot:icon><svg class="sidebar__item-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $iconePortal }}"/></svg></x-slot:icon>
                {{ $nomePortal }}@if($nomePortal === 'Webhook')<small class="portal-em-breve">Em breve</small>@endif
            </x-sidebar.item>
        @else
            <a href="{{ $urlPortal }}" @if($ativoPortal) aria-current="page" @endif @if($externoPortal) target="_blank" rel="noopener" @endif><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $iconePortal }}"/></svg>{{ $nomePortal }}@if($nomePortal === 'Webhook')<small>Em breve</small>@endif</a>
        @endif
    @endforeach
@if($lateral ?? false)
</div>
@else
</nav>
@endif
