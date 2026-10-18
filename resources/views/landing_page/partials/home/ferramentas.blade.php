<section class="sec od-tarefas" id="ferramentas" aria-labelledby="tarefas-titulo"><div class="wrap">
    <div class="sec__head"><h2 id="tarefas-titulo">O que você precisa fazer?</h2></div>
    <div class="od-tools" data-home-tools>
        <div class="section-preview" data-layout="side">
            <div class="showcase">
                <nav class="tools" aria-label="Escolher ferramenta">
                    @foreach([
                        ['Consultar', 'consultas'],
                        ['Investigar', 'investigacao'],
                        ['Acompanhar processos', 'monitoramento'],
                        ['Calculadoras', 'calculadoras'],
                        ['Organizar o escritório', 'escritorio'],
                        ['Gerar relatórios', 'relatorios'],
                        ['Integrar via API', null],
                    ] as [$nomeFerramenta, $slugFerramenta])
                        <a class="tool-button" href="{{ $slugFerramenta ? route('solucoes.ferramenta', ['ferramenta' => $slugFerramenta]) : route('apis') }}">{{ $nomeFerramenta }}</a>
                    @endforeach
                </nav>
                <section class="detail" aria-labelledby="ferramentas-detalhe-titulo">
                    <div class="detail-head">
                        <h2 id="ferramentas-detalhe-titulo" data-tool-title>Resultado e certidão da fonte</h2>
                        <div class="detail-actions">
                            <span class="demo-label"><i></i>Demonstração</span>
                            <button class="expand" type="button" aria-label="Ampliar demonstração" title="Ampliar demonstração"></button>
                        </div>
                    </div>
                    <div class="visual" aria-label="Prévia ilustrativa da ferramenta">
                        <div class="home-tools-fallback">
                            <img src="{{ asset('images/landing/tarefas/cnd-federal-anonimizada.png') }}" width="1428" height="2021" alt="Certidão federal com dados pessoais protegidos" loading="lazy">
                            <p>Consultas, investigação, processos e ferramentas para o seu escritório. Explore as opções ao lado.</p>
                        </div>
                    </div>
                    <div class="detail-foot">
                        <div class="stepper">
                            <button class="previous" type="button" aria-label="Ferramenta anterior">←</button>
                            <span class="counter"><strong>01</strong><span>/ 07</span></span>
                            <button class="next" type="button" aria-label="Próxima ferramenta">→</button>
                        </div>
                        <a class="explore" href="{{ route('solucoes.ferramenta', ['ferramenta' => 'consultas']) }}">Explorar <span class="explore-label">consultas</span><span aria-hidden="true">↗</span></a>
                    </div>
                </section>
            </div>
            <nav class="more-tools" aria-label="Outras ferramentas"><span>Também na plataforma</span><a href="{{ route('solucoes.ferramenta', ['ferramenta' => 'fiscal']) }}">Inteligência fiscal <span aria-hidden="true">↗</span></a></nav>
        </div>
        <dialog class="zoom" data-layout="side" aria-labelledby="ferramentas-ampliacao-titulo">
            <div class="zoom-top"><strong id="ferramentas-ampliacao-titulo" data-zoom-title>Demonstração</strong><button type="button" data-close-zoom aria-label="Fechar demonstração ampliada">Fechar <span aria-hidden="true">×</span></button></div>
            <div class="zoom-content"></div>
        </dialog>
        <div class="sr-only" role="status" aria-live="polite" data-tool-announcement></div>
    </div>
</div></section>
