@extends('ficha.layout')

@section('conteudo')
    <header class="fi-faixa">
        <div class="fi-largura">
            <h1>Crie a sua senha</h1>
            <p class="fi-produto__pergunta">Conta {{ $email }}. Se este não é o seu e-mail, feche esta página.</p>
        </div>
    </header>
    <section class="fi-secao">
        <div class="fi-largura fi-largura--texto">
            <form class="fi-form" method="POST" action="{{ $acao }}">
                @csrf
                <div class="fi-form__grade">
                    <label>Senha nova<input type="password" name="password" autocomplete="new-password" minlength="8" required></label>
                    <label>Repita a senha<input type="password" name="password_confirmation" autocomplete="new-password" minlength="8" required></label>
                </div>
                <p class="fi-form__ajuda">Pelo menos 8 caracteres.</p>
                @error('password')<p class="fi-form__erro" role="alert">{{ $message }}</p>@enderror
                <button class="fi-botao" type="submit">Salvar a senha e entrar</button>
            </form>
        </div>
    </section>
@endsection
