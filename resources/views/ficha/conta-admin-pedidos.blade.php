@extends('ficha.layout')
@php
    use App\Models\FichaPedido;
    use App\Support\Ficha\MarcaFicha;
    $rotulo = FichaPedido::ROTULOS;
    $atencao = $pedidos->where('status', FichaPedido::ATENCAO)->count();
@endphp

@section('conteudo')
    <header class="fi-faixa">
        <div class="fi-largura">
            <div class="fi-conta__topo">
                <h1>Todos os pedidos</h1>
                <form method="POST" action="{{ MarcaFicha::url('/sair') }}">@csrf<button class="fi-link fi-conta__sair" type="submit">Sair</button></form>
            </div>
            <p class="fi-produto__pergunta">{{ $pedidos->count() }} {{ $pedidos->count() === 1 ? 'pedido' : 'pedidos' }}, os mais novos primeiro. {{ $atencao === 0 ? 'Nenhum pede atenção.' : $atencao.' '.($atencao === 1 ? 'pede' : 'pedem').' atenção.' }}</p>
            @include('ficha.partials.abas-conta', ['aba' => 'admin'])
        </div>
    </header>
    <section class="fi-secao">
        <div class="fi-largura fi-largura--texto">
            @if ($pedidos->isEmpty())
                <p>Nenhum pedido ainda.</p>
            @else
                <ul class="fi-avulsas fi-avulsas--lista">
                    @foreach ($pedidos as $p)
                        <li>
                            <a class="fi-link" href="{{ MarcaFicha::url('/pedidos/'.$p->token) }}"><strong>{{ $p->descricao() }}</strong></a>
                            <span>{{ \App\Support\Ficha\ProdutosFicha::buscar($p->produto)['nome'] ?? '' }} · {{ $rotulo[$p->status] ?? $p->status }} · Pedido {{ $p->id }} · {{ $p->created_at?->timezone('America/Sao_Paulo')->format('d/m/Y H:i') }} · <span class="fi-nowrap">R$ {{ number_format($p->valor, 2, ',', '.') }}</span></span>
                            <span>{{ ($p->autor ?? $p->user)?->email }}</span>
                            @if ($p->motivo_atencao)<span>{{ $p->motivo_atencao }}</span>@endif
                        </li>
                    @endforeach
                </ul>
            @endif
        </div>
    </section>
@endsection
