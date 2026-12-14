@extends('ficha.layout')

@php
    use App\Services\Ficha\AdminOrigemFicha;
    use App\Services\Ficha\AdminPedidosFicha;
    use App\Support\Ficha\AreaFicha;
@endphp

@section('conteudo')
    <header class="a-cab">
        <h1>Origem</h1>
        <form class="a-origem-periodo" method="get" action="{{ route('ficha.admin.origem') }}">
            @if ($soSemCompra)<input type="hidden" name="sem_compra" value="1">@endif
            <label class="a-campo">Período
                <select name="periodo">
                    @foreach (AdminOrigemFicha::PERIODOS as $chave => $texto)
                        <option value="{{ $chave }}" @selected($periodo === (string) $chave)>{{ $texto }}</option>
                    @endforeach
                </select>
            </label>
            <button class="a-btn" type="submit">Aplicar</button>
        </form>
    </header>

    <section class="a-admin-bloco" aria-labelledby="origem-campanhas">
        <h2 id="origem-campanhas">Campanhas</h2>
        @if ($campanhas->isEmpty())
            <p class="a-admin-caixa a-admin-vazio">Nenhuma atividade no período.</p>
        @else
            <div class="a-admin-caixa a-clientes-tabela a-origem-tabela">
                <table>
                    <thead>
                        <tr>
                            <th scope="col">Origem / campanha</th>
                            <th scope="col">Contas</th>
                            <th scope="col">Pix gerados</th>
                            <th scope="col">Pix pagos</th>
                            <th scope="col">Conversão</th>
                            <th scope="col">Receita estimada</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($campanhas as $grupo)
                            <tr>
                                <th scope="row">{{ AdminOrigemFicha::rotulo($grupo['fonte'], $grupo['campanha']) }}</th>
                                <td><span class="a-clientes-rotulo" aria-hidden="true">Contas</span>{{ $grupo['contas'] }}</td>
                                <td><span class="a-clientes-rotulo" aria-hidden="true">Pix gerados</span>{{ $grupo['pix_gerados'] }}</td>
                                <td><span class="a-clientes-rotulo" aria-hidden="true">Pix pagos</span>{{ $grupo['pix_pagos'] }}</td>
                                <td><span class="a-clientes-rotulo" aria-hidden="true">Conversão</span>{{ $grupo['conversao'] === null ? '-' : number_format($grupo['conversao'], 0, ',', '.').'%' }}</td>
                                <td><span class="a-clientes-rotulo" aria-hidden="true">Receita estimada</span>{{ AreaFicha::brl((float) $grupo['receita']) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <p class="a-fina a-origem-criterio">A conversão considera os Pix gerados no período. A receita estimada desconta cartório e devoluções dos pedidos pagos no período.</p>
        @endif
    </section>

    <section class="a-admin-bloco" aria-labelledby="origem-desistiram">
        <div class="a-admin-subcab">
            <h2 id="origem-desistiram">Desistiram <span class="a-fina">({{ $desistiram->total() }})</span></h2>
            <form class="a-origem-filtro" method="get" action="{{ route('ficha.admin.origem') }}">
                <input type="hidden" name="periodo" value="{{ $periodo }}">
                <label><input type="checkbox" name="sem_compra" value="1" @checked($soSemCompra)> Só quem não comprou depois</label>
                <button class="a-btn a-btn--linha" type="submit">Filtrar</button>
            </form>
        </div>
        @if ($desistiram->isEmpty())
            <p class="a-admin-caixa a-admin-vazio">Nenhum Pix vencido sem pagamento encontrado.</p>
        @else
            <div class="a-admin-caixa a-clientes-tabela a-origem-tabela a-origem-desistiram">
                <table>
                    <thead>
                        <tr>
                            <th scope="col">Pix gerado em</th>
                            <th scope="col">Cliente</th>
                            <th scope="col">Pedido</th>
                            <th scope="col">Valor</th>
                            <th scope="col">Origem / campanha</th>
                            <th scope="col">Comprou depois?</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($desistiram as $pedido)
                            <tr>
                                <td><span class="a-clientes-rotulo" aria-hidden="true">Pix gerado em</span><time datetime="{{ $pedido->pix_em->toIso8601String() }}">{{ $pedido->pix_em->timezone(AdminPedidosFicha::FUSO)->format('d/m H:i') }}</time></td>
                                <td>
                                    <div class="a-origem-email">
                                        <span>{{ $pedido->email }}</span>
                                        <button type="button" class="a-link" data-copiar="{{ $pedido->email }}" aria-label="Copiar e-mail de {{ $pedido->email }}" hidden>Copiar e-mail</button>
                                        <span class="a-fina" role="status"></span>
                                    </div>
                                </td>
                                <th scope="row">
                                    <a href="{{ route('ficha.admin.pedido', $pedido) }}">#{{ $pedido->id }} · {{ AdminPedidosFicha::produto($pedido->produto) }}</a>
                                </th>
                                <td><span class="a-clientes-rotulo" aria-hidden="true">Valor</span>{{ AreaFicha::brl($pedido->valor) }}</td>
                                <td><span class="a-clientes-rotulo" aria-hidden="true">Origem / campanha</span>{{ AdminOrigemFicha::rotulo($pedido->fonte, $pedido->campanha) }}</td>
                                <td><span class="a-clientes-rotulo" aria-hidden="true">Comprou depois?</span>{{ $pedido->comprou_depois ? 'Sim' : 'Não' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
        @include('ficha.admin.paginacao', ['paginador' => $desistiram, 'rotulo' => 'Páginas de Pix vencidos'])
    </section>
@endsection
