@props(['coluna', 'ciclo' => null, 'itens' => null, 'vitrine' => false])
@once
    @include('components.planos.styles')
@endonce
@php
    $codigo = $coluna['codigo'];
    $mensal = (float) $coluna['preco_mes'];
    $anual = (float) ($coluna['preco_ano'] ?? 0);
    $destaque = (bool) ($coluna['is_recomendado'] ?? false);
    $itens = $itens ?? \App\Support\Planos\MatrizPlanos::itensCard($coluna);
    $cota = $vitrine ? \App\Support\Planos\MatrizPlanos::cotaCard($coluna) : null;
    if ($cota !== null) {
        $itens = array_values(array_filter($itens, fn ($item) => ! in_array($item[0], ['Consultas ordinárias', 'Consultas gratuitas'], true)));
    }
@endphp
<article {{ $attributes->class(['od-plan-card', 'od-plan-card--featured' => $destaque]) }}
    data-home-plan="{{ $codigo }}" data-plano-card="{{ $codigo }}" data-categoria="{{ $coluna['categoria'] ?? 'juridico' }}" @if($destaque) data-destaque @endif>
    <div class="od-plan-card__intro">
        <div class="od-plan-card__name">
            <h3>{{ $coluna['nome'] }}</h3>
            @if($destaque)<span class="od-plan-card__badge" style="background-color: #e6f1ff; color: #123765">Em destaque</span>@endif
    </div>
    <p class="od-plan-card__price">
        @if($codigo === 'free')
            <strong>R$&nbsp;0</strong><span>/mês</span>
        @elseif($coluna['sob_consulta'] ?? false)
            <strong>Sob consulta</strong>
        @elseif($ciclo === 'publico')
            <strong data-plan-price data-monthly="{{ $mensal }}" data-annual-monthly="{{ $anual / 12 }}">R$&nbsp;{{ number_format($mensal, 0, ',', '.') }}</strong><span>/mês</span>
        @elseif($ciclo === 'app')
            <strong>R$&nbsp;<span data-preco data-preco-mensal="{{ number_format($mensal, 0, ',', '.') }}" data-preco-anual="{{ number_format($anual / 12, 0, ',', '.') }}">{{ number_format($mensal, 0, ',', '.') }}</span></strong><span data-preco-sufixo>/mês</span>
        @else
            <strong>R$&nbsp;{{ number_format($mensal, 0, ',', '.') }}</strong><span>/mês</span>
        @endif
    </p>
    @if($codigo === 'free')
        <p class="od-plan-card__note">Sem mensalidade · uso avulso pelo saldo</p>
    @elseif($coluna['sob_consulta'] ?? false)
        <p class="od-plan-card__note">Proposta para o volume da sua operação</p>
    @elseif($ciclo === 'publico')
        <p class="od-plan-card__note" data-plan-billing-note data-monthly-note="Cobrança mensal" data-annual-note="R$ {{ number_format($anual, 0, ',', '.') }} cobrados ao ano">Cobrança mensal</p>
    @elseif($ciclo === 'app')
        <p class="od-plan-card__note" data-preco-nota data-nota-mensal="Cobrança mensal" data-nota-anual="R$ {{ number_format($anual, 0, ',', '.') }} cobrados ao ano">Cobrança mensal</p>
    @else
        <p class="od-plan-card__note">Cobrança mensal</p>
    @endif
    @if($cota !== null)
        {{-- A cota é o que diferencia os planos: número grande e rótulo legível, nunca rodapé miúdo (2026-10-14).
             "Gratuitas" explícito: dentro da cota a consulta não debita saldo — "15 consultas" sozinho lia como pacote pago. --}}
        <div class="od-plan-card__quota" data-cota-mensal="{{ $cota['data'] }}"><p class="od-plan-card__quota-valor"><strong class="od-plan-card__quota-num">{{ $cota['numero'] }}</strong>@if($cota['por'] !== '')<span class="od-plan-card__quota-per">{{ $cota['por'] }}</span>@endif</p><span class="od-plan-card__quota-txt">{{ $cota['rotulo'] }}</span><span class="od-plan-card__quota-hint">{{ $cota['nota'] }}</span></div>
    @endif
    {{-- Botão logo abaixo de preço e cota, antes da lista (hierarquia de 2026-10-14, referência Jusfy). --}}
    <div class="od-plan-card__action">{{ $slot }}</div>
    </div>
    <div class="od-plan-card__benefits">
        <p class="od-plan-card__included">O que está incluído</p>
        <ul class="od-plan-card__features">
            @foreach($itens as [$rotulo, $valor])
                <li><svg class="od-plan-card__check" viewBox="0 0 16 16" aria-hidden="true"><path d="M3 8.5l3 3 7-7" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>@php [$antes, $destaque, $depois] = \App\Support\Planos\MatrizPlanos::fraseItem($rotulo, (string) $valor); @endphp<span>{{ $antes }}<strong>{{ $destaque }}</strong>{{ $depois }}</span></li>
            @endforeach
        </ul>

    </div>
</article>
