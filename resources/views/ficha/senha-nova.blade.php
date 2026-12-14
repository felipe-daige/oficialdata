@extends('ficha.layout', ['telaCheia' => true])
@php
    use App\Support\Ficha\MarcaFicha;
    // Logado (trocar a senha pelo perfil), a tela leva de volta à conta, nunca ao site (13/12/2026).
    $fiLogado = app(\App\Services\Ficha\LoginFicha::class)->podeEntrar(auth()->user());
@endphp

@section('conteudo')
    <div class="fi-tela">
        @include('ficha.partials.lado-conta')
        <div class="fi-tela__centro">
            <p class="fi-tela__topo">
                <a class="fi-marca" href="{{ MarcaFicha::url($fiLogado ? '/app/relatorios' : '/') }}" aria-label="{{ MarcaFicha::NOME }}, {{ $fiLogado ? 'minha conta' : 'início' }}">@include('ficha.partials.logo')</a>
                @if ($fiLogado)
                    <a class="fi-tela__voltar" href="{{ MarcaFicha::url('/app/perfil') }}">@include('ficha.partials.icone', ['nome' => 'voltar'])<span>Voltar<span class="fi-tela__site"> ao perfil</span></span></a>
                @else
                    <a class="fi-tela__voltar" href="{{ MarcaFicha::url('/') }}">@include('ficha.partials.icone', ['nome' => 'voltar'])<span>Voltar<span class="fi-tela__site"> ao site</span></span></a>
                @endif
                @include('ficha.partials.tema')
            </p>
            <div class="fi-tela__corpo">
                <h1>Crie a sua senha</h1>
                <p class="fi-tela__apoio">Conta {{ $email }}. Se este não é o seu e-mail, feche esta página.</p>
                <form class="fi-form" method="POST" action="{{ $acao }}">
                    @csrf
                    <label>Senha nova<input type="password" name="password" autocomplete="new-password" minlength="8" required></label>
                    <label>Repita a senha<input type="password" name="password_confirmation" data-confirma="password" autocomplete="new-password" minlength="8" required></label>
                    <p class="fi-form__ajuda">Pelo menos 8 caracteres.</p>
                    @error('password')<p class="fi-form__erro" role="alert">{{ $message }}</p>@enderror
                    <button class="fi-botao fi-botao--cheio" type="submit">Salvar a senha e entrar</button>
                </form>
            </div>
            <p class="fi-tela__pe"><a href="{{ MarcaFicha::urlOficialData('/termos') }}" target="_blank" rel="noopener">Termos de uso</a><a href="{{ MarcaFicha::urlOficialData('/privacidade') }}" target="_blank" rel="noopener">Privacidade</a><span>{{ MarcaFicha::ASSINATURA }}</span></p>
        </div>
    </div>
@endsection
