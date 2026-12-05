{{-- Imóveis e cartório (04/12/2026): tudo o que se vende do registro de imóveis, por necessidade do cliente.
     Seções e produtos vêm de `ImoveisPublicos::secoes()`; o cartão é o mesmo do catálogo público
     (`partials/catalogo-card`), então preço e "Em breve" nunca divergem da vitrine. O estilo do cartão chega pelo
     `modal-catalogo` incluído no fim; o desta página fica aqui, inline, para não depender de build do Vite. --}}
@include('landing_page.solucoes._estilos')
@push('structured-data')
@include('landing_page.partials.breadcrumb-schema', ['trail' => [
    ['name' => 'Início', 'url' => url('/')],
    ['name' => $produto['nome'], 'url' => url('/solucoes/'.$slug)],
]])
@endpush
<style>
    .od-imoveis__secao { padding-block: 44px; border-top: 1px solid #e8edf4; scroll-margin-top: 96px; }
    .od-imoveis__secao:first-of-type { border-top: 0; }
    .od-imoveis__cab { max-width: 760px; }
    .od-imoveis__cab h2 { margin: .25rem 0 .5rem; font-size: clamp(1.35rem, 2.4vw, 1.75rem); font-weight: 800; line-height: 1.2; }
    .od-imoveis__cab p { color: #4b5563; font-size: 1rem; line-height: 1.6; }
    .od-imoveis__grade { display: grid; gap: 14px; margin-top: 22px; grid-template-columns: repeat(3, minmax(0, 1fr)); }
    .od-imoveis__grade .od-cat-card { padding: 18px; }
    .od-imoveis__grade .od-cat-card h3 { font-size: 1rem; }
    .od-imoveis__preco { margin-top: 28px; padding: 20px 22px; border-radius: 14px; background-color: #f1f6fd; border: 1px solid #d7e4f5; }
    .od-imoveis__preco h2 { font-size: 1.15rem; font-weight: 800; margin-bottom: .4rem; }
    .od-imoveis__preco p { color: #374151; line-height: 1.6; }
    .od-imoveis__acoes { display: flex; flex-wrap: wrap; gap: 12px; margin-top: 16px; align-items: center; }
    @media (max-width: 960px) { .od-imoveis__grade { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
    @media (max-width: 620px) { .od-imoveis__grade { grid-template-columns: minmax(0, 1fr); } .od-imoveis__secao { padding-block: 32px; } }
    [data-theme="dark"] .od-imoveis__secao { border-color: var(--ui-border-soft); }
    [data-theme="dark"] .od-imoveis__cab p,
    [data-theme="dark"] .od-imoveis .od-cat-card p { color: var(--od-muted); }
    [data-theme="dark"] .od-imoveis .od-cat-card { background: var(--od-paper); border-color: var(--ui-border); color: var(--od-ink); }
    [data-theme="dark"] .od-imoveis .od-cat-card__preco { color: #a9cdf7; }
    [data-theme="dark"] .od-imoveis .od-cat-card__tag { background: var(--ui-surface-strong); color: var(--ui-text-soft); }
    [data-theme="dark"] .od-imoveis__preco { background-color: #14243b; border-color: #2a4264; }
    [data-theme="dark"] .od-imoveis__preco p { color: var(--ui-text-soft); }
</style>
<div class="od-home od-product-page od-imoveis">
    <section class="od-product-hero">
        <div class="od-shell od-product-hero__grid">
            <div>
                <a class="od-flow-hero__more" href="{{ url('/inicio') }}">← Página inicial</a>
                <p class="od-flow-hero__eyebrow">{{ $produto['nome'] }}</p>
                <h1>{{ $produto['titulo'] }}</h1>
                <p class="od-product-lead">{{ $produto['resumo'] }}</p>
                <div class="od-hero__actions">
                    <a class="od-button od-button--primary" href="{{ route('signup') }}?origem=imoveis">Criar conta grátis →</a>
                    <a class="od-flow-hero__more" href="#descobrir">Ver o que pedir ao cartório ↓</a>
                </div>
            </div>
            <aside class="od-product-preview" aria-label="Como funciona {{ $produto['nome'] }}">
                <div class="od-product-preview__head"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true">{!! $produto['icone'] !!}</svg><strong>{{ $produto['nome'] }}</strong></div>
                <ol>
                    @foreach($produto['etapas'] as $etapa)
                        <li><span aria-hidden="true">{{ str_pad($loop->iteration, 2, '0', STR_PAD_LEFT) }}</span><strong>{{ $etapa }}</strong></li>
                    @endforeach
                </ol>
                <p>Sem balcão, sem fila e sem cadastro em cada cartório.</p>
            </aside>
        </div>
    </section>
    <nav class="od-product-nav od-shell" aria-label="O que pedir ao cartório">
        @foreach($secoes as $secao)
            <a href="#{{ $secao['ancora'] }}">{{ $secao['rotulo'] }} ↓</a>
        @endforeach
    </nav>
    <div class="od-shell">
        @foreach($secoes as $secao)
            <section id="{{ $secao['ancora'] }}" class="od-imoveis__secao" aria-labelledby="{{ $secao['ancora'] }}-titulo">
                <div class="od-imoveis__cab">
                    <p class="od-flow-hero__eyebrow">{{ $secao['rotulo'] }}</p>
                    <h2 id="{{ $secao['ancora'] }}-titulo">{{ $secao['titulo'] }}</h2>
                    <p>{{ $secao['texto'] }}</p>
                </div>
                <div class="od-imoveis__grade">
                    @foreach($secao['itens'] as $fonte)
                        @include('landing_page.partials.catalogo-card', ['fonte' => $fonte, 'filtravel' => false, 'origem' => 'imoveis'])
                    @endforeach
                </div>
            </section>
        @endforeach

        <section class="od-imoveis__preco" aria-labelledby="imoveis-preco-titulo">
            <h2 id="imoveis-preco-titulo">Como cobramos</h2>
            <p>{{ $produto['nota'] }} Assinantes pagam taxa menor. Os produtos marcados como "Em breve" ainda não podem ser pedidos.</p>
            <div class="od-imoveis__acoes">
                <a class="od-button od-button--primary" href="{{ route('signup') }}?origem=imoveis">Criar conta grátis →</a>
                <a class="od-flow-hero__more" href="{{ route('precos') }}">Planos e preços ↗</a>
                <a class="od-flow-hero__more" href="{{ route('consulta') }}#catalogo" data-abrir="modal-catalogo">Todas as consultas ↗</a>
            </div>
        </section>
    </div>
    <section class="od-section od-section--muted">
        <div class="od-shell">
            <h2 class="od-product-heading">Continue explorando a plataforma</h2>
            @include('landing_page.partials.ferramentas-cards', ['exceto' => $slug])
        </div>
    </section>
</div>

@include('landing_page.partials.modal-catalogo', [
    'id' => 'modal-catalogo',
    'fontes' => $catalogoFontes,
    'totalPj' => $catalogoFontesPj,
    'totalPf' => $catalogoFontesPf,
])
