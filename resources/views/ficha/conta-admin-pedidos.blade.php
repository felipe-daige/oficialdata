@extends('ficha.layout', ['area' => 'admin'])
@php
    use App\Models\FichaPedido;
    use App\Support\Ficha\AreaFicha;
    use App\Support\Ficha\MarcaFicha;
    use App\Support\Ficha\ProdutosFicha;
    $url = MarcaFicha::url('/conta/admin/pedidos');
    $filtros = ['' => 'Todos', FichaPedido::ATENCAO => 'Precisam de atenção'] + FichaPedido::ROTULOS;
@endphp

@section('conteudo')
    <header class="a-cab"><h1>Todos os pedidos</h1></header>
    <section class="a-painel-conta a-triagem" aria-label="Busca e filtros">
        <form action="{{ $url }}" method="GET" class="a-triagem-busca" role="search">
            @if ($situacao !== '')<input type="hidden" name="situacao" value="{{ $situacao }}">@endif
            <label class="a-campo" for="busca-pedidos">Número do pedido ou matrícula
                <input type="search" id="busca-pedidos" name="busca" maxlength="120" value="{{ $busca }}">
            </label>
            <button class="a-btn" type="submit">Buscar</button>
        </form>
        <nav class="a-situacoes" aria-label="Filtrar por situação">
            @foreach ($filtros as $chave => $rotulo)
                @php
                    $query = http_build_query(array_filter(['busca' => $busca, 'situacao' => $chave], fn ($v) => $v !== ''));
                    $quantidade = $chave === '' ? $contagens->sum() : $contagens->get($chave, 0);
                @endphp
                <a href="{{ $url.($query !== '' ? '?'.$query : '') }}" @if ($situacao === $chave) aria-current="page" @endif>
                    {{ $rotulo }} <span>{{ $quantidade }}</span>
                </a>
            @endforeach
        </nav>
    </section>

    <section class="a-painel-conta a-pedidos-admin" aria-labelledby="resumo-pedidos">
        <header>
            <h2 id="resumo-pedidos">{{ $pedidos->total() }} {{ $pedidos->total() === 1 ? 'pedido' : 'pedidos' }}</h2>
            @if ($busca !== '' || $situacao !== '')<a href="{{ $url }}">Limpar filtros</a>@endif
        </header>
        @if ($pedidos->isEmpty())
            <p class="a-admin-vazio">{{ $busca !== '' || $situacao !== '' ? 'Nenhum pedido encontrado com esses filtros.' : ($pedidos->total() ? 'Nenhum pedido nesta página.' : 'Nenhum pedido ainda.') }}</p>
        @else
            <ul class="a-admin-lista">
                @foreach ($pedidos as $p)
                    <li>
                        <div class="a-admin-imovel">
                            <a href="{{ MarcaFicha::url('/pedidos/'.$p->token) }}">Pedido #{{ $p->id }}</a>
                            <strong>{{ $p->descricao() }}</strong>
                            <span>{{ ProdutosFicha::buscar($p->produto)['nome'] ?? $p->produto }}</span>
                        </div>
                        <div class="a-admin-situacao">
                            <span class="a-status-pedido" data-status="{{ $p->status }}">{{ FichaPedido::ROTULOS[$p->status] ?? $p->status }}</span>
                            @if ($p->motivo_atencao)<p>{{ $p->motivo_atencao }}</p>@endif
                        </div>
                        <div class="a-admin-quem">
                            <span>Solicitante</span>
                            <p>{{ ($p->autor ?? $p->user)?->email ?? 'Não informado' }}</p>
                        </div>
                        <div class="a-admin-valor">
                            <strong>{{ AreaFicha::brl((float) $p->valor) }}</strong>
                            <time datetime="{{ $p->created_at?->toIso8601String() }}">{{ $p->created_at?->timezone(AreaFicha::FUSO)->format('d/m/Y H:i') }}</time>
                        </div>
                    </li>
                @endforeach
            </ul>
        @endif
        @if ($pedidos->hasPages())
            <nav class="a-admin-paginas" aria-label="Páginas de pedidos">
                @if ($pedidos->previousPageUrl())<a rel="prev" href="{{ $pedidos->previousPageUrl() }}">Anterior</a>@endif
                <span>Página {{ $pedidos->currentPage() }} de {{ $pedidos->lastPage() }}</span>
                @if ($pedidos->nextPageUrl())<a rel="next" href="{{ $pedidos->nextPageUrl() }}">Próxima</a>@endif
            </nav>
        @endif
    </section>
@endsection
