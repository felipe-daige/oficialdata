{{-- Pagamento e dados do pedido, embaixo da ficha simples e das telas de resultado. `$c` vem de AreaFicha::cartao(). --}}
<details class="a-mais">
    <summary>Pagamento e dados do pedido</summary>
    <dl class="a-valores">
        @foreach ($c['valores'] as [$rotulo, $valor])
            <div><dt>{{ $rotulo }}</dt><dd>{{ $valor }}</dd></div>
        @endforeach
        @if (! $c['meu'] && $c['quem'] && ($mostrarQuem ?? true))
            <div><dt>Quem pediu</dt><dd>{{ $c['quem'] }}</dd></div>
        @endif
        <div><dt>Número do pedido</dt><dd>{{ $c['id'] }}</dd></div>
        <div><dt>Feito em</dt><dd>{{ $c['pedidoEm'] }}</dd></div>
    </dl>
</details>
