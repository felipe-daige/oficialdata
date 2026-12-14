@extends('ficha.layout', ['area' => 'perfil'])
@php use App\Support\Ficha\MarcaFicha; @endphp

@section('conteudo')
    <header class="a-cab"><h1>Meu perfil</h1></header>
    @if (session('status'))<p class="a-aviso" role="status">{{ session('status') }}</p>@endif
    <div class="a-perfil">
        <section class="a-painel-conta">
            <h2>Dados pessoais</h2>
            <form action="{{ MarcaFicha::url('/app/perfil') }}" method="POST" class="a-perfil-form">
                @csrf
                <div class="a-perfil-campos">
                    @foreach (['nome' => ['Nome', $user->name], 'sobrenome' => ['Sobrenome', $user->sobrenome]] as $campo => [$rotulo, $valor])
                        <div class="a-campo">
                            <label for="perfil-{{ $campo }}">{{ $rotulo }}</label>
                            <input id="perfil-{{ $campo }}" name="{{ $campo }}" data-mascara="nome" type="text" maxlength="120"
                                   value="{{ is_string(old($campo, $valor)) ? old($campo, $valor) : '' }}"
                                   autocomplete="{{ $campo === 'nome' ? 'given-name' : 'family-name' }}"
                                   @required($campo === 'nome') @error($campo) aria-invalid="true" aria-describedby="erro-{{ $campo }}" @enderror>
                            @error($campo)<p id="erro-{{ $campo }}" class="a-erro" role="alert">{{ $message }}</p>@enderror
                        </div>
                    @endforeach
                </div>
                <button type="submit" class="a-btn">Salvar alterações</button>
            </form>
        </section>
        <section class="a-painel-conta a-acesso">
            <h2>Acesso à conta</h2>
            <dl><dt>E-mail de acesso</dt><dd>{{ $user->email }}</dd></dl>
            <a class="a-btn a-btn--linha" href="{{ MarcaFicha::url('/app/senha') }}">Trocar senha</a>
        </section>
    </div>
@endsection
