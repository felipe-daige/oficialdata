<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light dark">
    <meta name="theme-color" content="#102642">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    @include('partials.modulos-estudio')
    <script defer src="/js/estudio-titulos.js?v={{ filemtime(public_path('js/estudio-titulos.js')) }}"></script>
    <script defer src="/js/estudio-identidade.js?v={{ filemtime(public_path('js/estudio-identidade.js')) }}"></script>
    <script defer src="/js/estudio-paginacao.js?v={{ filemtime(public_path('js/estudio-paginacao.js')) }}"></script>
    <script defer src="/js/estudio-esqueleto.js?v={{ filemtime(public_path('js/estudio-esqueleto.js')) }}"></script>
    <script data-relogio-cota="{{ json_encode(\App\Support\Consultas\ContadorCota::relogioEstudio(auth()->user())) }}" src="/js/estudio-relogio-cota.js?v={{ filemtime(public_path('js/estudio-relogio-cota.js')) }}" defer></script>
    <script defer src="/js/consulta-cota.js?v={{ filemtime(public_path('js/consulta-cota.js')) }}"></script>
    <link rel="stylesheet" href="/css/consulta-cota.css?v={{ filemtime(public_path('css/consulta-cota.css')) }}">
    <script defer src="/js/estudio-consumo.js?v={{ filemtime(public_path('js/estudio-consumo.js')) }}"></script>
    <script defer src="/js/estudio-navegacao.js?v={{ filemtime(public_path('js/estudio-navegacao.js')) }}"></script>
    <script defer data-estilo="/css/estudio-paineis.css?v={{ filemtime(public_path('css/estudio-paineis.css')) }}" src="/js/estudio-esqueleto-paineis.js?v={{ filemtime(public_path('js/estudio-esqueleto-paineis.js')) }}"></script>
    <title>Processos, Estúdio OficialData</title>
    <link rel="stylesheet" href="/css/estudio-base.css?v={{ filemtime(public_path('css/estudio-base.css')) }}">
    <link rel="stylesheet" href="/css/estudio.css?v={{ filemtime(public_path('css/estudio.css')) }}">
    <link rel="stylesheet" href="/css/estudio-processos.css?v={{ filemtime(public_path('css/estudio-processos.css')) }}">
    <link id="ajustesProcessos" rel="stylesheet" href="/css/estudio-processos-ajustes.css?v={{ filemtime(public_path('css/estudio-processos-ajustes.css')) }}">
    <script id="dados-estudio" type="application/json">{!! Illuminate\Support\Js::encode($dados) !!}</script>
    <link rel="stylesheet" href="/css/estudio-navegacao.css?v={{ filemtime(public_path('css/estudio-navegacao.css')) }}">
    <link rel="stylesheet" href="/css/estudio-identidade.css?v={{ filemtime(public_path('css/estudio-identidade.css')) }}">
    <link rel="stylesheet" href="/css/estudio-esqueleto.css?v={{ filemtime(public_path('css/estudio-esqueleto.css')) }}">
    <link rel="stylesheet" href="/css/estudio-gaveta.css?v={{ filemtime(public_path('css/estudio-gaveta.css')) }}">
    <link rel="stylesheet" href="/css/estudio-ficha-partes.css?v={{ filemtime(public_path('css/estudio-ficha-partes.css')) }}">
    <link rel="stylesheet" href="/css/estudio-processo-gaveta.css?v={{ filemtime(public_path('css/estudio-processo-gaveta.css')) }}">
    <link rel="stylesheet" href="/css/estudio-proximo-passo.css?v={{ filemtime(public_path('css/estudio-proximo-passo.css')) }}">
    <link rel="stylesheet" href="/css/estudio-modos.css?v={{ filemtime(public_path('css/estudio-modos.css')) }}">
    <script src="/js/estudio-rodape-preco.js?v={{ filemtime(public_path('js/estudio-rodape-preco.js')) }}" defer></script>
    <script src="/js/estudio-pedido.js?v={{ filemtime(public_path('js/estudio-pedido.js')) }}" defer></script>
    <script src="/js/estudio-gaveta.js?v={{ filemtime(public_path('js/estudio-gaveta.js')) }}" defer></script>
    <script src="/js/estudio-modos.js?v={{ filemtime(public_path('js/estudio-modos.js')) }}" defer></script>
    <link rel="stylesheet" href="/css/estudio-adicionar-alvo.css?v={{ filemtime(public_path('css/estudio-adicionar-alvo.css')) }}">
    <script type="module" src="/js/estudio-adicionar-alvo.js?v={{ filemtime(public_path('js/estudio-adicionar-alvo.js')) }}"></script>
    <meta name="finalidade-min" content="{{ (int) config('advocacia.sensivel.finalidade_min', 10) }}">
    @include('partials.motivo-atalhos')
    <link rel="stylesheet" href="/css/finalidade-contador.css?v={{ filemtime(public_path('css/finalidade-contador.css')) }}">
    <script src="/js/finalidade-contador.js?v={{ filemtime(public_path('js/finalidade-contador.js')) }}" defer></script>
    <script src="/js/estudio-proximo-passo.js?v={{ filemtime(public_path('js/estudio-proximo-passo.js')) }}" defer></script>
    <script src="/js/estudio-processo-gaveta.js?v={{ filemtime(public_path('js/estudio-processo-gaveta.js')) }}" defer></script>
    @if (\App\Http\Controllers\Dashboard\EstudioController::liberado() && ! app(\App\Support\AccountContext::class)->isReadOnly())
        <script src="/js/estudio-tarefa.js?v={{ filemtime(public_path('js/estudio-tarefa.js')) }}" defer></script>
    @endif
    <script src="/js/estudio-processos.js?v={{ filemtime(public_path('js/estudio-processos.js')) }}" defer></script>
