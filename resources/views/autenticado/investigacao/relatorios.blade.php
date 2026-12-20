@extends('autenticado.investigacao._painel-estudio', ['titulo' => 'Relatórios', 'descricao' => 'Acompanhe seus pedidos e baixe os relatórios disponíveis.'])

@section('acao')
    <a class="primary" id="add" href="{{ route('app.relatorios.index') }}" aria-label="Novo relatório">
        <span data-icon="plus"></span>Novo<span class="pc">relatório</span>
    </a>
@endsection

@section('resumo')
    <b>{{ $paginacao->total() }}</b> {{ $paginacao->total() === 1 ? 'pedido' : 'pedidos' }}
@endsection

@section('painel')
    <form class="reportFilters" method="get" action="{{ route('app.relatorios.historico') }}">
        <input type="hidden" name="estudio" value="1">
        <label class="search">
            <span data-icon="busca"></span>
            <input type="search" name="busca" aria-label="Nome, CPF ou CNPJ" placeholder="Nome, CPF ou CNPJ" maxlength="100" value="{{ $filtros['busca'] ?? '' }}">
        </label>
        <select name="tipo" aria-label="Tipo de relatório">
            <option value="">Todos os relatórios</option>
            @foreach($tipos as $tipo => $nome)
                <option value="{{ $tipo }}" @selected(($filtros['tipo'] ?? '') === $tipo)>{{ $nome }}</option>
            @endforeach
        </select>
        <select name="status" aria-label="Situação">
            <option value="">Todas as situações</option>
            @foreach(['fila' => 'Na fila', 'processando' => 'Processando', 'aguardando_dados' => 'Aguardando dados', 'vigiando' => 'Em acompanhamento', 'pronto' => 'Pronto', 'falhou' => 'Falhou'] as $status => $nome)
                <option value="{{ $status }}" @selected(($filtros['status'] ?? '') === $status)>{{ $nome }}</option>
            @endforeach
        </select>
        <label>De <input type="date" name="data_inicio" value="{{ $filtros['data_inicio'] ?? '' }}"></label>
        <label>Até <input type="date" name="data_fim" value="{{ $filtros['data_fim'] ?? '' }}"></label>
        <div class="flex">
            <button class="primary">Filtrar</button>
            @if(array_filter($filtros))
                <a href="{{ route('app.relatorios.historico', ['estudio' => 1]) }}">Limpar</a>
            @endif
        </div>
    </form>
    <div class="reportList">
        @forelse($historico as $pedido)
            <article>
                <div class="reportTarget">
                    <span class="ico" data-icon="doc"></span>
                    <div>
                        <h2>{{ $pedido['nome'] ?: $pedido['documento'] }}</h2>
                        <small>{{ $pedido['tipo_rotulo'] }} @if($pedido['nome']) · {{ $pedido['documento'] }} @endif</small>
                    </div>
                </div>
                <div>
                    <b>{{ $pedido['arquivo_expirado'] ? 'PDF expirado' : $pedido['rotulo'] }}</b>
                    <small>{{ $pedido['pedido_em'] }} · {{ $pedido['preco_label'] }}</small>
                    @if($pedido['estornado'])<small>Valor devolvido</small>@endif
                    @if($pedido['cobertura_parcial'])<small>Entrega parcial</small>@endif
                </div>
                <div class="reportActions">
                    <a href="{{ route('app.relatorios.index', ['pedido' => $pedido['id']]) }}">{{ $pedido['aberto'] ? 'Acompanhar' : 'Ver pedido' }}</a>
                    @if($pedido['download_url'])
                        <a class="secondary" href="{{ $pedido['download_url'] }}" target="_blank" rel="noopener"><span data-icon="download"></span>Baixar PDF</a>
                    @endif
                </div>
            </article>
        @empty
            <div class="empty">
                <h2>{{ array_filter($filtros) ? 'Nenhum relatório encontrado' : 'Você ainda não pediu relatórios' }}</h2>
                @unless(array_filter($filtros))<a class="primary" href="{{ route('app.relatorios.index') }}">Escolher relatório</a>@endunless
            </div>
        @endforelse
    </div>
    <x-estudio.paginacao :lista="$paginacao" />
@endsection
