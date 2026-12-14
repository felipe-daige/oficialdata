@php
    // Home "Investigação" (09/12/2026): Gratuito + os três primeiros planos pagos da escada, só por
    // consultas por dia. Comercial, Investigação e as abas por categoria moram em /precos.
    // Nada de preço por consulta de fonte aqui: nos planos a consulta do dia é de graça.
    $pagos = array_slice($homeAoVivo['categorias_planos']['juridico']['planos'] ?? [], 0, 3);
    $inicial = (collect($pagos)->firstWhere('is_recomendado', true) ?? ($pagos[0] ?? []))['codigo'] ?? null;
@endphp
<section class="sec sec--prices od-home-offers" id="planos" aria-labelledby="home-planos-titulo" data-home-planos>
    <div class="wrap">
        <div class="sec__head">
            <h2 id="home-planos-titulo">Comece grátis. <span>Assine quando consultar todo dia.</span></h2>
            <p>Nos planos, as consultas do dia são de graça, inclusive certidões.</p>
        </div>

        @if($gratuito = $homeAoVivo['plano_gratuito'])
            <article class="od-home-free" data-home-plano="{{ $gratuito['codigo'] }}">
                <div class="od-home-free__desktop">
                    <h3>{{ $gratuito['nome'] }} <span>{{ \App\Support\Dinheiro::brl($gratuito['preco_mes']) }}</span></h3>
                    <p>Sem mensalidade. Você paga só o que consultar, com saldo em reais.</p>
                </div>
                <p class="od-home-free__celular">Sem plano: conta grátis, paga só o que consultar.</p>
                <a class="od-home-offer__cta" href="{{ route('signup') }}">Criar conta grátis</a>
            </article>
        @endif

        @if($pagos !== [])
            <div class="od-home-offers__seletor" data-planos-seletor role="tablist" aria-label="Planos pagos">
                @foreach($pagos as $plano)
                    @php($ativo = $plano['codigo'] === $inicial)
                    <button type="button" id="aba-plano-{{ $plano['codigo'] }}" role="tab" aria-controls="plano-{{ $plano['codigo'] }}" aria-selected="{{ $ativo ? 'true' : 'false' }}" tabindex="{{ $ativo ? '0' : '-1' }}">{{ $plano['nome'] }}</button>
                @endforeach
            </div>
            <div class="od-home-offers__grid" style="--home-plans-count: {{ count($pagos) }}">
                @foreach($pagos as $coluna)
                    @php($j = $coluna['juridico_home'])
                    <article class="od-home-offer {{ $coluna['is_recomendado'] ? 'od-home-offer--featured' : '' }}" id="plano-{{ $coluna['codigo'] }}" data-home-plano="{{ $coluna['codigo'] }}">
                        <div class="od-home-offer__top">
                            <h3>{{ $coluna['nome'] }}</h3>
                            @if($coluna['is_recomendado'])<span class="od-home-offer__badge" style="background-color: #e6f1ff; color: #123765">Em destaque</span>@endif
                        </div>
                        <p class="od-home-offer__price"><strong>{{ \App\Support\Dinheiro::brl($coluna['preco_mes']) }}</strong><span>/mês</span></p>
                        <div class="od-home-offer__quota">
                            <p>@if($j['consultas'] !== null)<strong>{{ number_format($j['consultas'], 0, ',', '.') }}</strong><span>{{ $j['por'] }}</span>@else<strong>Sob consulta</strong>@endif</p>
                            <p class="od-home-offer__quota-label">consultas de graça</p>
                            <p class="od-home-offer__quota-note">Inclusive certidões.{{ ($j['diaria'] ?? false) ? ' Renovam todo dia.' : '' }}</p>
                        </div>
                        <p class="od-home-offer__regra">{{ $j['extras_label'] }}: {{ $j['extras_valor'] }}. Cartórios e fontes de terceiros à parte, com preço antes.</p>
                        <a class="od-home-offer__cta" href="{{ route('signup', ['plano' => $coluna['codigo']]) }}">Assinar<span class="sr-only"> · {{ $coluna['nome'] }}</span></a>
                    </article>
                @endforeach
            </div>
        @endif

        <div class="prices-foot"><span>Conta grátis, sem cartão.</span><a class="link" href="{{ route('precos') }}">Ver todos os planos <span aria-hidden="true">→</span></a></div>
    </div>
</section>
