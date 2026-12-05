<section class="sec od-demo" id="consultar" aria-labelledby="demo-titulo">
    <div class="wrap">
        <div class="od-demo__colunas">
            <div id="demo-consultar">
                <div class="sec__head"><h2 id="demo-titulo">Faça sua consulta</h2></div>
                @include('landing_page.partials.home.busca')
            </div>
            <article class="od-demo__exemplo" id="demo-comprovante">
                <img src="{{ asset('images/landing/home/certidao-tjsp-civel-anonimizada.png') }}" alt="Prévia da certidão cível do TJSP com dados pessoais protegidos" width="1429" height="2021" loading="lazy">
                <div id="demo-resultado">
                    <h3>Certidão cível do TJSP</h3>
                    <p>Neste exemplo, o tribunal emitiu uma certidão de nada consta.</p>
                    <a class="link" href="{{ asset('images/landing/home/certidao-tjsp-civel-anonimizada.png') }}" target="_blank" rel="noopener">Abrir comprovante <span aria-hidden="true">↗</span><span class="sr-only"> em nova aba</span></a>
                </div>
            </article>
        </div>

        <section class="od-demo__catalogo" id="fontes-home" aria-labelledby="fontes-home-titulo" data-cat2>
            <div class="od-demo__catalogo-cab">
                <div>
                    <h2 id="fontes-home-titulo">Catálogo de consultas</h2>
                    <p>Confira as fontes e os preços antes de consultar.</p>
                </div>
                <a class="btn btn--primary" href="{{ route('solucoes.ferramenta', ['ferramenta' => 'consultas']) }}#catalogo"
                   data-abrir="modal-catalogo" aria-haspopup="dialog">
                    Ver fontes e preços <span aria-hidden="true">→</span>
                </a>
            </div>

            <label class="cat2__campo" for="cat2-busca">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" aria-hidden="true"><circle cx="10.5" cy="10.5" r="6.5"/><path d="m16 16 5 5"/></svg>
                <span class="sr-only">Buscar no catálogo</span>
                <input id="cat2-busca" type="search" autocomplete="off" placeholder="Buscar fonte, órgão ou assunto">
            </label>
            <div class="cat2__res" data-cat2-res hidden aria-live="polite"></div>

            @php($fontesPorChave = array_column($catalogoFontes, null, 'chave'))
            <div class="od-cat-grid od-demo__fontes" data-cat2-destaques>
                @foreach (['cadastro', 'certidao_tjsp', 'registradores_certidao'] as $chave)
                    @if (isset($fontesPorChave[$chave]))
                        @include('landing_page.partials.catalogo-card', ['fonte' => $fontesPorChave[$chave], 'filtravel' => false])
                    @endif
                @endforeach
            </div>
        </section>

        <script id="catalogo-dados" type="application/json">{!! json_encode($homeAoVivo['catalogo'], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) !!}</script>

        @include('landing_page.partials.home.consultas')
    </div>
</section>