</head>
<body>
    <x-estudio.sidebar />
    <x-estudio.header />
    <main>
        <nav id="appbar" aria-label="Processos">
            <div class="sectionNav odAbas"></div>
            <a href="#alertas" class="prefs odAba" aria-label="OAB e Alertas" title="OAB e Alertas">
                <span>OAB e Alertas</span><span class="tiny">Alertas</span>
            </a>
        </nav>
        <section id="content" aria-label="Área de trabalho">
            <noscript>Ative o JavaScript ou <a href="{{ route('app.processos.index') }}">abra a versão atual de Processos</a>.</noscript>
        </section>
    </main>
    <div id="sectionState" role="status" hidden></div>
    <div id="toast" role="status" hidden></div>
    <template id="recursos-processos">
        <link data-section="caixa" rel="stylesheet" href="/css/estudio-processos-caixa.css?v={{ filemtime(public_path('css/estudio-processos-caixa.css')) }}">
        <span data-section="caixa" data-src="/js/estudio-processos-caixa.js?v={{ filemtime(public_path('js/estudio-processos-caixa.js')) }}"></span>
        <link data-section="carteira" rel="stylesheet" href="/css/estudio-processos-carteira.css?v={{ filemtime(public_path('css/estudio-processos-carteira.css')) }}">
        <span data-section="carteira" data-src="/js/estudio-processos-carteira.js?v={{ filemtime(public_path('js/estudio-processos-carteira.js')) }}"></span>
        <link data-section="busca" rel="stylesheet" href="/css/estudio-processos-busca.css?v={{ filemtime(public_path('css/estudio-processos-busca.css')) }}">
        <link data-section="fontes" rel="stylesheet" href="/css/estudio-processos-fontes.css?v={{ filemtime(public_path('css/estudio-processos-fontes.css')) }}">
        <span data-section="fontes" data-src="/js/estudio-processos-fontes.js?v={{ filemtime(public_path('js/estudio-processos-fontes.js')) }}"></span>
        <link data-section="detalhes" rel="stylesheet" href="/css/estudio-processos-detalhes.css?v={{ filemtime(public_path('css/estudio-processos-detalhes.css')) }}">
        <span data-section="detalhes" data-src="/js/estudio-processos-detalhes.js?v={{ filemtime(public_path('js/estudio-processos-detalhes.js')) }}"></span>
        <link data-section="calculos" rel="stylesheet" href="/css/estudio-processos-calculos.css?v={{ filemtime(public_path('css/estudio-processos-calculos.css')) }}">
        <span data-section="calculos" data-src="/js/estudio-processos-calculos.js?v={{ filemtime(public_path('js/estudio-processos-calculos.js')) }}"></span>
        <link data-section="agenda" rel="stylesheet" href="/css/estudio-processos-agenda.css?v={{ filemtime(public_path('css/estudio-processos-agenda.css')) }}">
        <span data-section="agenda" data-src="/js/estudio-processos-agenda.js?v={{ filemtime(public_path('js/estudio-processos-agenda.js')) }}"></span>
    </template>
</body>
</html>
