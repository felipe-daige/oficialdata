{{--
    Atendimentos (docs/produtos/admin/README.md): a lista completa do Suporte, aberta por "Todos os
    Atendimentos" em Hoje. Pílulas de situação, busca e paginação de página inteira; a conversa abre
    na mesma gaveta do Hoje.
--}}
@extends('admin.layout')

@section('titulo', 'Atendimentos')
@section('subtitulo', 'Suporte')

@push('estilos')
    @include('admin.partials.atendimentos-assets')
@endpush

@section('conteudo')
    <form class="adm-busca-tela sempre" role="search" method="get" action="{{ route('app.admin.atendimentos.index') }}">
        @include('admin.partials.icone', ['nome' => 'lupa', 'tamanho' => 18])
        <input type="hidden" name="situacao" value="{{ $situacao }}">
        <input type="search" name="q" value="{{ $busca }}" placeholder="Número, assunto, nome ou e-mail" aria-label="Buscar por Número, Assunto, Nome ou E-mail" autocomplete="off" enterkeyhint="search">
    </form>

    <nav class="adm-filtros odPilulas" aria-label="Situação dos Atendimentos">
        @foreach ($filtros as $filtro)
            <a class="odPilula" href="{{ $filtro['href'] }}" @if ($filtro['atual']) aria-current="true" @endif>{{ $filtro['rotulo'] }} <b>{{ number_format($filtro['contagem'], 0, ',', '.') }}</b></a>
        @endforeach
    </nav>

    <section class="bloco" aria-labelledby="atendimentos-lista" data-admin-atendimentos>
        <div class="bt">
            <span class="ib">@include('admin.partials.icone', ['nome' => 'balao', 'tamanho' => 20])</span>
            <h2 id="atendimentos-lista">Atendimentos</h2>
        </div>
        @forelse ($linhas as $linha)
            <div class="ln" data-atendimento-linha="{{ $linha['id'] }}">
                <span class="ic">@include('admin.partials.icone', ['nome' => 'balao', 'tamanho' => 20])</span>
                <div class="tx">
                    <span class="rt">nº {{ $linha['id'] }}, {{ $linha['conta'] }}, aberto em {{ $linha['data'] }}</span>
                    <span class="dd">{{ $linha['assunto'] }}</span>
                </div>
                <span class="adm-selo">
                    @if ($linha['espera'])
                        <span class="chip at">{{ $linha['espera'] }}</span>
                    @elseif ($linha['status'] === \App\Models\SuporteAtendimento::RESOLVIDO)
                        <span class="chip ok">Resolvido</span>
                    @else
                        <span class="chip ci">{{ $linha['status'] === \App\Models\SuporteAtendimento::EM_ANDAMENTO ? 'Em Andamento' : 'Respondemos' }}</span>
                    @endif
                </span>
                <button type="button" class="odBotao" data-atendimento="{{ $linha['id'] }}" aria-label="Abrir Atendimento {{ $linha['id'] }}">Abrir</button>
            </div>
        @empty
            <p class="vazio">{{ $busca !== '' ? 'Nenhum atendimento encontrado para esta busca.' : 'Nenhum atendimento nesta situação.' }}</p>
        @endforelse
        @include('admin.partials.paginacao', ['lista' => $lista])
    </section>
@endsection
