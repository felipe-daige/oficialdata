@push('structured-data')
@include('landing_page.partials.breadcrumb-schema', ['trail' => [
    ['name' => 'Início', 'url' => url('/')],
    ['name' => 'Consultas', 'url' => url('/solucoes/consultas')],
]])
@endpush
<div class="od-home od-product-page od-consultas">
    <section id="cpf-cnpj" class="od-product-hero">
        <div class="od-shell od-product-hero__grid">
            <div class="od-consultas-intro">
                <p class="od-flow-hero__eyebrow"><span aria-hidden="true"></span> Consultas OficialData</p>
                <h1>Consulte CPF e CNPJ.<br><em>Decida com mais segurança.</em></h1>
                <p class="od-product-lead">Dados cadastrais, certidões, processos e bens em um só lugar. Escolha as fontes, confira o preço e reúna os resultados em um relatório.</p>
                <div class="od-hero__actions">
                    <a class="od-consultas-cta" href="{{ route('signup') }}"><span>Criar minha conta grátis<small>Comece sua próxima análise aqui</small></span><span class="od-consultas-cta__arrow" aria-hidden="true">↗</span></a>
                    <a class="od-flow-hero__more" href="#catalogo">Ver consultas e preços ↓</a>
                </div>
                <p class="od-consultas-note">Sem cartão de crédito <span aria-hidden="true">·</span> Consultas avulsas, sem assinatura</p>

            </div>
            <figure class="od-consultas-video">
                <div class="od-consultas-video__bar"><span><span aria-hidden="true">▶</span> Por dentro da consulta</span><span>48 segundos</span></div>
                <video controls playsinline preload="none" width="1920" height="1080" poster="{{ asset($demo['poster']) }}" aria-label="Exemplo de uma consulta na OficialData" data-consultas-video data-poster-desktop="{{ asset($demo['poster']) }}" data-poster-mobile="{{ asset($demo['poster_mobile']) }}">
                    <source src="{{ asset($demo['video_mobile']) }}" media="(max-width: 640px)" type="video/mp4">
                    <source src="{{ asset($demo['video']) }}" type="video/mp4">
                </video>
                <figcaption>Do CPF ou CNPJ ao relatório. Demonstração com dados fictícios.</figcaption>
            </figure>
        </div>
    </section>
    <div class="od-consultas-proof od-shell" aria-label="Recursos das consultas">
        <div><span aria-hidden="true">01 /</span><strong>Várias fontes. Uma pesquisa.</strong><p>Cadastro, certidões, processos e bens.</p></div>
        <div><span aria-hidden="true">02 /</span><strong>Você vê o preço antes.</strong><p>Escolha as fontes e confirme o total.</p></div>
        <div><span aria-hidden="true">03 /</span><strong>A análise fica com você.</strong><p>Detalhes por origem e relatório em PDF.</p></div>
    </div>
    <nav class="od-product-nav od-shell" aria-label="Nesta página">
        <a href="#catalogo">O que consultar ↓</a><a href="#como-funciona">Como funciona ↓</a><a href="#resultados">Resultados ↓</a><a href="#planos">Planos ↓</a>
    </nav>
    <section id="catalogo" class="od-section od-home-catalog">
        <div class="od-shell">
            <div class="od-simple-head"><p class="od-consultas-kicker">Explore as fontes</p><h2>O que você quer descobrir?</h2><p>Encontre a fonte. Confira a cobertura. Veja o preço.</p></div>
                <div class="od-product-free-consultation">
                    <form action="{{ route('consulta') }}" method="GET" class="od-cnpj-form">
                        <label for="od-product-cnpj">Experimente: consulte um CNPJ grátis</label>
                        <div class="od-cnpj-form__fields">
                            <input id="od-product-cnpj" name="cnpj" type="text" autocomplete="off" placeholder="00.000.000/0000-00" required>
                            <button type="submit">Consultar grátis</button>
                        </div>
                    </form>
                    <p class="od-cnpj-form__note">Dados cadastrais da Receita Federal. Resultado e download sem cadastro.</p>
                </div>
            <p id="processos" class="od-consultas-note"><strong>Busca processual:</strong> encontre os tribunais disponíveis no catálogo.</p>
            @include('landing_page.partials.catalogo-vitrine', ['id' => 'catalogo-consultas', 'fontes' => $catalogoFontes, 'totalPj' => $catalogoFontesPj, 'totalPf' => $catalogoFontesPf, 'limite' => 9, 'limiteEstreito' => 6, 'compacto' => true])
            <div id="cobranca" class="od-query-catalog-billing">
                <span class="od-query-catalog-billing__icon" aria-hidden="true">R$</span>
                <div><strong>Você confere o total antes de consultar.</strong><p>Use saldo avulso ou as cotas elegíveis do seu plano.</p></div>
                <a href="{{ route('precos') }}">Planos e condições ↗</a>
            </div>
            <details class="od-query-details"><summary>O que preciso saber sobre cobrança e resultados?</summary><div>
                <p><strong>Saldo e cotas:</strong> consultas avulsas não exigem assinatura. Cotas cobrem fontes elegíveis; cartórios e fontes fora da cobertura usam saldo à parte.</p>
                <p><strong>Retornos:</strong> uma consulta concluída sem ocorrência pode ser cobrada. Falhas fatais recebem estorno do valor correspondente. Novas páginas e documentos têm confirmação própria de custo.</p>
                <p><strong>Análise:</strong> coincidências de nomes exigem conferência. Pesquisa prévia de imóvel e certidão registral são consultas distintas. A cobertura depende da fonte e da localização.</p>
            </div></details>
            <p class="od-consultas-note">A cobertura depende da fonte, do tribunal e da localização. Fontes sensíveis exigem finalidade de uso compatível com a LGPD.</p>
            @if(\App\Support\CatalogoComercialArquivo::existe())
                <p class="od-consultas-note"><a href="{{ route('app.consulta.catalogo-pdf') }}">Baixar catálogo comercial em PDF (requer entrar na conta) →</a> Para preços e disponibilidade atuais, confira o catálogo acima.</p>
            @endif
        </div>
    </section>
    <section id="como-funciona" class="od-section od-section--muted">
        <div class="od-shell">
            <div class="od-simple-head"><p class="od-consultas-kicker">Do alvo à resposta</p><h2>Três passos. Tudo no mesmo lugar.</h2></div>
            <ol class="od-query-steps">
                <li>
                    <div class="od-query-art" aria-hidden="true">
                        <div class="od-query-person"><svg viewBox="0 0 48 48" fill="none" stroke="currentColor" stroke-width="2"><circle cx="24" cy="17" r="7"/><path d="M10 39v-3a14 14 0 0 1 28 0v3"/></svg></div>
                        <div class="od-query-input"><span>CPF ou CNPJ</span><strong>•••.•••.•••-••</strong><span class="od-query-search">⌕</span></div>
                        <span class="od-query-float">Pessoa física ou empresa</span>
                    </div>
                    <h3><span>01</span> Informe o alvo</h3><p>Comece com um CPF ou CNPJ.</p>
                </li>
                <li>
                    <div class="od-query-art" aria-hidden="true">
                        <div class="od-query-options"><div><i>✓</i> Dados cadastrais</div><div><i>✓</i> Certidões</div><div><i>✓</i> Processos</div></div>
                        <span class="od-query-float">Você escolhe as fontes</span>
                    </div>
                    <h3><span>02</span> Monte sua consulta</h3><p>Selecione as fontes e confira o valor.</p>
                </li>
                <li>
                    <div class="od-query-art" aria-hidden="true">
                        <div class="od-query-mini-report"><span class="od-query-report-mark">≡</span><strong>Resultado da consulta</strong><div class="od-query-lines"><i></i><i></i><i></i></div><span class="od-query-report-ready">✓ Organizado por fonte</span></div>
                        <span class="od-query-float">Do resultado ao PDF ↗</span>
                    </div>
                    <h3><span>03</span> Abra os resultados</h3><p>Analise os detalhes e gere o relatório.</p>
                </li>
            </ol>
            <p class="od-consultas-note">Ilustração do fluxo. Algumas fontes pedem dados adicionais.</p>
        </div>
    </section>
    <section id="resultados" class="od-section od-query-results">
        <div class="od-shell od-query-delivery">
            <figure class="od-query-report-scene">
                <div class="od-query-report">
                    <div class="od-query-report-top"><strong>OficialData</strong><span class="od-query-report-format">Relatório de consulta · PDF</span></div>
                    <div class="od-query-report-heading"><div><p class="od-query-report-caption">Pessoa jurídica</p><h3>Empresa Exemplo Ltda.</h3></div><span class="od-query-report-seal">Prévia ilustrativa</span></div>
                    <p class="od-query-report-demo">Dados fictícios · Consulta em 05/10/2026</p>
                    <div class="od-query-report-summary"><span><strong>3 fontes</strong> consultadas</span><span><strong>1 ponto</strong> para revisão</span></div>
                    <div class="od-query-report-row"><div><strong>Dados cadastrais</strong><span>Receita Federal · CNPJ</span></div><b class="od-query-status">✓ Ativa</b></div>
                    <div class="od-query-report-row"><div><strong>Regularidade fiscal</strong><span>Certidão federal · RFB / PGFN</span></div><b class="od-query-status">✓ Negativa</b></div>
                    <div class="od-query-report-row"><div><strong>Busca processual</strong><span>TJSP · 1º grau</span></div><b class="od-query-status od-query-status--review">2 processos</b></div>
                    <div class="od-query-report-insight"><strong>Atenção à análise</strong><p>Processos encontrados exigem revisão do conteúdo e do vínculo com a empresa.</p></div>
                    <div class="od-query-report-bottom"><span>Resumo dos resultados</span><span>01 / 03</span></div>
                </div>
                <figcaption>Exemplo de apresentação · Dados fictícios</figcaption>
            </figure>
            <div>
                <p class="od-consultas-kicker">Sua entrega, organizada</p>
                <h2>Da consulta a um<br>relatório para compartilhar.</h2>
                <ul class="od-query-benefits">
                    <li><span aria-hidden="true">⌕</span><div><h3>Resultado por fonte</h3><p>Veja o que cada pesquisa encontrou.</p></div></li>
                    <li id="certidoes"><span aria-hidden="true">✓</span><div><h3>Certidões e comprovantes</h3><p>Acesse os documentos fornecidos pela origem.</p></div></li>
                    <li><span aria-hidden="true">↗</span><div><h3>Relatório em PDF</h3><p>Reúna, revise e compartilhe com seu cliente.</p></div></li>
                </ul>
                <a class="od-flow-hero__more" href="{{ route('signup') }}">Criar minha conta grátis ↗</a>
            </div>
        </div>
    </section>
    @include('landing_page.partials.planos-home')
</div>
<script>
(function () {
    const video = document.querySelector('[data-consultas-video]');
    const mobile = window.matchMedia('(max-width: 640px)');
    function update(reload) {
        video.poster = mobile.matches ? video.dataset.posterMobile : video.dataset.posterDesktop;
        video.width = mobile.matches ? 1080 : 1920;
        video.height = mobile.matches ? 1920 : 1080;
        if (reload) { video.pause(); video.load(); }
    }
    update(false);
    mobile.addEventListener('change', () => update(true));
})();
</script>
