<nav class="portal-docs-nav" aria-label="Documentação da API">
    <a href="{{ \App\Support\Api\PortalApi::url('/documentacao') }}" @if(request()->routeIs('portal.api.documentacao')) aria-current="page" @endif>Referência da API</a>
    <a href="{{ \App\Support\Api\PortalApi::url('/documentacao/guia') }}" @if(request()->routeIs('portal.api.documentacao.guia')) aria-current="page" @endif>Guia de integração</a>
    <a href="{{ \App\Support\Marca::urlApi('/openapi.json') }}" target="_blank" rel="noopener">OpenAPI ↗</a>
    <a href="{{ \App\Support\Marca::urlApi('/docs/precos.pdf') }}" target="_blank" rel="noopener">Preços em PDF ↗</a>
</nav>
<div class="portal-docs docs docs-repaint">
    @include($documentacaoView)
</div>
