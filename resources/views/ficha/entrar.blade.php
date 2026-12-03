@extends('ficha.layout')
@php use App\Support\Ficha\MarcaFicha; @endphp

@section('conteudo')
    <header class="fi-faixa">
        <div class="fi-largura">
            <h1>Entrar</h1>
            <p class="fi-produto__pergunta">Entre com o e-mail e a senha da sua conta.</p>
        </div>
    </header>
    <section class="fi-secao">
        <div class="fi-largura fi-largura--texto">
            @if (! empty($erroLink))<p class="fi-form__erro" role="alert">{{ $erroLink }}</p>@endif
            @if (session('status'))<p class="fi-form__aviso" role="status">{{ session('status') }}</p>@endif
            <form class="fi-form" method="POST" action="{{ MarcaFicha::url('/entrar') }}">
                @csrf
                <label>E-mail<input type="email" name="email" value="{{ old('email') }}" autocomplete="email" required></label>
                <label>Senha<input type="password" name="password" autocomplete="current-password" required></label>
                @error('email')<p class="fi-form__erro" role="alert">{{ $message }}</p>@enderror
                @error('password')<p class="fi-form__erro" role="alert">{{ $message }}</p>@enderror
                <button class="fi-botao" type="submit">Entrar</button>
                <p class="fi-form__ajuda"><a class="fi-link" href="{{ MarcaFicha::url('/senha') }}">Esqueci minha senha</a></p>
            </form>
            <div class="fi-entrar__outra">
                <p><strong>Ainda não tem conta?</strong> <a class="fi-link" href="{{ MarcaFicha::url('/criar-conta') }}">Criar conta</a></p>
                <p class="fi-form__ajuda">Já pediu um relatório sem conta? Use "Esqueci minha senha" com o e-mail do pedido para criar a sua.</p>
            </div>
        </div>
    </section>
@endsection
