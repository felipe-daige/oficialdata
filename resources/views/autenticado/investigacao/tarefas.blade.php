@extends('autenticado.investigacao._painel-estudio', ['titulo' => 'Tarefas'])

@section('acao')
    <a class="odBotao principal" id="add" href="{{ route('app.tarefas.create') }}" aria-label="Nova tarefa"><span data-icon="plus"></span>Nova<span class="studioWide">tarefa</span></a>
@endsection

@section('resumo')
    <b>{{ $resumo['abertas'] }}</b> em aberto · <b>{{ $resumo['atrasadas'] }}</b> em atraso
@endsection

@section('painel')
    <form class="reportFilters linhaUnica" action="{{ route('app.tarefas.index') }}" method="get">
        <input type="hidden" name="estudio" value="1">
        <label class="search">
            <span data-icon="busca"></span>
            <input type="search" name="busca" aria-label="Buscar tarefa" placeholder="Buscar tarefa" maxlength="150" value="{{ $filtros['busca'] ?? '' }}">
        </label>
        <select name="aba" aria-label="Responsável">
            <option value="minhas" @selected($aba === 'minhas')>Minhas tarefas</option>
            <option value="equipe" @selected($aba === 'equipe')>Toda a equipe</option>
        </select>
        <select name="status" aria-label="Situação">
            @foreach(['abertas' => 'Em aberto', 'atrasadas' => 'Em atraso', 'todas' => 'Todas as situações'] + \App\Models\ColaboracaoAssunto::STATUS as $valor => $nome)
                <option value="{{ $valor }}" @selected($status === $valor)>{{ $nome }}</option>
            @endforeach
        </select>
        <div class="flex">
            <button class="odBotao">Filtrar</button>
            <a href="{{ route('app.tarefas.index', ['estudio' => 1]) }}" class="odLink">Limpar</a>
        </div>
    </form>
    <div class="reportList">
        @forelse($assuntos as $tarefa)
            <article>
                <div>
                    <b>{{ $tarefa->titulo }}</b>
                    <small @if($tarefa->responsavel) data-titulo-estudio @endif>{{ $tarefa->responsavel?->name ?? 'Pessoa removida' }}</small>
                </div>
                <div>
                    {{ \App\Models\ColaboracaoAssunto::STATUS[$tarefa->status] }}
                    <small>{{ $tarefa->atrasada() ? 'Em atraso · ' : '' }}{{ $tarefa->prazo?->format('d/m/Y') ?? 'Sem prazo' }}</small>
                </div>
                <a class="odBotao" href="{{ route('app.tarefas.show', $tarefa->id) }}">Abrir tarefa</a>
            </article>
        @empty
            @if(($filtros['busca'] ?? '') !== '' || $aba !== 'minhas' || $status !== 'abertas')
                <od-vazio class="odVazio" data-icone="busca" data-titulo="Nenhuma Tarefa Encontrada"
                    data-frase="Veja as tarefas em aberto para começar outra busca.">
                    <a class="odBotao" href="{{ route('app.tarefas.index', ['estudio' => 1]) }}">Limpar Filtros</a>
                </od-vazio>
            @else
                <od-vazio class="odVazio" data-icone="tarefa" data-titulo="Nenhuma Tarefa em Aberto"
                    data-frase="Crie uma tarefa para organizar seu próximo passo.">
                    <a class="odBotao principal" href="{{ route('app.tarefas.create') }}">Nova Tarefa</a>
                </od-vazio>
            @endif
        @endforelse
    </div>
    <x-estudio.paginacao :lista="$assuntos" />
@endsection
