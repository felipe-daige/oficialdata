@extends('ficha.layout')
@php
    use App\Support\Ficha\MarcaFicha;
    $vende = array_key_exists($produto['slug'], \App\Services\Ficha\PedidoFichaService::PRODUTOS) && config('app.ficha_compra');
@endphp

@section('conteudo')
    <header class="fi-faixa">
        <div class="fi-largura">
            <p class="fi-trilha"><a href="{{ MarcaFicha::url('/') }}">Início</a> / <a href="{{ MarcaFicha::url('/') }}#fichas">Nossas fichas</a></p>
            <h1>{{ $produto['nome'] }}</h1>
            <p class="fi-produto__pergunta">{{ $produto['pergunta'] }}</p>
        </div>
    </header>

    <article class="fi-secao">
        <div class="fi-largura fi-dupla fi-dupla--produto">
            <div>
                <h2>O que você recebe</h2>
                <ul class="fi-recebe">
                    @foreach ($produto['recebe'] as $item)
                        <li>@include('ficha.partials.icone', ['nome' => 'certo'])<span>{{ $item }}</span></li>
                    @endforeach
                </ul>
                <h2 class="fi-produto__prazo">Prazo</h2>
                <p>{{ $produto['prazo'] }}</p>
            </div>
            <aside class="fi-aviso">
                @include('ficha.partials.icone', ['nome' => 'documento', 'traco' => '1.5'])
                @if ($vende)
                    <h2>Pedir este relatório</h2>
                    <p>O preço aparece antes de você pagar, com a taxa do cartório separada. O relatório chega em PDF.</p>
                    <a class="fi-botao" href="{{ MarcaFicha::url('/produtos/'.$produto['slug'].'/pedir') }}">Pedir este relatório</a>
                @elseif ($produto['disponivel'])
                    <h2>Pedidos ainda não abertos</h2>
                    <p>Quando abrirem, você verá o valor antes de pagar por Pix e receberá o relatório em PDF. A taxa do cartório é à parte.</p>
                @else
                    <h2>Em breve</h2>
                    <p>Estamos preparando esta ficha. Ela ainda não pode ser pedida.</p>
                @endif
            </aside>
        </div>
    </article>

    <section class="fi-secao fi-secao--outros" aria-labelledby="titulo-outros">
        <div class="fi-largura">
            <h2 id="titulo-outros">Outras fichas</h2>
            <ul class="fi-outros">
                @foreach ($outros as $outro)
                    <li><a href="{{ MarcaFicha::url('/produtos/'.$outro['slug']) }}">{{ $outro['nome'] }}</a></li>
                @endforeach
            </ul>
        </div>
    </section>
@endsection
