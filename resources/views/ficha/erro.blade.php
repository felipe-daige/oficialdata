@extends('ficha.layout')

@section('conteudo')
    <header class="fi-faixa">
        <div class="fi-largura">
            <h1>{{ $tituloErro }}</h1>
            <p class="fi-produto__pergunta">{{ $textoErro }}</p>
        </div>
    </header>
    <section class="fi-secao">
        <div class="fi-largura fi-largura--texto">
            <a class="fi-botao" href="{{ \App\Support\Ficha\MarcaFicha::url('/') }}">Ir para o início</a>
        </div>
    </section>
@endsection
