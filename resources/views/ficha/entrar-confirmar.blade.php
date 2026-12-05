@extends('ficha.layout', ['telaCheia' => true])
@php
    use App\Support\Ficha\MarcaFicha;
@endphp

@section('conteudo')
    <div class="fi-tela">
        @include('ficha.partials.lado-conta')
        <div class="fi-tela__centro">
            <p class="fi-tela__topo">
                <a class="fi-marca" href="{{ MarcaFicha::url('/') }}" aria-label="{{ MarcaFicha::NOME }}, início">@include('ficha.partials.logo')</a>
                <a class="fi-tela__voltar" href="{{ MarcaFicha::url('/') }}">@include('ficha.partials.icone', ['nome' => 'voltar'])<span>Voltar<span class="fi-tela__site"> ao site</span></span></a>
                @include('ficha.partials.tema')
            </p>
            <div class="fi-tela__corpo">
                <h1>Confirme o seu e-mail</h1>
                <p class="fi-tela__apoio">Conta {{ $email }}. Confirme para entrar e ver os seus pedidos. Se este não é o seu e-mail, feche esta página.</p>
                <form class="fi-form" method="POST" action="{{ $acao }}">
                    @csrf
                    <button class="fi-botao fi-botao--cheio" type="submit">Confirmar e entrar</button>
                </form>
            </div>
            <p class="fi-tela__pe"><a href="{{ MarcaFicha::urlOficialData('/termos') }}" target="_blank" rel="noopener">Termos de uso</a><a href="{{ MarcaFicha::urlOficialData('/privacidade') }}" target="_blank" rel="noopener">Privacidade</a><span>{{ MarcaFicha::ASSINATURA }}</span></p>
        </div>
    </div>
@endsection
