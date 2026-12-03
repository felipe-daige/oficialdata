@extends('ficha.layout')

@section('conteudo')
    <header class="fi-faixa">
        <div class="fi-largura">
            <h1>Entrar como {{ $email }}</h1>
            <p class="fi-produto__pergunta">Confirme para abrir os seus pedidos. Se este não é o seu e-mail, feche esta página.</p>
        </div>
    </header>
    <section class="fi-secao">
        <div class="fi-largura fi-largura--texto">
            <form class="fi-form" method="POST" action="{{ $acao }}">
                @csrf
                <button class="fi-botao" type="submit">Entrar</button>
            </form>
        </div>
    </section>
@endsection
