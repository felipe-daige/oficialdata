@extends('ficha.layout')

@section('conteudo')
    <section class="fi-secao">
        <div class="fi-largura fi-largura--texto">
            <h1>Página não encontrada</h1>
            <p class="fi-produto__pergunta">O endereço pode estar errado ou a página mudou de lugar. Os produtos estão todos no início.</p>
            <a class="fi-botao" href="{{ \App\Support\Ficha\MarcaFicha::url('/') }}">Ir para o início</a>
        </div>
    </section>
@endsection
