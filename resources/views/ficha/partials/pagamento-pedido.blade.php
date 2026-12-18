<section class="t-dados" aria-labelledby="t-dados-titulo">
    <h2 id="t-dados-titulo">@include('ficha.partials.icone', ['nome' => 'recibo'])Pagamento e dados do pedido</h2>
    <div class="t-dados__colunas">
        <div class="t-dados__resumo">
            <div class="t-dados__total">
                <span>{{ $c['rotuloPagamento'] }}</span>
                <strong>{{ $c['custoFinal'] }}</strong>
            </div>
            <dl class="t-dados__lista">
                @foreach ($c['resumoPagamento'] as [$rotulo, $valor])
                    <div @class(['t-dados__credito' => $rotulo === 'Devolvido'])>
                        <dt>{{ $rotulo }}</dt><dd>{{ $rotulo === 'Devolvido' ? '− ' : '' }}{{ $valor }}</dd>
                    </div>
                @endforeach
            </dl>
        </div>
        <dl class="t-dados__lista t-dados__info">
            <div><dt>@include('ficha.partials.icone', ['nome' => 'documento'])Pedido</dt><dd>nº {{ $c['id'] }} · <span class="a-datilo">{{ $c['codigo'] }}</span></dd></div>
            <div><dt>@include('ficha.partials.icone', ['nome' => 'relogio'])Feito em</dt><dd>{{ $c['pedidoEm'] }}</dd></div>
            @if (! $c['meu'] && $c['quem'] && $daConta)
                <div><dt>@include('ficha.partials.icone', ['nome' => 'perfil'])Quem pediu</dt><dd>{{ $c['quem'] }}</dd></div>
            @endif
            @if ($c['ate'] ?? null)
                <div><dt>@include('ficha.partials.icone', ['nome' => 'pasta'])PDF guardado até</dt><dd>{{ $c['ate'] }}</dd></div>
            @endif
        </dl>
    </div>
    @if ($c['estado'] === 'pronto' || $daConta)
        <div class="t-dados__acoes">
            @if ($c['estado'] === 'pronto')
                <a class="a-btn a-btn--linha" href="{{ $c['pedirDeNovo'] }}" @if ($repetir) data-relatorio data-titulo="{{ $c['ficha'] }}" @endif>@include('ficha.partials.icone', ['nome' => 'historico'])Pedir de novo</a>
            @endif
            @if ($daConta)<a class="t-dados__voltar" href="{{ \App\Support\Ficha\MarcaFicha::url('/app/pedidos') }}">@include('ficha.partials.icone', ['nome' => 'voltar'])Voltar aos pedidos</a>@endif
        </div>
    @endif
</section>
