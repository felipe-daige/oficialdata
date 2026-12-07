@extends('ficha.layout', ['area' => 'historico'])

@section('conteudo')
    <header class="a-cab"><h1>Histórico de pedidos</h1></header>
    <div class="a-lista">
        @if ($pedidos->isEmpty())
            <p>{{ $pedidos->currentPage() === 1 ? 'Nenhum pedido na conta ainda.' : 'Nenhum pedido nesta página.' }}</p>
        @else
            <ul>
                @foreach ($pedidos as $pedido)
                    <li>
                        <a class="a-item" href="{{ $pedido['url'] }}">
                            <span class="a-item__texto">
                                <strong>#{{ $pedido['id'] }} · {{ $pedido['ficha'] }}</strong>
                                <span>{{ $pedido['titulo'] }} {{ $pedido['cidade'] }}</span>
                                <span>{{ $pedido['pedidoEm'] }}</span>
                            </span>
                            <span class="a-selo a-tom-{{ $pedido['tom'] }}">{{ $pedido['selo'] }}</span>
                        </a>
                    </li>
                @endforeach
            </ul>
        @endif
        @if ($pedidos->previousPageUrl() || $pedidos->nextPageUrl())
            <nav aria-label="Páginas do histórico">
                @if ($pedidos->previousPageUrl())<a class="a-link" rel="prev" href="{{ $pedidos->previousPageUrl() }}">Mais recentes</a>@endif
                @if ($pedidos->nextPageUrl())<a class="a-link" rel="next" href="{{ $pedidos->nextPageUrl() }}">Mais antigos</a>@endif
            </nav>
        @endif
    </div>
@endsection
