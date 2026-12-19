@extends('ficha.layout', ['area' => 'pessoas'])
@php
    use App\Support\Ficha\FichaDaPessoa;
    use App\Support\Ficha\MarcaFicha;
    $url = MarcaFicha::url('/app/pessoas'.($registro ? '/'.$registro->id : ''));
    $valor = fn ($chave, $padrao = '') => is_string($v = old($chave, $padrao)) ? $v : '';
@endphp

@section('conteudo')
    @unless ($painel)
        <a class="pp-voltar" href="{{ $url }}">@include('ficha.partials.icone', ['nome' => 'voltar'])Voltar</a>
        <header class="a-cab"><h1>{{ $registro ? 'Editar pessoa' : 'Adicionar pessoa' }}</h1></header>
    @endunless
    <div class="{{ $painel ? 'a pedido-incorporado' : 'a-painel-conta' }}">
        @if ($registro)
            <p class="a-datilo">{{ $registro->tipo === 'PF' ? 'CPF' : 'CNPJ' }} {{ FichaDaPessoa::mascarar($registro->documento) }}</p>
        @else
            @if (\App\Services\Api\DocumentosPessoaApi::contaLiberada('cpf-pelo-nome', auth()->user()) && \App\Support\Ficha\DocumentosFicha::vende(\App\Support\Ficha\DocumentosFicha::buscar('cpf-pelo-nome')))
                <a class="a-link pp-so-nome" target="_top" href="{{ MarcaFicha::url('/app/certidoes/cpf-pelo-nome/pedir') }}">Só tenho o nome</a>
            @endif
            <p>O cadastro é grátis. Você pode pedir consultas depois.</p>
        @endif
        <form method="POST" action="{{ $url }}" class="a-perfil-form" data-pessoa-form novalidate>
            @csrf
            @unless ($registro)
                <div class="a-campo">
                    <label for="documento">CPF ou CNPJ</label>
                    <input id="documento" name="documento" data-mascara="documento" required value="{{ $valor('documento') }}" aria-describedby="erro-documento">
                    <p class="a-erro" id="erro-documento" role="alert">{{ $errors->first('documento') }}</p>
                </div>
            @endunless
            <div class="a-campo">
                <label for="nome">Nome ou razão social</label>
                <input id="nome" name="nome" data-mascara="nome" required maxlength="200" autocomplete="off" value="{{ $valor('nome', $registro?->nome) }}" aria-describedby="erro-nome">
                <p class="a-erro" id="erro-nome" role="alert">{{ $errors->first('nome') }}</p>
            </div>
            @if ($registro?->tipo !== 'PJ')
                <div class="a-campo">
                    <label for="nascimento">Nascimento (opcional, só para CPF)</label>
                    <input id="nascimento" name="nascimento" type="date" min="1900-01-01" value="{{ $valor('nascimento', $registro?->nascimento?->format('Y-m-d')) }}" aria-describedby="erro-nascimento">
                    <p class="a-erro" id="erro-nascimento" role="alert">{{ $errors->first('nascimento') }}</p>
                </div>
            @endif
            <button type="submit" class="a-btn">{{ $registro ? 'Salvar alterações' : 'Adicionar pessoa' }}</button>
            <p class="a-erro" role="alert" data-falha></p>
        </form>
    </div>
@endsection

@push('scripts')
    <script src="{{ MarcaFicha::url('js/ficha-pessoa-form.js') }}?v={{ filemtime(public_path('js/ficha-pessoa-form.js')) }}" defer></script>
@endpush
