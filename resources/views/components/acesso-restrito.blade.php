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
           aria-label="Pedir Acesso a {{ $nome }}"><svg class="zapFino" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 2.5a9.5 9.5 0 0 0-8.2 14.3L2.6 21.4l4.7-1.2A9.5 9.5 0 1 0 12 2.5Z"/><path d="M8.74 6.86h.55c.28 0 .46.1.61.47l1.04 2.43c.1.26.08.45-.1.69l-.84 1.03c-.15.17-.17.3-.06.49a7.3 7.3 0 0 0 3.89 3.31c.2.07.35.05.48-.13l1.1-1.36c.17-.22.36-.25.63-.13l2.23 1.07c.32.16.4.25.39.48-.03 1.51-.8 2.33-2.35 2.74-1.48.37-4.18-.85-5.86-2.28-1.61-1.38-3.55-3.88-3.55-5.81 0-1.17.52-2.08 1.17-2.71.19-.19.42-.29.67-.29Z"/></svg><span>Pedir<i> Acesso</i></span></a>
    </span>
@endif
