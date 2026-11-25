@php($indoParaApi = $espaco === 'api')
<!DOCTYPE html>
<html lang="pt-BR" data-espaco="{{ $espaco }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow">
    <meta name="referrer" content="no-referrer">
    <title>{{ $indoParaApi ? 'Abrindo o espaço API' : 'Abrindo a plataforma' }} | OficialData</title>
    @include('partials.theme-head')
    @if($indoParaApi)
        <x-api-favicon />
    @else
        <link rel="icon" href="{{ asset('binary_files/logo/oficialdata-icon-256.png') }}">
    @endif
    <link rel="stylesheet" href="{{ asset('css/tipografia.css') }}?v={{ filemtime(public_path('css/tipografia.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/espaco-transicao.css') }}?v={{ filemtime(public_path('css/espaco-transicao.css')) }}">
    <script src="{{ asset('js/espaco-transicao.js') }}?v={{ filemtime(public_path('js/espaco-transicao.js')) }}" defer></script>
</head>
<body>
    <main class="transicao" aria-labelledby="transicao-titulo">
        <header class="transicao__header">
            <span class="transicao__marca"><img src="{{ asset('binary_files/logo/oficialdata-icon-256.png') }}" width="32" height="32" alt="">OficialData</span>
            <x-theme-toggle />
        </header>
        <section class="transicao__conteudo">
            <div class="transicao__caminho" aria-hidden="true">
                <span class="transicao__espaco {{ $indoParaApi ? '' : 'transicao__espaco--destino' }}">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="3" y="4" width="18" height="16" rx="3"/><path d="M3 9h18M9 9v11"/></svg>
                </span>
                <span class="transicao__conexao"><span></span></span>
                <span class="transicao__espaco {{ $indoParaApi ? 'transicao__espaco--destino' : '' }}"><x-icone-api /></span>
            </div>
            <h1 id="transicao-titulo">{{ $indoParaApi ? 'Abrindo o espaço API' : 'Abrindo a plataforma' }}</h1>
            <p class="transicao__status" role="status" data-transicao-status>Só um instante.</p>
            <div class="transicao__fallback">
                @if(isset($token))
                    <form method="POST" action="{{ \App\Support\Api\PortalApi::url('/conectar') }}" id="conectar-api">
                        <input type="hidden" name="token" value="{{ $token }}">
                        <input type="hidden" name="estado" value="{{ $estado }}">
                        <button class="transicao__continuar" type="submit">Continuar para o espaço API <span aria-hidden="true">→</span></button>
                    </form>
                @else
                    <a class="transicao__continuar" data-transicao-destino href="{{ $destino }}">Continuar para {{ $indoParaApi ? 'o espaço API' : 'a plataforma' }} <span aria-hidden="true">→</span></a>
                @endif
                <noscript><p class="transicao__ajuda">Clique em Continuar para entrar.</p></noscript>
            </div>
        </section>
    </main>
</body>
</html>
