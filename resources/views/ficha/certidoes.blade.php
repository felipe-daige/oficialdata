@extends('ficha.layout')
@php use App\Support\Ficha\MarcaFicha; use App\Support\Ficha\PrecosVitrine; @endphp

@section('conteudo')
    <header class="fi-faixa">
        <div class="fi-largura">
            <p class="fi-trilha"><a href="{{ MarcaFicha::url('/') }}">Início</a> / Documentos avulsos</p>
            <h1>Documentos avulsos</h1>
            <p class="fi-produto__pergunta">Quando você já sabe qual documento precisa. O valor do cartório aparece antes de pagar.</p>
        </div>
    </header>
    <section class="fi-secao">
        <div class="fi-largura fi-largura--texto">
            <ul class="fi-avulsas fi-avulsas--lista fi-avulsas--loja">
                @foreach ($documentos as $d)
                    <li>
                        <strong>{{ $d['nome'] }}</strong>
                        <span>{{ $d['descricao'] }}</span>
                        <span class="fi-avulsas__prazo">{{ $d['prazo'] }}</span>
                        <div class="fi-avulsas__acao">
                            @if ($d['taxa'] !== null)<span class="fi-avulsas__preco">{{ PrecosVitrine::brl($d['taxa']) }}{{ $d['cartorio'] ? ' + cartório' : '' }}</span>@endif
                            @if ($d['disponivel'] && $venda)
                                <a class="fi-botao fi-botao--contorno" href="{{ MarcaFicha::url('/documentos/'.$d['slug'].'/pedir') }}">Pedir</a>
                            @elseif (! $d['disponivel'])
                                <span class="fi-selo fi-selo--neutro">Em breve</span>
                            @endif
                        </div>
                    </li>
                @endforeach
            </ul>
            <p class="fi-secao__nota">Assinantes pagam menos na nossa parte. O valor do cartório é sempre à parte e muda de cidade para cidade.</p>
        </div>
    </section>
@endsection
