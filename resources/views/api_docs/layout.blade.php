{{--
    Casca da documentação pública em `api.oficialdata.com.br`.

    Documentação pública sem sessão: não chama `csrf_token()` nem inclui tracking que
    inicie cookie. O portal autenticado na raiz do mesmo host tem rotas web próprias desde
    16/10/2026; isso não adiciona sessão à documentação nem autentica `/v1` pelo navegador.

    🔴 **O Vite continua, e não é resíduo.** A view de cada fonte
    (`autenticado/apis/doc.blade.php`) é compartilhada com a área logada e resolve LAYOUT por
    utilitário do Tailwind — grade, espaçamento, sticky. Sem o bundle ela desmonta. O que a
    `partials.estilo` faz é repintar as CORES dele por token; a estrutura continua vindo daqui.
    A ordem importa: o `<style>` da partial vem DEPOIS do Vite, senão o utilitário venceria.

    Sem `spa.js`: os `data-link` das views compartilhadas ficam inertes e viram link normal, que é
    o comportamento certo fora da SPA.
--}}
@php
    // O módulo e a fonte exigem a mesma origem da documentação. O clone mantém
    // a configuração de assets do site e do painel intacta.
    $viteDocs = (clone app(\Illuminate\Foundation\Vite::class))
        ->createAssetPathsUsing(static fn (string $path) => '/'.ltrim($path, '/'));
    $urlSite = \App\Support\Marca::url();
    $urlDocs = \App\Support\Marca::urlApi('/docs');
    $urlGuia = \App\Support\Marca::urlApi('/guia');
    $marca = \App\Support\Marca::nome();
    $ogImage = \App\Support\Marca::url('/images/og/oficialdata-api-20261018-hq.png');
    $ogImageAlt = 'OficialData API, Dados oficiais. Na sua aplicação.';
@endphp
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    @include('partials.theme-head', ['themeScriptUrl' => '/js/theme.js'])

    <title>{{ $seo['title'] ?? 'Documentação da API: '.$marca }}</title>
    <meta name="description" content="{{ $seo['description'] ?? 'Endpoints, parâmetros, envelope de resposta e códigos de erro da API de consultas do '.$marca.'.' }}">
    <link rel="canonical" href="{{ $seo['canonical'] ?? url()->current() }}">
    <meta name="robots" content="index,follow">

    <x-api-favicon />

    <meta property="og:type" content="website">
    <meta property="og:site_name" content="{{ $marca }}">
    <meta property="og:locale" content="pt_BR">
    <meta property="og:url" content="{{ $seo['canonical'] ?? url()->current() }}">
    <meta property="og:title" content="{{ $seo['title'] ?? 'Documentação da API: '.$marca }}">
    <meta property="og:description" content="{{ $seo['description'] ?? 'Endpoints, parâmetros e envelope da API de consultas.' }}">
    <meta property="og:image" content="{{ $ogImage }}">
    <meta property="og:image:secure_url" content="{{ $ogImage }}">
    <meta property="og:image:type" content="image/png">
    <meta property="og:image:width" content="2400">
    <meta property="og:image:height" content="1260">
    <meta property="og:image:alt" content="{{ $ogImageAlt }}">
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="{{ $seo['title'] ?? 'Documentação da API: '.$marca }}">
    <meta name="twitter:description" content="{{ $seo['description'] ?? 'Endpoints, parâmetros e envelope da API de consultas.' }}">
    <meta name="twitter:image" content="{{ $ogImage }}">
    <meta name="twitter:image:alt" content="{{ $ogImageAlt }}">

    {{-- Portão do sistema de movimento. Inline e antes do CSS: os estados de repouso
         (`[data-motion-reveal]` nasce em `opacity: 0`) só valem sob `html.motion-js`, e
         escrever a classe depois faria o conteúdo aparecer e sumir. Sem JS nada fica invisível. --}}
    <script>document.documentElement.classList.add('motion-js');</script>

    {{ $viteDocs(['resources/css/app.css', 'resources/js/motion.js']) }}
    <link rel="stylesheet" href="/css/tipografia.css?v={{ filemtime(public_path('css/tipografia.css')) }}">

    <link rel="stylesheet" href="/css/navegacao-publica.css?v={{ filemtime(public_path('css/navegacao-publica.css')) }}">
    @include('api_docs.partials.estilo')
    <script src="/js/layout.js?v={{ filemtime(public_path('js/layout.js')) }}" defer></script>
</head>
<body class="docs docs-repaint antialiased">

    @include('landing_page.partials.header', ['headerApi' => true, 'navegacao' => \App\Support\Landing\NavegacaoPublica::api()])

    <main id="app">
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
