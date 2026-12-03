@extends('ficha.layout')
@php
    use App\Models\FichaPedido;
    use App\Support\Ficha\MarcaFicha;
    $rotulo = [FichaPedido::AGUARDANDO_PAGAMENTO => 'Aguardando o Pix', FichaPedido::EM_PRODUCAO => 'Em produção', FichaPedido::PRONTO => 'Pronto',
        FichaPedido::ATENCAO => 'Em análise pela equipe', FichaPedido::EXPIRADO => 'Expirado'];
@endphp

@section('conteudo')
    <header class="fi-faixa">
        <div class="fi-largura">
            <div class="fi-conta__topo">
                <h1>Meus pedidos</h1>
                <form method="POST" action="{{ MarcaFicha::url('/sair') }}">@csrf<button class="fi-link fi-conta__sair" type="submit">Sair</button></form>
            </div>
            <p class="fi-produto__pergunta">{{ auth()->user()->email }}</p>
            @include('ficha.partials.abas-conta', ['aba' => 'pedidos'])
        </div>
    </header>
    <section class="fi-secao">
        <div class="fi-largura fi-largura--texto">
            @if (session('status'))<p class="fi-form__aviso" role="status">{{ session('status') }}</p>@endif
            @if ($pedidos->isEmpty())
                <p>Você ainda não tem pedidos. <a class="fi-link" href="{{ MarcaFicha::url('/produtos/posso-comprar') }}">Ver o relatório Posso comprar?</a></p>
            @else
                <ul class="fi-avulsas fi-avulsas--lista">
                    @foreach ($pedidos as $p)
                        <li>
                            <a class="fi-link" href="{{ MarcaFicha::url('/pedidos/'.$p->token) }}"><strong>{{ $p->descricao() }}</strong></a>
                            <span>{{ \App\Support\Ficha\ProdutosFicha::buscar($p->produto)['nome'] ?? '' }} · {{ $rotulo[$p->status] ?? $p->status }} · Pedido {{ $p->id }} · {{ $p->created_at?->timezone('America/Sao_Paulo')->format('d/m/Y') }} · <span class="fi-nowrap">R$ {{ number_format($p->valor, 2, ',', '.') }}</span></span>
                            @if ($p->autor && $p->autor_user_id !== auth()->id())
                                <span>Pedido por {{ trim($p->autor->name.' '.$p->autor->sobrenome) ?: $p->autor->email }}</span>
                            @endif
                        </li>
                    @endforeach
                </ul>
            @endif
        </div>
    </section>
@endsection
