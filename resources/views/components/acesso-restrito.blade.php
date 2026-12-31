@props(['nome', 'oferta' => null])

@php($oferta ??= \App\Support\FonteSensivel::ofertaRestrita($nome))
@if($oferta['estado'] === 'restrita')
    @once
        <link rel="stylesheet" href="/css/acesso-restrito.css?v={{ filemtime(public_path('css/acesso-restrito.css')) }}">
    @endonce
    <span class="odAcessoRestrito">
        <span class="odChip neutro">
            <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M5 11h14v10H5Z M8 11V7a4 4 0 0 1 8 0v4"/></svg>
            Restrita
        </span>
        <a class="odBotao" href="{{ $oferta['pedir_acesso_url'] }}" target="_blank" rel="noopener"
           aria-label="Pedir Acesso a {{ $nome }}"><x-landing.icone-whatsapp /><span>Pedir Acesso</span></a>
    </span>
@endif
