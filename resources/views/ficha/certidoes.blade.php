@extends('ficha.layout')
@php use App\Support\Ficha\MarcaFicha; @endphp

@section('conteudo')
    <header class="fi-faixa">
        <div class="fi-largura">
            <p class="fi-trilha"><a href="{{ MarcaFicha::url('/') }}">Início</a> / Consultas avulsas</p>
            <h1>Consultas avulsas</h1>
            <p class="fi-produto__pergunta">Quando você já sabe qual documento precisa. Escolha um para ver o que vem, para que serve e onde atende.</p>
        </div>
    </header>
    <section class="fi-secao">
        <div class="fi-largura">
            @include('ficha.partials.catalogo-avulsas', ['nivel' => 'h2'])
            <p class="fi-secao__nota">O preço e a taxa do cartório aparecem antes do pagamento. Assinantes pagam menos em todo pedido.</p>
        </div>
    </section>
@endsection
