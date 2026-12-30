@extends('autenticado.investigacao._painel-estudio', ['titulo' => 'Tarefas'])

@push('painel-head')
    <script defer src="/js/estudio-tarefa.js?v={{ filemtime(public_path('js/estudio-tarefa.js')) }}"></script>
    <script defer src="/js/estudio-tarefas.js?v={{ filemtime(public_path('js/estudio-tarefas.js')) }}"></script>
@endpush

@section('acao')
    @if($podeCriar)
        <button type="button" class="odBotao principal principalEmbaixo" id="add" data-tarefa aria-label="Nova Tarefa" aria-haspopup="dialog"><span data-icon="plus"></span>Nova Tarefa</button>
    @endif
@endsection

@section('painel')
    @php($pilula = fn ($nome) => route('app.tarefas.index', array_filter(['estudio' => 1, 'aba' => $nome, 'busca' => $filtros['busca'] ?? null])))
    <div class="odTopoLista">
        <nav class="odPilulas" aria-label="Tarefas">
            @foreach(['minhas' => ['Minhas', $resumo['minhas']], 'equipe' => ['Da Equipe', $resumo['abertas']], 'concluidas' => ['Concluídas', null]] as $valor => [$nome, $total])
                <a class="odPilula" href="{{ $pilula($valor) }}" @if($aba === $valor) aria-current="true" @endif>{{ $nome }}@if($total !== null) <span class="num">{{ $total }}</span>@endif</a>
            @endforeach
        </nav>
        <form class="search" action="{{ route('app.tarefas.index') }}" method="get" role="search">
            <input type="hidden" name="estudio" value="1">
            <input type="hidden" name="aba" value="{{ $aba }}">
            <span data-icon="busca"></span>
            <input type="search" name="busca" aria-label="Buscar Tarefa" placeholder="Buscar Tarefa" maxlength="150" value="{{ $filtros['busca'] ?? '' }}">
        </form>
    </div>
    <div id="listaTarefas">
        @if($assuntos->isNotEmpty())
            <div class="odItens">
                @foreach($assuntos as $tarefa)
                    @php($prazo = match (true) {
                        ! $tarefa->prazo => 'sem prazo',
                        $tarefa->atrasada() => 'venceu em '.$tarefa->prazo->format('d/m/Y'),
                        $tarefa->prazo->toDateString() === today('America/Sao_Paulo')->toDateString() => 'vence hoje',
                        default => 'vence em '.$tarefa->prazo->format('d/m/Y'),
                    })
                    <article class="odItem">
                        <span class="ico" data-categoria="tarefa"></span>
                        <div class="odItemTexto">
                            <b>{{ $tarefa->titulo }}</b>
                            <small>{{ $tarefa->responsavel ? trim($tarefa->responsavel->name.' '.$tarefa->responsavel->sobrenome) : 'Pessoa Removida' }}, {{ $prazo }}</small>
                        </div>
                        <span class="odChip {{ $tarefa->atrasada() ? 'erro' : ['em_andamento' => '', 'em_revisao' => 'atencao', 'concluida' => 'ok'][$tarefa->status] ?? '' }}">{{ $tarefa->atrasada() ? 'Em Atraso' : ['pendente' => 'A Fazer', 'em_andamento' => 'Em Andamento', 'em_revisao' => 'Em Revisão', 'concluida' => 'Concluída', 'cancelada' => 'Cancelada'][$tarefa->status] }}</span>
                        <a class="odBotao" href="{{ route('app.tarefas.show', $tarefa->id) }}" data-tarefa="{{ $tarefa->id }}" aria-haspopup="dialog" aria-label="Abrir {{ $tarefa->titulo }}">Abrir</a>
                    </article>
                @endforeach
            </div>
        @elseif(($filtros['busca'] ?? '') !== '')
            <od-vazio class="odVazio" data-icone="busca" data-titulo="Nenhuma Tarefa Encontrada" data-frase="Tente outro nome.">
                <a class="odBotao" href="{{ route('app.tarefas.index', ['estudio' => 1, 'aba' => $aba]) }}">Limpar Busca</a>
            </od-vazio>
        @elseif($aba === 'concluidas')
            <od-vazio class="odVazio" data-icone="tarefa" data-titulo="Nenhuma Tarefa Concluída" data-frase="As tarefas concluídas ficam aqui."></od-vazio>
        @else
            <od-vazio class="odVazio" data-icone="tarefa" data-titulo="Nenhuma Tarefa em Aberto" data-frase="Crie uma tarefa para organizar seu próximo passo.">
                @if($podeCriar)<button type="button" class="odBotao principal" data-tarefa aria-haspopup="dialog">Nova Tarefa</button>@endif
            </od-vazio>
        @endif
        <x-estudio.paginacao :lista="$assuntos" />
    </div>
@endsection
