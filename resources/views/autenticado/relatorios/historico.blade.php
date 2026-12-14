<x-abas-pagina familia="relatorios" atual="historico" :cabecalho="false" class="px-4 pt-4 sm:px-6" />
<link rel="stylesheet" href="/css/relatorios.css?v={{ filemtime(public_path('css/relatorios.css')) }}">

<div id="relatorios-container">
    <div class="rel-wrap rel-wrap--historico">
        <header class="rel-hero">
            <div class="rel-hero__conteudo">
                <h1 class="rel-titulo">Histórico de Relatórios</h1>
                <p class="rel-sub">Acompanhe seus pedidos e baixe os relatórios da sua conta.</p>
            </div>
            <a class="rel-btn rel-btn--primario" href="{{ route('app.relatorios.index') }}" data-link data-no-active>Novo relatório <span aria-hidden="true">→</span></a>
        </header>

        <section class="rel-card" aria-labelledby="rel-filtros-titulo">
            <div class="rel-secao-topo"><h2 id="rel-filtros-titulo">Filtros</h2></div>
            <form method="GET" data-filtros-auto action="{{ route('app.relatorios.historico') }}" data-mobile-filters data-mobile-filters-native>
                <div class="rel-historico-filtros">
                    <div class="rel-campo"><label for="rel-hist-busca">Nome ou CPF/CNPJ</label><input id="rel-hist-busca" name="busca" value="{{ $filtros['busca'] ?? '' }}" maxlength="100" placeholder="Buscar relatório..."></div>
                    <div class="rel-campo"><label for="rel-hist-tipo">Relatório</label><select id="rel-hist-tipo" name="tipo"><option value="">Todos os relatórios</option>@foreach($tipos as $tipo => $rotulo)<option value="{{ $tipo }}" @selected(($filtros['tipo'] ?? '') === $tipo)>{{ $rotulo }}</option>@endforeach</select></div>
                    <div class="rel-campo"><label for="rel-hist-status">Situação</label><select id="rel-hist-status" name="status"><option value="">Todas as situações</option>@foreach(['fila' => 'Na fila', 'processando' => 'Processando', 'aguardando_dados' => 'Aguardando dados', 'pronto' => 'Pronto', 'falhou' => 'Falhou'] as $status => $rotulo)<option value="{{ $status }}" @selected(($filtros['status'] ?? '') === $status)>{{ $rotulo }}</option>@endforeach</select></div>
                    <div class="rel-campo"><label for="rel-hist-inicio">Data inicial</label><input id="rel-hist-inicio" type="date" name="data_inicio" value="{{ $filtros['data_inicio'] ?? '' }}"></div>
                    <div class="rel-campo"><label for="rel-hist-fim">Data final</label><input id="rel-hist-fim" type="date" name="data_fim" value="{{ $filtros['data_fim'] ?? '' }}"></div>
                </div>
                <div class="rel-secao-topo rel-historico-filtro-acoes">
                    <p class="rel-ajuda">{{ $paginacao->total() }} relatório{{ $paginacao->total() === 1 ? '' : 's' }} encontrado{{ $paginacao->total() === 1 ? '' : 's' }}</p>
                    <div class="rel-historico-acoes"><button class="rel-btn rel-btn--primario" type="submit">Filtrar</button><a class="rel-btn rel-btn--secundario" href="{{ route('app.relatorios.historico') }}" data-link>Limpar</a></div>
                </div>
            </form>
        </section>

        <section class="rel-card" aria-labelledby="rel-historico-titulo">
            <div class="rel-secao-topo"><h2 id="rel-historico-titulo">Seus relatórios</h2><a class="rel-btn rel-btn--secundario" href="/app/arquivos" data-link>Meus Arquivos <span aria-hidden="true">↗</span></a></div>
            @if(empty($historico) && array_filter($filtros))
                <div class="rel-vazio"><strong>Nenhum relatório encontrado</strong><p>Ajuste os filtros para encontrar seus pedidos.</p></div>
            @else
                @include('autenticado.relatorios._historico-tabela', ['paginaHistorico' => true])
            @endif
            {{ $paginacao->links() }}
        </section>
    </div>
</div>
