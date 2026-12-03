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
                <h1>Esqueci minha senha</h1>
                <p class="fi-tela__apoio">Digite o e-mail da sua conta ou do seu pedido. Enviamos um link para criar uma senha nova.</p>
                @if (! empty($erroLink))<p class="fi-form__erro" role="alert">{{ $erroLink }}</p>@endif
                @if (session('status'))<p class="fi-form__aviso" role="status">{{ session('status') }}</p>@endif
                <form class="fi-form" method="POST" action="{{ MarcaFicha::url('/senha') }}">
                    @csrf
                    <label>E-mail<input type="email" name="email" value="{{ old('email') }}" autocomplete="email" required></label>
                    @error('email')<p class="fi-form__erro" role="alert">{{ $message }}</p>@enderror
                    <button class="fi-botao fi-botao--cheio" type="submit">Receber o link</button>
                </form>
                <p class="fi-tela__ajuda"><a class="fi-link" href="{{ MarcaFicha::url('/entrar') }}">Voltar para entrar</a></p>
            </div>
            <p class="fi-tela__pe"><a href="{{ Marca::url('/termos') }}" target="_blank" rel="noopener">Termos de uso</a><a href="{{ Marca::url('/privacidade') }}" target="_blank" rel="noopener">Privacidade</a><span>{{ MarcaFicha::ASSINATURA }}</span></p>
        </div>
    </div>
@endsection
