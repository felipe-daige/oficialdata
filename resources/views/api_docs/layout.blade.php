{{--
    Casca da documentação pública em `api.oficialdata.com.br`.

    🔴 **Sem sessão, de propósito.** Esta casca não chama `csrf_token()` nem inclui o
    `partials.tracking-base` — os dois iniciam sessão/cookie, e o host da API existe justamente
    para NÃO ter cookie. Uma linha de CSRF aqui faria o Laravel gravar o cookie de sessão no
    subdomínio da API, que é o desfecho que o `RestringeHostApi` foi escrito para impedir.

    🔴 **O `@vite` continua, e não é resíduo.** A view de cada fonte
    (`autenticado/apis/doc.blade.php`) é compartilhada com a área logada e resolve LAYOUT por
    utilitário do Tailwind — grade, espaçamento, sticky. Sem o bundle ela desmonta. O que a
    `partials.estilo` faz é repintar as CORES dele por token; a estrutura continua vindo daqui.
    A ordem importa: o `<style>` da partial vem DEPOIS do `@vite`, senão o utilitário venceria.

    Sem `spa.js`: os `data-link` das views compartilhadas ficam inertes e viram link normal, que é
    o comportamento certo fora da SPA.
--}}
@php
    $urlSite = \App\Support\Marca::url();
    $urlDocs = \App\Support\Marca::urlApi('/docs');
    $urlGuia = \App\Support\Marca::urlApi('/guia');
    $marca = \App\Support\Marca::nome();
    $atual = rtrim(request()->path(), '/');
@endphp
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    @include('partials.theme-head')

    <title>{{ $seo['title'] ?? 'Documentação da API — '.$marca }}</title>
    <meta name="description" content="{{ $seo['description'] ?? 'Endpoints, parâmetros, envelope de resposta e códigos de erro da API de consultas do '.$marca.'.' }}">
    <link rel="canonical" href="{{ $seo['canonical'] ?? url()->current() }}">
    <meta name="robots" content="index,follow">

    <link rel="icon" type="image/png" sizes="256x256" href="{{ asset('binary_files/logo/oficialdata-icon-256.png') }}">

    <meta property="og:type" content="website">
    <meta property="og:site_name" content="{{ $marca }}">
    <meta property="og:locale" content="pt_BR">
    <meta property="og:url" content="{{ $seo['canonical'] ?? url()->current() }}">
    <meta property="og:title" content="{{ $seo['title'] ?? 'Documentação da API — '.$marca }}">
    <meta property="og:description" content="{{ $seo['description'] ?? 'Endpoints, parâmetros e envelope da API de consultas.' }}">

    {{-- Portão do sistema de movimento. Inline e antes do CSS: os estados de repouso
         (`[data-motion-reveal]` nasce em `opacity: 0`) só valem sob `html.motion-js`, e
         escrever a classe depois faria o conteúdo aparecer e sumir. Sem JS nada fica invisível. --}}
    <script>document.documentElement.classList.add('motion-js');</script>

    @vite(['resources/css/app.css', 'resources/js/motion.js'])

    @include('api_docs.partials.estilo')
</head>
<body class="docs docs-repaint antialiased">

    <header class="docs-top">
        <div class="docs-top__in">
            <a href="{{ $urlDocs }}" class="docs-brand">
                <img src="{{ \App\Support\PdfReport::logoDataUri() }}" alt="" width="28" height="28" decoding="async" fetchpriority="high" data-motion-critico>
                <b>{{ $marca }}</b>
                {{-- Some no celular: a 390px marca + versão + quatro links não cabem, e a versão é
                     a informação mais dispensável do cabeçalho (está no `Base:` da página e no
                     `header.api_version` de toda resposta). --}}
                <span class="docs-ver hidden sm:inline">API {{ config('api.versao', 'v1') }}</span>
            </a>

            <nav class="docs-nav" aria-label="Documentação da API">
                <x-theme-toggle />
                <div class="docs-nav__links">
                <a href="{{ \App\Support\Marca::urlApi('/docs/precos.pdf') }}" class="docs-nav__precos">Preços em PDF</a>
                <a href="{{ $urlGuia }}" class="docs-nav__guia" @if ($atual === 'guia') aria-current="page" @endif>Guia</a>
                <a href="{{ $urlDocs }}" class="docs-nav__referencia" @if (str_starts_with($atual, 'docs')) aria-current="page" @endif>Referência</a>
                <a href="{{ \App\Support\Marca::urlApi('/openapi.json') }}" class="docs-nav__openapi">OpenAPI</a>
                </div>
                <a href="{{ $urlSite }}/app/apis/tokens" class="docs-cta">Criar token</a>
            </nav>
        </div>
    </header>

    <main>
        {{-- Faixa opcional acima do conteúdo. Existe para a página de uma fonte poder qualificar o
             preço que a view compartilhada mostra: fora do login não há `user_id`, então o valor
             renderizado é o de TABELA, e deixá-lo sem rótulo contradiria a fatura de quem assina. --}}
        @if (! empty($avisoTopo))
            <div class="docs-aviso">
                <p>{!! $avisoTopo !!}</p>
            </div>
        @endif

        @include($view)
    </main>

    <footer class="docs-foot">
        <div class="docs-foot__in">
            <span>&copy; {{ date('Y') }} {{ $marca }}</span>
            <a href="{{ $urlGuia }}">Guia de integração</a>
            <a href="{{ $urlSite }}">Site</a>
            <a href="{{ $urlSite }}/apis">Catálogo de consultas</a>
            <a href="{{ $urlSite }}/termos">Termos</a>
            <a href="{{ $urlSite }}/privacidade">Privacidade</a>
            <a href="mailto:{{ \App\Support\Marca::emailSuporte() }}">{{ \App\Support\Marca::emailSuporte() }}</a>
        </div>
    </footer>

</body>
</html>
