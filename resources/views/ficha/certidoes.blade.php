@extends('ficha.layout')

@section('conteudo')
    <header class="fi-faixa">
        <div class="fi-largura">
            <p class="fi-trilha"><a href="{{ \App\Support\Ficha\MarcaFicha::url('/') }}">Início</a> / Certidões avulsas</p>
            <h1>Certidões do imóvel</h1>
            <p class="fi-produto__pergunta">Quando você já sabe qual documento precisa. A taxa do cartório aparece antes de pagar.</p>
        </div>
    </header>
    <section class="fi-secao">
        <div class="fi-largura fi-largura--texto">
            <ul class="fi-avulsas fi-avulsas--lista">
                @foreach ($certidoes as $certidao)
                    <li><strong>{{ $certidao['nome'] }}</strong><span>{{ $certidao['descricao'] }}</span></li>
                @endforeach
            </ul>
        </div>
    </section>
@endsection
