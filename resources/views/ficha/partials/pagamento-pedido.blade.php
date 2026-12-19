<section class="t-dados" aria-labelledby="t-dados-titulo">
    <h2 class="a-sr" id="t-dados-titulo">Pagamento e dados do pedido</h2>
    <dl>
        <div><dt>Pedido</dt><dd>nº {{ $c['id'] }}</dd></div>
        <div><dt>Código</dt><dd>{{ $c['codigo'] }}</dd></div>
        <div><dt>Feito em</dt><dd>{{ $c['pedidoEm'] }}</dd></div>
        @if (! $c['meu'] && $c['quem'] && $daConta)
            <div><dt>Quem pediu</dt><dd>{{ $c['quem'] }}</dd></div>
        @endif
        @if ($c['ate'] ?? null)
            <div><dt>PDF guardado até</dt><dd>{{ $c['ate'] }}</dd></div>
        @endif
        <div class="t-dados__total"><dt>{{ $c['rotuloPagamento'] }}</dt><dd>{{ $c['custoFinal'] }}</dd></div>
        @foreach ($c['resumoPagamento'] as [$rotulo, $valor])
            <div @class(['t-dados__credito' => $rotulo === 'Devolvido'])>
                <dt>{{ $rotulo }}</dt><dd>{{ $rotulo === 'Devolvido' ? '− ' : '' }}{{ $valor }}</dd>
            </div>
        @endforeach
    </dl>
    @if ($c['estado'] === 'pronto')
        <a class="a-btn a-btn--linha" href="{{ $c['pedirDeNovo'] }}" @if ($repetir) data-relatorio data-titulo="{{ $c['ficha'] }}" @endif>@include('ficha.partials.icone', ['nome' => 'historico'])Pedir de novo</a>
    @endif
</section>
