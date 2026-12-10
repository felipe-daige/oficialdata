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
                <h1>Entrar na sua conta</h1>
                <p class="fi-tela__apoio">{{ \App\Services\Ficha\GoogleFicha::ligado() ? 'Entre com o Google ou com o e-mail e a senha.' : 'Use o e-mail e a senha que você cadastrou.' }}</p>
                @if (! empty($erroLink))<p class="fi-form__erro" role="alert">{{ $erroLink }}</p>@endif
                @if (session('status'))<p class="fi-form__aviso" role="status">{{ session('status') }}</p>@endif
                @include('ficha.partials.google')
                <form class="fi-form" method="POST" action="{{ MarcaFicha::url('/entrar') }}">
                    @csrf
                    <label>E-mail<input type="email" name="email" value="{{ old('email') }}" autocomplete="email" placeholder="voce@exemplo.com.br" required></label>
                    <div class="fi-senha">
                        <p><label for="senha">Senha</label><a class="fi-link" href="{{ MarcaFicha::url('/senha') }}">Esqueci minha senha</a></p>
                        <span><input id="senha" type="password" name="password" autocomplete="current-password" required><button type="button" aria-controls="senha" hidden>Mostrar</button></span>
                    </div>
                    @error('email')<p class="fi-form__erro" role="alert">{{ $message }}</p>@enderror
                    @error('password')<p class="fi-form__erro" role="alert">{{ $message }}</p>@enderror
                    <button class="fi-botao fi-botao--cheio" type="submit">Entrar</button>
                </form>
                <p class="fi-tela__ou"><span>Ainda não tem conta?</span></p>
                <a class="fi-botao fi-botao--cheio fi-botao--linha" href="{{ MarcaFicha::url('/criar-conta') }}">Criar conta grátis</a>
                <p class="fi-tela__ajuda">Fez um pedido sem conta? <a class="fi-link" href="{{ MarcaFicha::url('/senha') }}">Crie sua senha</a> com o e-mail do pedido e seus pedidos aparecem aqui.</p>
            </div>
            <p class="fi-tela__pe"><a href="{{ MarcaFicha::urlOficialData('/termos') }}" target="_blank" rel="noopener">Termos de uso</a><a href="{{ MarcaFicha::urlOficialData('/privacidade') }}" target="_blank" rel="noopener">Privacidade</a><span>{{ MarcaFicha::ASSINATURA }}</span></p>
        </div>
    </div>
@endsection

@push('scripts')
    <script>
        // Mostrar a senha: sem JavaScript o botão fica escondido.
        (function () {
            var b = document.querySelector('.fi-senha button'), c = document.getElementById('senha');
            b.hidden = false;
            b.addEventListener('click', function () { var ver = c.type === 'password'; c.type = ver ? 'text' : 'password'; b.textContent = ver ? 'Ocultar' : 'Mostrar'; });
        })();
    </script>
@endpush
