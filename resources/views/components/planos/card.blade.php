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
    $cotaVitrine = $vitrine ? ($coluna['plano']->capabilities['consultas_inclusas_mes'] ?? null) : null;
    if ($cotaVitrine !== null) {
        $itens = array_values(array_filter($itens, fn ($item) => $item[0] !== 'Consultas ordinárias'));
    }
@endphp
<article {{ $attributes->class(['od-plan-card', 'od-plan-card--featured' => $destaque, 'od-plan-card--horizontal' => in_array($codigo, ['free', 'empresarial'])]) }}
    data-home-plan="{{ $codigo }}" data-plano-card="{{ $codigo }}" @if($destaque) data-destaque @endif>
    <div class="od-plan-card__intro">
        <div class="od-plan-card__name">
            <h3>{{ $coluna['nome'] }}</h3>
            @if($destaque)<span class="od-plan-card__badge" style="background-color: #e6f1ff; color: #123765">Em destaque</span>@endif
    </div>
    <p class="od-plan-card__price">
        @if($codigo === 'free')
            <strong>R$&nbsp;0</strong><span>/mês</span>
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
    @elseif($ciclo === 'publico')
        <p class="od-plan-card__note" data-plan-billing-note data-monthly-note="Cobrança mensal" data-annual-note="R$ {{ number_format($anual, 0, ',', '.') }} cobrados ao ano">Cobrança mensal</p>
    @elseif($ciclo === 'app')
        <p class="od-plan-card__note" data-preco-nota data-nota-mensal="Cobrança mensal" data-nota-anual="R$ {{ number_format($anual, 0, ',', '.') }} cobrados ao ano">Cobrança mensal</p>
    @else
        <p class="od-plan-card__note">Cobrança mensal</p>
    @endif
    <div class="od-plan-card__action">{{ $slot }}</div>
    </div>
    <div class="od-plan-card__benefits">
        @if($cotaVitrine !== null)
            <div class="od-plan-card__quota"><strong>{{ $cotaVitrine }}/mês</strong><span>Consultas ordinárias<br>incluindo certidões</span></div>
        @endif
        <p class="od-plan-card__included">O que está incluído</p>
        <ul class="od-plan-card__features">
            @foreach($itens as [$rotulo, $valor])
                <li><strong>{{ $rotulo }}</strong><span>{{ $valor }}</span></li>
            @endforeach
        </ul>

    </div>
</article>
