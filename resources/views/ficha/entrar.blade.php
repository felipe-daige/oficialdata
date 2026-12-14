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
                <h1>Entrar</h1>
                <p class="fi-tela__apoio">Seus pedidos e suas fichas, num lugar só.</p>
                @if (! empty($erroLink))<p class="fi-form__erro" role="alert">{{ $erroLink }}</p>@endif
                @if (session('status'))<p class="fi-form__aviso" role="status">{{ session('status') }}</p>@endif
                @include('ficha.partials.google')
                <form class="fi-form" method="POST" action="{{ MarcaFicha::url('/entrar') }}">
                    @csrf
                    <label>E-mail<input type="email" name="email" data-mascara="email" value="{{ old('email') }}" autocomplete="email" placeholder="voce@exemplo.com.br" required></label>
                    <div class="fi-senha">
                        <p><label for="senha">Senha</label><a class="fi-link" href="{{ MarcaFicha::url('/senha') }}">Esqueci a senha</a></p>
                        <span><input id="senha" type="password" name="password" autocomplete="current-password" required><button type="button" aria-controls="senha" hidden>Mostrar</button></span>
                    </div>
                    @error('email')<p class="fi-form__erro" role="alert">{{ $message }}</p>@enderror
                    @error('password')<p class="fi-form__erro" role="alert">{{ $message }}</p>@enderror
                    <button class="fi-botao fi-botao--cheio" type="submit">Entrar</button>
                </form>
                @if (\App\Services\Ficha\GoogleFicha::ligado())
                    <p class="fi-tela__termos">Ao continuar, você aceita os <a href="{{ MarcaFicha::urlOficialData('/termos') }}" target="_blank" rel="noopener">termos de uso</a> e a <a href="{{ MarcaFicha::urlOficialData('/privacidade') }}" target="_blank" rel="noopener">política de privacidade</a>.</p>
                @endif
                <p class="fi-tela__troca">Não tem conta? <a class="fi-link" href="{{ MarcaFicha::url('/criar-conta') }}">Criar conta grátis</a></p>
                <p class="fi-tela__nota">Fez um pedido sem conta? <a class="fi-link" href="{{ MarcaFicha::url('/senha') }}">Crie sua senha</a> com o e-mail do pedido.</p>
            </div>
            <p class="fi-tela__pe"><a href="{{ MarcaFicha::urlOficialData('/termos') }}" target="_blank" rel="noopener">Termos de uso</a><a href="{{ MarcaFicha::urlOficialData('/privacidade') }}" target="_blank" rel="noopener">Privacidade</a><span>{{ MarcaFicha::ASSINATURA }}</span></p>
        </div>
    </div>
@endsection

@include('ficha.partials.mostrar-senha')
