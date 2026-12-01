@extends('ficha.layout')

@section('conteudo')
    <article class="fi-secao fi-produto">
        <div class="fi-largura fi-largura--texto">
            <p class="fi-trilha"><a href="{{ \App\Support\Ficha\MarcaFicha::url('/') }}">Início</a> / {{ $produto['nome'] }}</p>
            <h1>{{ $produto['nome'] }}</h1>
            <p class="fi-produto__pergunta">{{ $produto['pergunta'] }}</p>
            @unless ($produto['disponivel'])
                <p><span class="fi-selo" style="background-color: #FCEFD6; color: #7A4B0A;">Em breve</span></p>
            @endunless

            <h2>O que você recebe</h2>
            <ul class="fi-recebe">
                @foreach ($produto['recebe'] as $item)
                    <li>{{ $item }}</li>
                @endforeach
            </ul>

            <h2>Prazo</h2>
            <p>{{ $produto['prazo'] }}</p>

            @if (array_key_exists($produto['slug'], \App\Services\Ficha\PedidoFichaService::PRODUTOS) && config('app.ficha_compra'))
                <a class="fi-botao" href="{{ \App\Support\Ficha\MarcaFicha::url('/produtos/'.$produto['slug'].'/pedir') }}">Pedir este relatório</a>
            @endif
        </div>
    </article>

    <section class="fi-secao fi-secao--outros" aria-labelledby="titulo-outros">
        <div class="fi-largura">
            <h2 id="titulo-outros">Outros produtos</h2>
            <ul class="fi-outros">
                @foreach ($outros as $outro)
                    <li><a href="{{ \App\Support\Ficha\MarcaFicha::url('/produtos/'.$outro['slug']) }}">{{ $outro['nome'] }}</a></li>
                @endforeach
            </ul>
        </div>
    </section>
@endsection
