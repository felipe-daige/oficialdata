@extends('ficha.layout')
@php use App\Support\Ficha\MarcaFicha; @endphp

@section('conteudo')
    <header class="fi-faixa">
        <div class="fi-largura">
            <h1>Entrar</h1>
            <p class="fi-produto__pergunta">Digite o e-mail que você usou no pedido. Enviamos um link para entrar, sem senha.</p>
        </div>
    </header>
    <section class="fi-secao">
        <div class="fi-largura fi-largura--texto">
            @if (! empty($erroLink))<p class="fi-form__erro" role="alert">{{ $erroLink }}</p>@endif
            @if (session('status'))<p class="fi-form__aviso" role="status">{{ session('status') }}</p>@endif
            <form class="fi-form" method="POST" action="{{ MarcaFicha::url('/entrar') }}">
                @csrf
                <label>Seu e-mail<input type="email" name="email" value="{{ old('email') }}" autocomplete="email" required></label>
                @error('email')<p class="fi-form__erro" role="alert">{{ $message }}</p>@enderror
                <button class="fi-botao" type="submit">Receber o link</button>
            </form>
        </div>
    </section>
@endsection
