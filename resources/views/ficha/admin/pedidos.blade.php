@extends('ficha.layout')

@php
    use App\Services\Ficha\AdminPedidosFicha;
    use App\Support\Ficha\AreaFicha;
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
            <div class="a-admin-caixa a-admin-tabela">
                <table>
                    <thead>
                        <tr>
                            <th scope="col">Nº</th><th scope="col">Produto</th><th scope="col">Imóvel / cidade</th><th scope="col">Cliente</th>
                            <th scope="col">Situação</th><th scope="col">Valor</th><th scope="col">Cartório</th><th scope="col">Pago em</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($pedidos as $p)
                            <tr>
                                <th scope="row"><a href="{{ route('ficha.admin.pedido', $p) }}" aria-label="Abrir pedido #{{ $p->id }}">#{{ $p->id }}</a></th>
                                <td>{{ AdminPedidosFicha::produto($p->produto) }}</td>
                                <td class="a-admin-col-extra">{{ AdminPedidosFicha::mascarar(trim($p->descricao(), ', ')) }}</td>
                                <td class="a-admin-col-extra">{{ $p->user?->email ?? 'Indisponível' }}</td>
                                <td>
                                    @include('ficha.admin.selo', ['pedido' => $p])
                                    @if ($p->motivo_atencao)
                                        <p class="a-fina a-admin-col-extra">{{ \Illuminate\Support\Str::limit(AdminPedidosFicha::mascarar($p->motivo_atencao), 137) }}</p>
                                    @endif
                                </td>
                                <td class="a-admin-valor">{{ AreaFicha::brl($p->valor) }}</td>
                                <td class="a-admin-col-extra">{{ AreaFicha::brl($p->emolumento) }}</td>
                                <td class="a-admin-col-extra">
                                    @if ($p->pago_em)
                                        <time datetime="{{ $p->pago_em->toIso8601String() }}">{{ $p->pago_em->timezone(AdminPedidosFicha::FUSO)->format('d/m H:i') }}</time>
                                    @else
                                        <span class="a-fina">Pendente</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
        @include('ficha.admin.paginacao', ['paginador' => $pedidos, 'rotulo' => 'Páginas de pedidos'])
    </section>
@endsection
