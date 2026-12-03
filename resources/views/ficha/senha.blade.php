@extends('ficha.layout')
@php use App\Support\Ficha\MarcaFicha; @endphp

@section('conteudo')
    <header class="fi-faixa">
        <div class="fi-largura">
            <h1>Esqueci minha senha</h1>
            <p class="fi-produto__pergunta">Digite o e-mail da sua conta ou do seu pedido. Enviamos um link para criar uma senha nova.</p>
        </div>
    </header>
    <section class="fi-secao">
        <div class="fi-largura fi-largura--texto">
            @if (! empty($erroLink))<p class="fi-form__erro" role="alert">{{ $erroLink }}</p>@endif
            @if (session('status'))<p class="fi-form__aviso" role="status">{{ session('status') }}</p>@endif
            <form class="fi-form" method="POST" action="{{ MarcaFicha::url('/senha') }}">
                @csrf
                <label>E-mail<input type="email" name="email" value="{{ old('email') }}" autocomplete="email" required></label>
                @error('email')<p class="fi-form__erro" role="alert">{{ $message }}</p>@enderror
                <button class="fi-botao" type="submit">Receber o link</button>
                <p class="fi-form__ajuda"><a class="fi-link" href="{{ MarcaFicha::url('/entrar') }}">Voltar para entrar</a></p>
            </form>
        </div>
    </section>
@endsection
