@php
    // Bônus de qualificação (2026-09-30): o cadastro não concede trial; saldo é "até" o teto.
    $trialBalance = \App\Support\TrialOferta::maximo();
    $trialDays = (int) config('trial.validade_dias');

    // O hub não repete os capítulos das verticais: ele responde "o que é isso e por onde eu
    // entro". Cada porta é uma página própria (App\Support\Landing\VerticaisSolucoes), que é o
    // que evita quatro páginas quase idênticas competindo pela mesma busca.
    $solutionCatalog = collect(\App\Support\Landing\FerramentasPublicas::all())->map(fn (array $f, string $slug) => [
        'name' => $f['nome'],
        'description' => $f['resumo'],
        'url' => url('/solucoes/'.$slug),
    ])->values()->merge(collect($verticais)->map(fn (array $v) => [
        'name' => $v['card_titulo'],
        'description' => $v['card_resumo'],
        'url' => url('/solucoes/'.$v['slug']),
    ])->values())->all();
@endphp

@push('structured-data')
@include('landing_page.partials.breadcrumb-schema', [
    'trail' => [
        ['name' => 'Início', 'url' => url('/')],
        ['name' => 'Soluções', 'url' => url('/solucoes')],
    ],
])
<script type="application/ld+json">
{!! json_encode([
    '@@context' => 'https://schema.org',
    '@type' => 'ItemList',
    'name' => 'Soluções '.\App\Support\Marca::nome(),
    'itemListElement' => collect($solutionCatalog)->map(fn ($solution, $index) => [
        '@type' => 'ListItem',
        'position' => $index + 1,
        'name' => $solution['name'],
        'description' => $solution['description'],
        'url' => $solution['url'],
    ])->all(),
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) !!}
</script>
@endpush

@include('landing_page.solucoes._estilos')

<div class="solutions-page">
    <section class="sol-hero" aria-labelledby="solutions-title">
        <div class="sol-shell sol-hero-grid">
            <div>
                <span class="sol-kicker sol-kicker--light">Plataforma de dados fiscais, públicos e processuais</span>
                <h1 id="solutions-title" class="sol-serif">Um documento entra. Uma <em>decisão sai.</em></h1>
                <p class="sol-hero-copy">
                    Consulte fontes oficiais, explore relações na investigação, faça cálculos e
                    acompanhe mudanças. Escolha a ferramenta para o seu próximo passo — os dados,
                    documentos e o histórico permanecem conectados à rotina do escritório.
                </p>
                <div class="sol-hero-actions">
                    <a href="{{ route('signup') }}" class="btn-cta">Criar conta e solicitar trial</a>
                    <a href="#mapa" class="sol-btn-secondary">Ver o mapa da plataforma <svg width="17" height="17" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg></a>
                </div>
                <div class="sol-hero-facts">
                    <span class="sol-hero-fact">{{ $totalFontes }} fontes mapeadas no catálogo</span>
                    <span class="sol-hero-fact">EFD, XML e processo judicial</span>
                    <span class="sol-hero-fact">Saldo em reais, sem mensalidade obrigatória</span>
                </div>
            </div>

            <aside class="sol-radar" aria-label="Radar operacional da plataforma">
                <div class="sol-radar-top">
                    <span class="sol-radar-label">Radar operacional</span>
                    <span class="sol-radar-live">Três operações, uma conta</span>
                </div>

                <div class="sol-radar-stage sol-radar-stage--done">
                    <div class="sol-radar-stage-head"><span>01 · Fiscal</span><strong>SPED + XML</strong></div>
                    <div class="sol-radar-track"><i style="width: 100%; --delay: 0ms"></i></div>
                    <div class="sol-radar-stage-foot"><em>EFD ICMS/IPI · PIS/COFINS · NF-e</em><b>4.918 docs</b></div>
                </div>

                <div class="sol-radar-stage sol-radar-stage--live">
                    <div class="sol-radar-stage-head"><span>02 · Público</span><strong>Consulta por documento</strong></div>
                    <div class="sol-radar-track"><i style="width: 74%; --delay: 260ms"></i></div>
                    <div class="sol-radar-stage-foot"><em>Certidões, dívida ativa, sanções e imóveis</em><b>{{ $totalFontes }} fontes</b></div>
                </div>

                <div class="sol-radar-stage sol-radar-stage--done">
                    <div class="sol-radar-stage-head"><span>03 · Processual</span><strong>Tribunais</strong></div>
                    <div class="sol-radar-track"><i style="width: 100%; --delay: 520ms"></i></div>
                    <div class="sol-radar-stage-foot"><em>Movimentação, prazo e parte vigiada</em><b>varrido</b></div>
                </div>

                <div class="sol-radar-output">
                    <div class="sol-radar-kpi"><small>Alertas</small><strong>12</strong><span>3 altos</span></div>
                    <div class="sol-radar-kpi sol-radar-kpi--risk"><small>Prazo em curso</small><strong>3</strong><span>5 dias</span></div>
                    <div class="sol-radar-kpi"><small>Certidão vencendo</small><strong>2</strong><span>15 dias</span></div>
                </div>

                <p class="sol-radar-foot">Toda linha abre até o documento, a certidão ou o ato que originou o número</p>
            </aside>
        </div>
    </section>

    @include('landing_page.solucoes._nav-ancoras', ['links' => [
        ['ferramentas', 'Ferramentas'],
        ['mapa', 'O mapa'],
        ['verticais', 'Por onde entrar'],
        ['fontes', 'Catálogo de fontes'],
        ['base', 'A base comum'],
    ]])

    <section id="ferramentas" class="od-home od-section">
        <div class="od-shell">
            <p class="od-flow-hero__eyebrow">O que você precisa fazer agora?</p>
            <h2 class="od-product-heading">Escolha a ferramenta. Continue com o contexto.</h2>
            @include('landing_page.partials.ferramentas-cards')
        </div>
    </section>

    <section id="mapa" class="sol-section sol-section--soft">
        <div class="sol-shell">
            <header class="sol-section-head" data-sol-reveal>
                <div><span class="sol-kicker">O mapa da operação</span><h2 class="sol-heading">Uma jornada contínua, sem ilhas de informação.</h2></div>
                <p>Cada etapa aproveita o contexto da anterior. O participante extraído do SPED vira CNPJ monitorado; o CNPJ consultado vira parte de processo vigiada; o resultado vira alerta, prazo e dossiê.</p>
            </header>

            <div class="sol-journey" data-sol-reveal>
                @foreach([
                    ['01 / Identificar', 'Documento ou parte', 'Comece por um arquivo de escrituração, por um CPF/CNPJ ou pelo nome de quem você precisa investigar.', 'M21 21l-4.35-4.35M11 19a8 8 0 100-16 8 8 0 000 16z'],
                    ['02 / Reunir', 'Acervo e certidões', 'Notas, participantes, catálogo, certidões, comprovantes e processos ficam no mesmo lugar, com origem declarada.', 'M4 6h16M4 12h16M4 18h10'],
                    ['03 / Interpretar', 'Apuração e leitura', 'Competência, apuração, cruzamentos, veredito de cada fonte e a linha do tempo de cada processo.', 'M4 19V9m5 10V5m5 14v-7m5 7V3'],
                    ['04 / Vigiar', 'O que muda sozinho', 'Ciclo de monitoramento, varredura de tribunal e validade de certidão trabalham enquanto ninguém olha.', 'M12 5c4.5 0 8.3 2.9 9.5 7-1.2 4.1-5 7-9.5 7s-8.3-2.9-9.5-7C3.7 7.9 7.5 5 12 5zm0 4a3 3 0 100 6 3 3 0 000-6z'],
                    ['05 / Agir', 'Alerta, prazo e dossiê', 'A novidade chega por e-mail, o prazo entra no calendário e a evidência sai em PDF, XLSX ou CSV.', 'M9 12l2 2 4-4m5 2a8 8 0 11-16 0 8 8 0 0116 0z'],
                ] as [$number, $title, $text, $icon])
                    <article class="sol-journey-step"><span class="sol-journey-num">{{ $number }}</span><h3>{{ $title }}</h3><p>{{ $text }}</p><span class="sol-journey-token"><svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="{{ $icon }}"/></svg></span></article>
                @endforeach
            </div>

            <div class="sol-tracks" data-sol-reveal>
                <div class="sol-track">
                    <div class="sol-track-head"><strong>Trilha fiscal</strong><em>escrituração</em></div>
                    <div class="sol-track-steps">
                        <div class="sol-track-step"><i>01</i><span>EFD ICMS/IPI, EFD Contribuições e XML de NF-e importados em massa</span></div>
                        <div class="sol-track-step"><i>02</i><span>Acervo unificado: notas, itens, participantes e catálogo 0200</span></div>
                        <div class="sol-track-step"><i>03</i><span>Resumo Fiscal por competência, BI e cruzamentos</span></div>
                        <div class="sol-track-step"><i>04</i><span>Crédito IBS/CBS estimado por fornecedor e Clearance por chave</span></div>
                    </div>
                    <p class="sol-track-foot">Entrada: o arquivo que o escritório já entrega ao fisco.</p>
                </div>
                <div class="sol-track">
                    <div class="sol-track-head"><strong>Trilha pública</strong><em>consulta</em></div>
                    <div class="sol-track-steps">
                        <div class="sol-track-step"><i>01</i><span>Seleção de fontes por CPF ou CNPJ, com o total antes de executar</span></div>
                        <div class="sol-track-step"><i>02</i><span>Certidões, dívida ativa, protesto, sanções, imóveis e pessoa física</span></div>
                        <div class="sol-track-step"><i>03</i><span>Comprovante em PDF arquivado e certidão com validade acompanhada</span></div>
                        <div class="sol-track-step"><i>04</i><span>Score, monitoramento recorrente e alerta antes do vencimento</span></div>
                    </div>
                    <p class="sol-track-foot">Entrada: o documento de quem você precisa avaliar.</p>
                </div>
                <div class="sol-track">
                    <div class="sol-track-head"><strong>Trilha processual</strong><em>tribunais</em></div>
                    <div class="sol-track-steps">
                        <div class="sol-track-step"><i>01</i><span>Busca processual pelo documento da parte, sem número em mãos</span></div>
                        <div class="sol-track-step"><i>02</i><span>Monitoramento de movimentações com o teor do ato no e-mail</span></div>
                        <div class="sol-track-step"><i>03</i><span>Vigilância da parte: ação nova detectada antes da citação</span></div>
                        <div class="sol-track-step"><i>04</i><span>Agenda de prazos com feed de calendário e cálculos judiciais</span></div>
                    </div>
                    <p class="sol-track-foot">Entrada: a parte que você representa ou enfrenta.</p>
                </div>
            </div>

            <div class="sol-note" data-sol-reveal>As três trilhas dividem carteira de clientes, equipe, saldo em reais, arquivos e central de alertas. Nada precisa ser cadastrado duas vezes, e nenhuma delas é um plano separado.</div>
        </div>
    </section>

    <section id="verticais" class="sol-section">
        <div class="sol-shell">
            <header class="sol-section-head" data-sol-reveal>
                <div><span class="sol-kicker">Por onde entrar</span><h2 class="sol-heading">Escolha pela pergunta que você faz todo dia.</h2></div>
                <p>Cada página mostra a operação inteira daquele papel: o que entra, quanto custa, o que chega sozinho e o que fica fora do escopo. A conta é a mesma — a visão da área logada é trocável a qualquer momento.</p>
            </header>
            <div class="sol-doors" data-sol-reveal>
                @foreach($verticais as $vertical)
                    <a href="{{ route('solucoes.vertical', $vertical['slug']) }}" class="sol-door">
                        <span class="sol-door-tag">{{ $vertical['nav'] }}</span>
                        <h3>{{ $vertical['card_titulo'] }}</h3>
                        <p>{{ $vertical['card_resumo'] }}</p>
                        <div class="sol-door-items">
                            @foreach($vertical['card_itens'] as $item)
                                <span class="sol-door-item">{{ $item }}</span>
                            @endforeach
                        </div>
                        <span class="sol-door-go">Ver a página
                            <svg width="15" height="15" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M9 5l7 7-7 7"/></svg>
                        </span>
                    </a>
                @endforeach
            </div>
        </div>
    </section>

    @include('landing_page.solucoes._fontes', [
        'id' => 'fontes',
        // Sem destaque a ordem vira a do config, que abre em "Pessoa física" — grupo com as
        // fontes sensíveis. Péssima primeira leitura para quem não sabe ainda o que o produto é.
        'destaque' => ['fiscal', 'processual', 'judicial', 'integridade', 'passivo', 'imoveis_registro', 'imoveis_rural'],
        'titulo' => 'Toda origem oficial que a plataforma consulta.',
        'texto' => 'É a mesma lista que a área logada usa para vender — publicada aqui inteira, com o estado real de cada grupo. Nenhuma fonte em manutenção aparece como se fosse contratável.',
    ])

    @include('landing_page.solucoes._atlas', [
        'id' => 'base',
        'kicker' => 'A base comum',
        'titulo' => 'O que existe uma vez só e serve às três operações.',
        'texto' => 'Não são módulos vendidos à parte. É a mesma carteira, o mesmo saldo, a mesma trilha — o que muda entre as verticais é o empacotamento, nunca a permissão.',
        'cards' => [
            ['Carteira', 'Clientes e contrapartes', 'Cada consulta nasce ligada a um cliente dono, e o histórico acompanha a relação em vez do usuário.'],
            ['Equipe', 'Assentos e convites', 'Convide o time e mantenha uma conta só, com a mesma carteira e o mesmo saldo.'],
            ['Saldo', 'Pré-pago em reais', 'Recarrega, consulta e vê o consumo por lote. Falha na origem estorna o que foi cobrado.'],
            ['Alertas', 'Central priorizada', 'Certidão vencendo, fornecedor irregular, movimentação processual e prazo chegam na mesma fila.'],
            ['Arquivos', 'Comprovantes guardados', 'Todo PDF de certidão e todo relatório fica arquivado, ligado ao cliente e à consulta que o gerou.'],
            ['Cobertura', 'Declarada, não presumida', 'O que a plataforma não alcança aparece dito. Lacuna anunciada vale mais que “nada consta” falso.'],
            ['Governança', 'LGPD e rastreabilidade', 'Finalidade nas fontes sensíveis, centro de privacidade, exportação, exclusão e trilha de acesso.'],
            ['Exportação', 'PDF, XLSX e CSV', 'Relatório, dossiê, cálculo e listagem saem no formato que cliente, juízo e auditoria aceitam.'],
        ],
    ])

    @include('landing_page.solucoes._cta-final', [
        'kicker' => 'A plataforma cresce com a sua operação',
        'titulo' => 'Comece pelo documento que já está na sua mesa.',
        'texto' => 'Crie a conta com '.\App\Support\TrialOferta::comCondicao().'. Importe uma escrituração, consulte um CNPJ ou busque os processos de uma parte — e veja o resto da plataforma reagir a isso.',
    ])
</div>
