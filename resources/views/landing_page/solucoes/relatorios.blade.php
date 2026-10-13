@include('landing_page.solucoes._estilos')
@push('structured-data')
@include('landing_page.partials.breadcrumb-schema', ['trail' => [
    ['name' => 'Início', 'url' => url('/')],
    ['name' => $produto['nome'], 'url' => url('/solucoes/'.$slug)],
]])
@endpush
<div class="od-home od-product-page od-relatorios">
    <section class="od-product-hero">
        <div class="od-shell od-product-hero__grid">
            <div>
                <a class="od-flow-hero__more" href="{{ url('/inicio') }}">← Página inicial</a>
                <p class="od-flow-hero__eyebrow">{{ $produto['nome'] }}</p>
                <h1>{{ $produto['titulo'] }}</h1>
                <p class="od-product-lead">{{ $produto['resumo'] }}</p>
                <p class="od-product-note">Essencial, Completo, Busca de Bens e Inquilino: acesso restrito ao administrador. Ainda sem contratação geral.</p>
                @if($slug === 'consultas')
                    <div class="od-product-free-consultation">
                        <p>Experimente agora: consulte um CNPJ grátis, sem criar conta.</p>
                        <form action="{{ route('consulta') }}" method="GET" class="od-cnpj-form">
                            <label for="od-product-cnpj">CNPJ da empresa</label>
                            <div class="od-cnpj-form__fields">
                                <input id="od-product-cnpj" name="cnpj" type="text" inputmode="numeric" autocomplete="off" placeholder="00.000.000/0000-00" required>
                                <button type="submit">Consultar grátis</button>
                            </div>
                        </form>
                        <p class="od-cnpj-form__note">Dados cadastrais da Receita Federal. Resultado e download sem cadastro.</p>
                    </div>
                @endif
                <div class="od-hero__actions">
                    <a class="od-button od-button--primary" href="{{ route('signup') }}">Criar conta grátis →</a>
                    @if($slug === 'calculadoras')
                        <a class="od-button od-button--simulador" href="{{ route('app.calculos.regimes-tributarios') }}">Simular regime tributário →</a>
                    @endif
                    <a class="od-flow-hero__more" href="#recursos">Explorar os recursos ↓</a>
                </div>
            </div>
            <aside class="od-product-preview od-product-preview--report" aria-label="Como funciona {{ $produto['nome'] }}">
                @include('landing_page.partials.previa-relatorios')
            </aside>
        </div>
    </section>
    <nav class="od-product-nav od-shell" aria-label="Recursos de {{ $produto['nome'] }}">
        @foreach($produto['opcoes'] as [$ancora, $rotulo])
            <a href="#{{ $ancora }}">{{ $rotulo }} ↓</a>
        @endforeach
    </nav>
    <section id="recursos" class="od-section">
        <div class="od-shell od-product-resources">
            @foreach($produto['opcoes'] as [$ancora, $rotulo, $titulo, $texto])
                <article id="{{ $ancora }}" class="od-product-resource">
                    <span class="od-product-resource__index" aria-hidden="true">{{ str_pad($loop->iteration, 2, '0', STR_PAD_LEFT) }}</span>
                    <div><p class="od-flow-hero__eyebrow">{{ $rotulo }}</p><h2>{{ $titulo }}</h2><p>{{ $texto }}</p></div>
                    @if(in_array($ancora, ['due-diligence', 'matricula'], true))
                        <a class="od-flow-hero__more" href="{{ route('agendar') }}">Consultar disponibilidade ↗</a>
                    @else
                        <a class="od-flow-hero__more" href="{{ route('signup') }}">Começar na OficialData ↗</a>
                    @endif
                </article>
            @endforeach
            <p class="od-product-note">{{ $produto['nota'] }} <a href="{{ route('precos') }}">Confira planos e preços.</a></p>
        </div>
    </section>
    <section class="od-section od-section--muted">
        <div class="od-shell">
            <h2 class="od-product-heading">Continue explorando a plataforma</h2>
            @include('landing_page.partials.ferramentas-cards', ['exceto' => $slug])
        </div>
    </section>
</div>
