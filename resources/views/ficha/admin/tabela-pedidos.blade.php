@php
    use App\Services\Ficha\AdminPedidosFicha;
    use App\Support\Ficha\AreaFicha;
@endphp
<div class="a-admin-caixa a-admin-tabela">
    <table>
        <thead>
            <tr>
                <th scope="col">Nº</th><th scope="col">Produto</th><th scope="col">Imóvel / cidade</th><th scope="col">Cliente</th>
                <th scope="col">Situação</th><th scope="col">Valor</th><th scope="col">Emolumento</th><th scope="col">Pago em</th>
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
