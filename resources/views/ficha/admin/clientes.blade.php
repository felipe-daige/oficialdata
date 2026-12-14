@extends('ficha.layout')

@php
    use App\Services\Ficha\AdminClientesFicha;
    use App\Services\Ficha\AdminPedidosFicha;
    use App\Services\Ficha\AssinaturaFicha;
    use App\Support\Ficha\AreaFicha;
@endphp

@section('conteudo')
    <header class="a-cab"><h1>Clientes</h1></header>
    <form action="{{ route('ficha.admin.clientes') }}" method="GET" class="a-admin-caixa a-clientes-filtros" aria-label="Busca e filtros de clientes">
        <label class="a-campo">Buscar cliente
            <input type="search" name="busca" maxlength="190" value="{{ $busca }}" placeholder="Nome, e-mail ou CPF/CNPJ">
        </label>
        <label class="a-campo">Filtro
            <select name="filtro">
                @foreach (AdminClientesFicha::FILTROS as $chave => $rotulo)
                    <option value="{{ $chave }}" @selected($filtro === $chave)>{{ $rotulo }}</option>
                @endforeach
            </select>
        </label>
        <button class="a-btn" type="submit">Buscar</button>
    </form>

    <section class="a-admin-bloco" aria-labelledby="contas-ficha">
        <div class="a-admin-subcab">
            <h2 id="contas-ficha">{{ $clientes->total() }} {{ $clientes->total() === 1 ? 'conta' : 'contas' }}</h2>
            @if ($busca !== '' || $filtro !== '')<a class="a-link" href="{{ route('ficha.admin.clientes') }}">Limpar filtros</a>@endif
        </div>
        @if ($clientes->isEmpty())
            <p class="a-admin-caixa a-admin-vazio">Nenhum cliente encontrado.</p>
        @else
            <div class="a-admin-caixa a-clientes-tabela">
                <table>
                    <thead>
                        <tr>
                            <th scope="col">Nome</th>
                            <th scope="col">E-mail</th>
                            <th scope="col">Desde</th>
                            <th scope="col">Origem</th>
                            <th scope="col">Plano</th>
                            <th scope="col">Saldo</th>
                            <th scope="col">Pedidos</th>
                            <th scope="col">Pago</th>
                        </tr>
                    </thead>
                    @foreach ($clientes as $titular)
                        @php
                            $assinatura = $titular->subscription;
                            $plano = AssinaturaFicha::ehPlanoFicha($assinatura?->plan) && $assinatura->vigente() ? $assinatura->plan->nome : null;
                        @endphp
                        <tbody>
                            <tr class="a-clientes-titular" data-cliente="{{ $titular->id }}">
                                <th scope="row">
                                    <a href="{{ route('ficha.admin.cliente', $titular) }}">{{ AdminClientesFicha::nome($titular) }}</a>
                                    @include('ficha.admin.cliente-selos', ['pessoa' => $titular])
                                </th>
                                <td class="a-clientes-email">{{ $titular->email }}</td>
                                <td><span class="a-clientes-rotulo" aria-hidden="true">Desde</span><time datetime="{{ $titular->created_at?->toIso8601String() }}">{{ $titular->created_at?->timezone(AdminPedidosFicha::FUSO)->format('d/m/Y') ?? '-' }}</time></td>
                                <td><span class="a-clientes-rotulo" aria-hidden="true">Origem</span>{{ AdminClientesFicha::origem($titular) }}</td>
                                <td><span class="a-clientes-rotulo" aria-hidden="true">Plano</span>{{ $plano ?? '-' }}</td>
                                <td><span class="a-clientes-rotulo" aria-hidden="true">Saldo</span>{{ AreaFicha::brl((float) $titular->credits) }}</td>
                                <td><span class="a-clientes-rotulo" aria-hidden="true">Pedidos</span>{{ $titular->pedidos_total }}</td>
                                <td><span class="a-clientes-rotulo" aria-hidden="true">Pago</span>{{ AreaFicha::brl((float) $titular->pago_total) }}</td>
                            </tr>
                            @foreach ($titular->ownedAccount?->members ?? [] as $vinculo)
                                @continue(! $vinculo->user)
                                @php $membro = $vinculo->user; @endphp
                                <tr class="a-clientes-membro" data-cliente="{{ $membro->id }}">
                                    <th scope="row">
                                        <a href="{{ route('ficha.admin.cliente', $membro) }}">{{ AdminClientesFicha::nome($membro) }}</a>
                                        @include('ficha.admin.cliente-selos', ['pessoa' => $membro])
                                    </th>
                                    <td class="a-clientes-email">{{ $membro->email }}<span class="a-fina">Equipe de {{ AdminClientesFicha::nome($titular) }}</span></td>
                                    <td><span class="a-clientes-rotulo" aria-hidden="true">Desde</span><time datetime="{{ $membro->created_at?->toIso8601String() }}">{{ $membro->created_at?->timezone(AdminPedidosFicha::FUSO)->format('d/m/Y') ?? '-' }}</time></td>
                                    <td><span class="a-clientes-rotulo" aria-hidden="true">Origem</span>{{ AdminClientesFicha::origem($membro) }}</td>
                                    <td class="a-clientes-sem-metrica">-</td>
                                    <td class="a-clientes-sem-metrica">-</td>
                                    <td><span class="a-clientes-rotulo" aria-hidden="true">Pedidos feitos</span>{{ $totaisAutores->get($titular->id.':'.$membro->id)?->total ?? 0 }}</td>
                                    <td class="a-clientes-sem-metrica">-</td>
                                </tr>
                            @endforeach
                        </tbody>
                    @endforeach
                </table>
            </div>
        @endif
        @include('ficha.admin.paginacao', ['paginador' => $clientes, 'rotulo' => 'Páginas de clientes'])
    </section>
@endsection
