@extends('ficha.layout')
@php
    use App\Support\Ficha\MarcaFicha;
@endphp

@section('conteudo')
    <header class="fi-faixa">
        <div class="fi-largura">
            @if ($convite === null)
                <h1>Convite indisponível</h1>
                <p class="fi-produto__pergunta">{{ $motivo }}</p>
            @else
                <h1>Convite para a equipe</h1>
                <p class="fi-produto__pergunta">{{ $conta }} convidou {{ $convite->email }} para pedir relatórios de imóveis pela conta da Ficha do Imóvel. Os pedidos usam o crédito e o saldo da conta.</p>
            @endif
        </div>
    </header>
    <section class="fi-secao">
        <div class="fi-largura fi-largura--texto">
            @if ($convite === null)
                <p><a class="fi-link" href="{{ MarcaFicha::url('/entrar') }}">Entrar na Ficha</a></p>
            @else
                <form class="fi-form" method="POST" action="{{ MarcaFicha::url('/convite/'.$token) }}">
                    @csrf
                    @if ($novo)
                        <label>Seu nome<input name="nome" data-mascara="nome" minlength="3" maxlength="120" value="{{ old('nome') }}" autocomplete="name" required></label>
                        @error('nome')<p class="fi-form__erro" role="alert">{{ $message }}</p>@enderror
                        <label>Crie uma senha<input type="password" name="password" autocomplete="new-password" minlength="8" required></label>
                        <label>Repita a senha<input type="password" name="password_confirmation" data-confirma="password" autocomplete="new-password" minlength="8" required></label>
                        @error('password')<p class="fi-form__erro" role="alert">{{ $message }}</p>@enderror
                        <label class="fi-form__aceite"><input type="checkbox" name="aceite_termos" value="1"><span>Li e aceito os <a href="{{ MarcaFicha::urlOficialData('/termos') }}" target="_blank" rel="noopener">termos de uso</a> e a <a href="{{ MarcaFicha::urlOficialData('/privacidade') }}" target="_blank" rel="noopener">política de privacidade</a>.</span></label>
                        @error('aceite_termos')<p class="fi-form__erro" role="alert">{{ $message }}</p>@enderror
                    @endif
                    <button class="fi-botao" type="submit">Entrar na equipe</button>
                    <p class="fi-form__ajuda">Depois, você entra com o seu e-mail e a senha. Se não esperava este convite, feche esta página.</p>
                </form>
            @endif
        </div>
    </section>
@endsection
