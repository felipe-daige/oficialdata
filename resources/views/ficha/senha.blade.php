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
                <h1>Esqueci minha senha</h1>
                <p class="fi-tela__apoio">Digite o e-mail da sua conta ou do seu pedido. Enviamos um link para criar uma senha nova.</p>
                @if (! empty($erroLink))<p class="fi-form__erro" role="alert">{{ $erroLink }}</p>@endif
                @if (session('status'))<p class="fi-form__aviso" role="status">{{ session('status') }}</p>@endif
                <form class="fi-form" method="POST" action="{{ MarcaFicha::url('/senha') }}">
                    @csrf
                    <label>E-mail<input type="email" name="email" value="{{ old('email') }}" autocomplete="email" required></label>
                    @error('email')<p class="fi-form__erro" role="alert">{{ $message }}</p>@enderror
                    <button class="fi-botao fi-botao--cheio" type="submit">Receber o link</button>
                </form>
                <p class="fi-tela__ajuda"><a class="fi-link" href="{{ MarcaFicha::url('/entrar') }}">Voltar para entrar</a></p>
            </div>
            <p class="fi-tela__pe"><a href="{{ MarcaFicha::urlOficialData('/termos') }}" target="_blank" rel="noopener">Termos de uso</a><a href="{{ MarcaFicha::urlOficialData('/privacidade') }}" target="_blank" rel="noopener">Privacidade</a><span>{{ MarcaFicha::ASSINATURA }}</span></p>
        </div>
    </div>
@endsection
