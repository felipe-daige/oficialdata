@extends('ficha.layout')
@php
    use App\Support\Ficha\MarcaFicha;
    use App\Support\Marca;
@endphp

@section('conteudo')
    <header class="fi-faixa">
        <div class="fi-largura">
            <h1>Criar conta</h1>
            <p class="fi-produto__pergunta">Com a conta, você acompanha os pedidos, assina um plano e chama a sua equipe.</p>
        </div>
    </header>
    <section class="fi-secao">
        <div class="fi-largura fi-largura--texto">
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
                <label class="fi-form__aceite"><input type="checkbox" name="aceite_termos" value="1"><span>Li e aceito os <a href="{{ Marca::url('/termos') }}" target="_blank" rel="noopener">termos de uso</a> e a <a href="{{ Marca::url('/privacidade') }}" target="_blank" rel="noopener">política de privacidade</a>.</span></label>
                @error('aceite_termos')<p class="fi-form__erro" role="alert">{{ $message }}</p>@enderror
                <button class="fi-botao" type="submit">Criar conta</button>
                <p class="fi-form__ajuda">Enviamos um link para confirmar o e-mail. A conta funciona depois disso.</p>
            </form>
            <div class="fi-entrar__outra">
                <p><strong>Já tem conta?</strong> <a class="fi-link" href="{{ MarcaFicha::url('/entrar') }}">Entrar</a></p>
            </div>
        </div>
    </section>
@endsection
