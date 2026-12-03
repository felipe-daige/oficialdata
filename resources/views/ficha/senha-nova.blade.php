@extends('ficha.layout', ['telaCheia' => true])
@php
    use App\Support\Ficha\MarcaFicha;
    use App\Support\Marca;
@endphp

@section('conteudo')
    <div class="fi-tela">
        @include('ficha.partials.lado-conta')
        <div class="fi-tela__centro">
            <p class="fi-tela__topo">
                <a class="fi-marca" href="{{ MarcaFicha::url('/') }}">@include('ficha.partials.icone', ['nome' => 'marca', 'classe' => 'fi-marca__icone', 'traco' => '1.5'])<span class="fi-marca__nome">{{ MarcaFicha::NOME }}</span></a>
                <a class="fi-tela__voltar" href="{{ MarcaFicha::url('/') }}">@include('ficha.partials.icone', ['nome' => 'voltar'])<span>Voltar<span class="fi-tela__site"> ao site</span></span></a>
                @include('ficha.partials.tema')
            </p>
            <div class="fi-tela__corpo">
                <h1>Crie a sua senha</h1>
                <p class="fi-tela__apoio">Conta {{ $email }}. Se este não é o seu e-mail, feche esta página.</p>
                <form class="fi-form" method="POST" action="{{ $acao }}">
                    @csrf
                    <label>Senha nova<input type="password" name="password" autocomplete="new-password" minlength="8" required></label>
                    <label>Repita a senha<input type="password" name="password_confirmation" autocomplete="new-password" minlength="8" required></label>
                    <p class="fi-form__ajuda">Pelo menos 8 caracteres.</p>
                    @error('password')<p class="fi-form__erro" role="alert">{{ $message }}</p>@enderror
                    <button class="fi-botao fi-botao--cheio" type="submit">Salvar a senha e entrar</button>
                </form>
            </div>
            <p class="fi-tela__pe"><a href="{{ Marca::url('/termos') }}" target="_blank" rel="noopener">Termos de uso</a><a href="{{ Marca::url('/privacidade') }}" target="_blank" rel="noopener">Privacidade</a><span>{{ MarcaFicha::ASSINATURA }}</span></p>
        </div>
    </div>
@endsection
