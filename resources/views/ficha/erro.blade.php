@extends('ficha.layout')

@section('conteudo')
    <section class="fi-secao">
        <div class="fi-largura fi-largura--texto">
            <h1>{{ $tituloErro }}</h1>
            <p class="fi-produto__pergunta">{{ $textoErro }}</p>
            <a class="fi-botao" href="{{ \App\Support\Ficha\MarcaFicha::url('/') }}">Ir para o início</a>
        </div>
    </section>
@endsection
