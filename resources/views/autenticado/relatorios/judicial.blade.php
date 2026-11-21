<link rel="stylesheet" href="/css/relatorio-judicial.css?v={{ filemtime(public_path('css/relatorio-judicial.css')) }}">
<link rel="stylesheet" href="/css/relatorios.css?v={{ filemtime(public_path('css/relatorios.css')) }}">
<x-abas-produto familia="relatorios" atual="novo" />
<div id="judicial-page" class="judicial-pagina" data-spa-init="initRelatorioJudicial" data-judicial-contexto="{{ $dossieContexto }}">
    <header class="judicial-cabecalho">
        <a href="{{ route('app.relatorios.index') }}" data-link class="judicial-voltar">← Relatórios</a>
        <div class="judicial-titulo-linha"><h1>Relatório Judicial</h1><span class="judicial-selo" style="background-color:#eff6ff;color:#1e4679">Acesso administrativo</span></div>
        <p>Três profundidades de análise. Escolha o escopo no mapa e confira o orçamento antes de contratar.</p>
    </header>

    @include('autenticado.relatorios._judicial-configurador')
</div>
<script src="/js/relatorio-judicial.js?v={{ filemtime(public_path('js/relatorio-judicial.js')) }}"></script>
