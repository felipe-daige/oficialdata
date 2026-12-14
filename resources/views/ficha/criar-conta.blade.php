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
                <p class="fi-tela__apoio">Grátis e sem cartão.</p>
                @include('ficha.partials.google')
                <form class="fi-form" method="POST" action="{{ MarcaFicha::url('/criar-conta') }}">
                    @include('ficha.partials.origem-campo')
                    @csrf
                    <label>Nome ou razão social<input name="nome" data-mascara="nome" minlength="3" maxlength="120" value="{{ old('nome') }}" autocomplete="name" required></label>
                    @error('nome')<p class="fi-form__erro" role="alert">{{ $message }}</p>@enderror
                    <label>E-mail<input type="email" name="email" data-mascara="email" value="{{ old('email') }}" autocomplete="email" placeholder="voce@exemplo.com.br" required></label>
                    @error('email')<p class="fi-form__erro" role="alert">{{ $message }}</p>@enderror
                    {{-- Uma senha só, com Mostrar no lugar do "Repita a senha" (revisão do Vinícius, 10/12/2026). --}}
                    <div class="fi-senha">
                        <p><label for="senha">Senha</label></p>
                        <span><input id="senha" type="password" name="password" autocomplete="new-password" minlength="8" aria-describedby="senha-ajuda" required><button type="button" aria-controls="senha" hidden>Mostrar</button></span>
                        <small id="senha-ajuda">8 caracteres ou mais.</small>
                    </div>
                    @error('password')<p class="fi-form__erro" role="alert">{{ $message }}</p>@enderror
                    <button class="fi-botao fi-botao--cheio" type="submit">Criar conta</button>
                </form>
                <p class="fi-tela__termos">Ao continuar, você aceita os <a href="{{ MarcaFicha::urlOficialData('/termos') }}" target="_blank" rel="noopener">termos de uso</a> e a <a href="{{ MarcaFicha::urlOficialData('/privacidade') }}" target="_blank" rel="noopener">política de privacidade</a>.</p>
                <p class="fi-tela__troca">Já tem conta? <a class="fi-link" href="{{ MarcaFicha::url('/entrar') }}">Entrar</a></p>
            </div>
            <p class="fi-tela__pe"><a href="{{ MarcaFicha::urlOficialData('/termos') }}" target="_blank" rel="noopener">Termos de uso</a><a href="{{ MarcaFicha::urlOficialData('/privacidade') }}" target="_blank" rel="noopener">Privacidade</a><span>{{ MarcaFicha::ASSINATURA }}</span></p>
        </div>
    </div>
@endsection

@include('ficha.partials.mostrar-senha')
