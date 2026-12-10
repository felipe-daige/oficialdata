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
                <h1>Criar conta</h1>
                <p class="fi-tela__apoio">Com a conta, você acompanha os pedidos, assina um plano e chama a sua equipe.</p>
                @include('ficha.partials.google')
                <form class="fi-form" method="POST" action="{{ MarcaFicha::url('/criar-conta') }}">
                    @csrf
                    <label>Nome ou razão social<input name="nome" value="{{ old('nome') }}" autocomplete="name" required></label>
                    @error('nome')<p class="fi-form__erro" role="alert">{{ $message }}</p>@enderror
                    <label>E-mail<input type="email" name="email" value="{{ old('email') }}" autocomplete="email" required></label>
                    @error('email')<p class="fi-form__erro" role="alert">{{ $message }}</p>@enderror
                    <div class="fi-form__grade">
                        <label>Senha<input type="password" name="password" autocomplete="new-password" minlength="8" required></label>
                        <label>Repita a senha<input type="password" name="password_confirmation" autocomplete="new-password" minlength="8" required></label>
                    </div>
                    <p class="fi-form__ajuda">Pelo menos 8 caracteres.</p>
                    @error('password')<p class="fi-form__erro" role="alert">{{ $message }}</p>@enderror
                    <label class="fi-form__aceite"><input type="checkbox" name="aceite_termos" value="1"><span>Li e aceito os <a href="{{ MarcaFicha::urlOficialData('/termos') }}" target="_blank" rel="noopener">termos de uso</a> e a <a href="{{ MarcaFicha::urlOficialData('/privacidade') }}" target="_blank" rel="noopener">política de privacidade</a>.</span></label>
                    @error('aceite_termos')<p class="fi-form__erro" role="alert">{{ $message }}</p>@enderror
                    <button class="fi-botao fi-botao--cheio" type="submit">Criar conta</button>
                    <p class="fi-form__ajuda">Enviamos um link para confirmar o e-mail. A conta funciona depois disso.</p>
                </form>
                <p class="fi-tela__ou"><span>Já tem conta?</span></p>
                <a class="fi-botao fi-botao--cheio fi-botao--linha" href="{{ MarcaFicha::url('/entrar') }}">Entrar</a>
            </div>
            <p class="fi-tela__pe"><a href="{{ MarcaFicha::urlOficialData('/termos') }}" target="_blank" rel="noopener">Termos de uso</a><a href="{{ MarcaFicha::urlOficialData('/privacidade') }}" target="_blank" rel="noopener">Privacidade</a><span>{{ MarcaFicha::ASSINATURA }}</span></p>
        </div>
    </div>
@endsection
