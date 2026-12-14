@extends('ficha.layout')

@php
    use App\Services\Ficha\AdminPedidosFicha;
    $url = route('ficha.admin.pedidos');
@endphp

@section('conteudo')
    <header class="a-cab"><h1>Pedidos</h1></header>
    <div class="a-admin-caixa a-admin-filtros">
        <form action="{{ $url }}" method="GET" class="a-admin-busca" aria-label="Busca e filtros">
            <label class="a-campo a-admin-termo">Buscar pedido
                <input type="search" name="busca" maxlength="120" value="{{ $busca }}" placeholder="Nº, matrícula, e-mail, token ou protocolo">
            </label>
            <label class="a-campo">Situação
                <select name="situacao">
                    <option value="">Todas</option>
                    @foreach (AdminPedidosFicha::SITUACOES as $chave => $rotulo)
                        <option value="{{ $chave }}" @selected($situacao === $chave)>{{ $rotulo }}</option>
                    @endforeach
                </select>
            </label>
            <label class="a-campo">Produto
                <select name="produto">
                    <option value="">Todos</option>
                    @foreach ($produtos as $chave => $nome)
                        <option value="{{ $chave }}" @selected($produto === $chave)>{{ $nome }}</option>
                    @endforeach
                </select>
            </label>
            <label class="a-campo">Período
                <select name="periodo">
                    @foreach (AdminPedidosFicha::PERIODOS as $chave => $rotulo)
                        <option value="{{ $chave }}" @selected($periodo === (string) $chave)>{{ $rotulo }}</option>
                    @endforeach
                </select>
            </label>
            <button class="a-btn" type="submit">Buscar</button>
        </form>
        <nav class="a-admin-contagens" aria-label="Contagens por situação">
            @foreach (['' => 'Todas'] + AdminPedidosFicha::SITUACOES as $chave => $rotulo)
                <a href="{{ route('ficha.admin.pedidos', array_filter(['busca' => $busca, 'produto' => $produto, 'periodo' => $periodo, 'situacao' => $chave], fn ($valor) => $valor !== '')) }}"
                    @if ($situacao === $chave) aria-current="page" @endif>{{ $rotulo }} <strong>{{ $chave === '' ? $contagens->sum() : $contagens->get($chave, 0) }}</strong></a>
            @endforeach
        </nav>
    </div>

    <section class="a-admin-bloco" aria-labelledby="resumo-pedidos">
        <div class="a-admin-subcab">
            <h2 id="resumo-pedidos">{{ $pedidos->total() }} {{ $pedidos->total() === 1 ? 'pedido' : 'pedidos' }}</h2>
            @if ($busca !== '' || $situacao !== '' || $produto !== '' || $periodo !== '30')
                <a class="a-link" href="{{ $url }}">Limpar filtros</a>
            @endif
        </div>
        @if ($pedidos->isEmpty())
            <p class="a-admin-caixa a-admin-vazio">Nenhum pedido {{ $pedidos->total() ? 'nesta página.' : 'encontrado.' }}</p>
        @else
            @include('ficha.admin.tabela-pedidos')
        @endif
        @include('ficha.admin.paginacao', ['paginador' => $pedidos, 'rotulo' => 'Páginas de pedidos'])
    </section>
@endsection
