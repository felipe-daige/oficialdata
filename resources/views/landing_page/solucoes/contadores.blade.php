@php
    // Bônus de qualificação (2026-09-30): o cadastro não concede trial; saldo é "até" o teto.
    $trialBalance = \App\Support\TrialOferta::maximo();
    $trialDays = (int) config('bonus_qualificacao.validade_dias');
    $reformRates = (array) config('reforma.aliquotas_por_fase', []);
    $fullReformRate = (float) config('reforma.aliquota_referencia', 0.285);

    // Fontes vendáveis AGORA nos grupos que interessam ao contador. Vem do mesmo catálogo da
    // vitrine autenticada (ver App\Support\Landing\ResumoFontesPublicas) — fonte que cai some
    // daqui sozinha, em vez de ficar prometida numa constante de blade.
    $fontesFiscais = $fontesPorGrupo['fiscal']['disponiveis'] ?? 0;
    $fontesIntegridade = $fontesPorGrupo['integridade']['disponiveis'] ?? 0;

    // Dossiê de crédito IBS/CBS — carteira de exemplo. Derivado da alíquota de referência
    // para que a conta exibida sempre feche (potencial = aproveitável + em risco).
    $dossieFornecedores = 84;
    $dossieEntradas = 12_400_000.0;
    $dossiePotencial = $dossieEntradas * $fullReformRate;
    $dossieShareAproveitavel = .858; // fornecedores em regime regular
    $dossieAproveitavel = $dossiePotencial * $dossieShareAproveitavel;
    $dossieRisco = $dossiePotencial - $dossieAproveitavel;
    $dossiePctAproveitavel = round($dossieShareAproveitavel * 100);
    $dossiePctRisco = 100 - $dossiePctAproveitavel;
    $milhoes = fn (float $v) => 'R$ '.number_format($v / 1_000_000, 2, ',', '.').' mi';
    $milhares = fn (float $v) => 'R$ '.number_format($v / 1_000, 0, ',', '.').' mil';

    $solutionCatalog = [
        ['name' => 'Importação EFD e XML', 'description' => 'EFD ICMS/IPI, EFD PIS/COFINS e XML de NF-e com extração e histórico.', 'anchor' => 'documentos'],
        ['name' => 'Acervo e catálogo fiscal', 'description' => 'Notas unificadas, itens, NCM, CFOP, CST e histórico do cadastro 0200.', 'anchor' => 'documentos'],
        ['name' => 'Resumo e BI Fiscal', 'description' => 'Competências, apurações, faturamento, compras, tributos e cruzamentos.', 'anchor' => 'inteligencia'],
        ['name' => 'Consultas e monitoramento CNPJ', 'description' => 'Regularidade cadastral, fiscal e trabalhista em consultas avulsas ou recorrentes.', 'anchor' => 'risco'],
        ['name' => 'Score Fiscal', 'description' => 'Leitura consolidada da regularidade e dos sinais de risco de cada contraparte.', 'anchor' => 'risco'],
        ['name' => 'Reforma Tributária e crédito IBS/CBS', 'description' => 'Estimativa de crédito potencial, aproveitável e em risco por fornecedor.', 'anchor' => 'reforma'],
        ['name' => 'Clearance de NF-e e CT-e', 'description' => 'Confronto entre documento declarado e snapshot oficial por chave.', 'anchor' => 'clearance'],
        ['name' => 'Alertas, dossiês e exportações', 'description' => 'Fila de trabalho, histórico, relatórios PDF, XLSX e CSV.', 'anchor' => 'acao'],
    ];
@endphp

@push('structured-data')
@include('landing_page.partials.breadcrumb-schema', [
    'trail' => [
        ['name' => 'Início', 'url' => url('/')],
        ['name' => 'Soluções', 'url' => url('/solucoes')],
        ['name' => 'Para contadores', 'url' => url('/solucoes/contadores')],
    ],
])
<script type="application/ld+json">
{!! json_encode([
    '@@context' => 'https://schema.org',
    '@type' => 'ItemList',
    'name' => 'OficialData para contadores',
    'itemListElement' => collect($solutionCatalog)->map(fn ($solution, $index) => [
        '@type' => 'ListItem',
        'position' => $index + 1,
        'name' => $solution['name'],
        'description' => $solution['description'],
        'url' => url('/solucoes/contadores#'.$solution['anchor']),
    ])->all(),
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) !!}
</script>
@endpush

@include('landing_page.solucoes._estilos')
<div class="solutions-page">
    <section class="sol-hero" aria-labelledby="solutions-title">
        <div class="sol-shell sol-hero-grid">
            <div>
                <span class="sol-kicker sol-kicker--light">OficialData para escritórios contábeis</span>
                <h1 id="solutions-title" class="sol-serif">Do arquivo bruto à <em>decisão fiscal.</em></h1>
                <p class="sol-hero-copy">
                    A escrituração que você já entrega vira base navegável: apuração conferida por
                    competência, carteira de CNPJs vigiada sem abrir site de órgão e o crédito
                    IBS/CBS estimado fornecedor por fornecedor.
                </p>
                <div class="sol-hero-actions">
                    <a href="{{ route('signup', ['persona' => 'contador']) }}" class="btn-cta">Começar com até @brl($trialBalance) grátis</a>
                    <a href="#mapa" class="sol-btn-secondary">Explorar a plataforma <svg width="17" height="17" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg></a>
                </div>
                <div class="sol-hero-facts">
                    <span class="sol-hero-fact">EFD Fiscal + Contribuições</span>
                    <span class="sol-hero-fact">{{ $fontesFiscais }} fontes cadastrais e fiscais</span>
                    <span class="sol-hero-fact">PDF, XLSX e CSV auditáveis</span>
                </div>
            </div>

            <aside class="sol-radar" aria-label="Radar operacional da plataforma">
                <div class="sol-radar-top">
                    <span class="sol-radar-label">Radar operacional</span>
                    <span class="sol-radar-live">Competência jun/2026</span>
                </div>

                <div class="sol-radar-stage sol-radar-stage--done">
                    <div class="sol-radar-stage-head"><span>01 · Entrada</span><strong>SPED + XML</strong></div>
                    <div class="sol-radar-track"><i style="width: 100%; --delay: 0ms"></i></div>
                    <div class="sol-radar-stage-foot"><em>EFD ICMS/IPI · PIS/COFINS · NF-e</em><b>4.918 docs</b></div>
                </div>

                <div class="sol-radar-stage sol-radar-stage--live">
                    <div class="sol-radar-stage-head"><span>02 · Contexto</span><strong>CNPJs · Catálogo 0200</strong></div>
                    <div class="sol-radar-track"><i style="width: 74%; --delay: 260ms"></i></div>
                    <div class="sol-radar-stage-foot"><em>Certidões, regime e movimentação</em><b>62 / 84 CNPJs</b></div>
                </div>

                <div class="sol-radar-stage sol-radar-stage--done">
                    <div class="sol-radar-stage-head"><span>03 · Inteligência</span><strong>BI · Score · Clearance</strong></div>
                    <div class="sol-radar-track"><i style="width: 100%; --delay: 520ms"></i></div>
                    <div class="sol-radar-stage-foot"><em>Apuração, cruzamentos e crédito IBS/CBS</em><b>pronto</b></div>
                </div>

                <div class="sol-radar-output">
                    <div class="sol-radar-kpi"><small>A recolher</small><strong>R$ 326,3 mil</strong><span>jun/2026</span></div>
                    <div class="sol-radar-kpi sol-radar-kpi--risk"><small>Crédito em risco</small><strong>{{ $milhares($dossieRisco) }}</strong><span>IBS/CBS</span></div>
                    <div class="sol-radar-kpi"><small>Alertas</small><strong>12</strong><span>3 altos</span></div>
                </div>

                <p class="sol-radar-foot">Última sincronização há 4 min · toda linha abre até o documento de origem</p>
            </aside>
        </div>
    </section>

    @include('landing_page.solucoes._nav-ancoras', ['links' => [
        ['mapa', 'Visão geral'],
        ['documentos', 'Documentos'],
        ['inteligencia', 'BI Fiscal'],
        ['risco', 'CNPJ e risco'],
        ['reforma', 'Reforma Tributária'],
        ['clearance', 'Clearance'],
        ['fontes', 'Catálogo de fontes'],
        ['acao', 'Alertas e gestão'],
    ]])

    <section id="mapa" class="sol-section sol-section--soft">
        <div class="sol-shell">
            <header class="sol-section-head" data-sol-reveal>
                <div><span class="sol-kicker">O mapa da operação</span><h2 class="sol-heading">Uma jornada contínua, sem ilhas de informação.</h2></div>
                <p>Cada etapa aproveita o contexto da anterior. O participante extraído do SPED vira CNPJ monitorado; a nota alimenta o BI; o resultado vira alerta e dossiê.</p>
            </header>
            <div class="sol-journey" data-sol-reveal>
                @foreach([
                    ['01 / Ingerir', 'SPED e XML', 'Receba documentos em massa, acompanhe o progresso e preserve o histórico da importação.', 'M4 4v16h16V8l-4-4H4zm8 4v8m-4-4h8'],
                    ['02 / Organizar', 'Acervo fiscal', 'Unifique notas, participantes, clientes, itens e catálogo com rastreabilidade de origem.', 'M4 6h16M4 12h16M4 18h10'],
                    ['03 / Interpretar', 'Resumo e BI', 'Leia competência, apuração, faturamento, compras, CFOP, CST, NCM e cruzamentos.', 'M4 19V9m5 10V5m5 14v-7m5 7V3'],
                    ['04 / Vigiar', 'Risco contínuo', 'Consulte, monitore, pontue e priorize contrapartes e documentos que pedem ação.', 'M12 5c4.5 0 8.3 2.9 9.5 7-1.2 4.1-5 7-9.5 7s-8.3-2.9-9.5-7C3.7 7.9 7.5 5 12 5zm0 4a3 3 0 100 6 3 3 0 000-6z'],
                    ['05 / Agir', 'Alerta e dossiê', 'Leve evidência para o cliente, trate pendências e exporte relatórios auditáveis.', 'M9 12l2 2 4-4m5 2a8 8 0 11-16 0 8 8 0 0116 0z'],
                ] as [$number, $title, $text, $icon])
                    <article class="sol-journey-step"><span class="sol-journey-num">{{ $number }}</span><h3>{{ $title }}</h3><p>{{ $text }}</p><span class="sol-journey-token"><svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="{{ $icon }}"/></svg></span></article>
                @endforeach
            </div>
        </div>
    </section>

    <section id="documentos" class="sol-section">
        <div class="sol-shell sol-chapter">
            <div class="sol-chapter-intro" data-sol-reveal>
                <span class="sol-chapter-index">01</span>
                <h2>Comece pela escrituração que você já tem.</h2>
                <p>O arquivo deixa de ser uma obrigação arquivada e vira uma base navegável: notas, itens, participantes, apurações, retenções e histórico de cadastro.</p>
                <a href="{{ route('agendar') }}" class="sol-text-link">Ver uma importação real →</a>
            </div>
            <div class="sol-feature-grid" data-sol-reveal>
                <article class="sol-feature-card">
                    <div class="sol-feature-top"><span class="sol-feature-icon"><svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M12 3v12m0 0l-4-4m4 4l4-4M4 19h16"/></svg></span><span class="sol-feature-state">Operacional</span></div>
                    <h3>EFD ICMS/IPI e PIS/COFINS</h3>
                    <p>Extração de participantes, catálogo, notas de serviços e mercadorias, transportes, apuração de ICMS/IPI e PIS/COFINS e retenções na fonte.</p>
                    <span class="sol-feature-meta">Blocos A · C · D · E · F · M · progresso SSE</span>
                </article>
                <article class="sol-feature-card">
                    <div class="sol-feature-top"><span class="sol-feature-icon"><svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M8 4h8l4 4v12H4V4h4zm0 0v5h8V4"/></svg></span><span class="sol-feature-state">Operacional</span></div>
                    <h3>XML de NF-e em massa</h3>
                    <p>Envio avulso ou ZIP, detecção de duplicidade, itens tipados, lotes multiempresa e vínculo assistido entre cliente e contraparte.</p>
                    <span class="sol-feature-meta">Laravel · NF-e modelo 55 · histórico unificado</span>
                </article>
                <article class="sol-feature-card">
                    <div class="sol-feature-top"><span class="sol-feature-icon"><svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M4 7h16v12H4zM8 3h8v4H8zM7 11h4m-4 4h8"/></svg></span><span class="sol-feature-state">Operacional</span></div>
                    <h3>Notas unificadas e detalhadas</h3>
                    <p>Uma listagem para documentos EFD e XML, com origem explícita, filtros, partes, itens, tributos e navegação até o detalhe.</p>
                    <span class="sol-feature-meta">Acervo · EFD vence no dedup analítico</span>
                </article>
                <article class="sol-feature-card">
                    <div class="sol-feature-top"><span class="sol-feature-icon"><svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M5 4h14v16H5zM8 8h8m-8 4h8m-8 4h5"/></svg></span><span class="sol-feature-state">Operacional</span></div>
                    <h3>Catálogo × movimentação</h3>
                    <p>Cruze registro 0200, NCM, CFOP, CST, alíquotas e itens reais; acompanhe divergência, movimentação e drift do cadastro ao longo do tempo.</p>
                    <span class="sol-feature-meta">Histórico período-fiel · alertas de NCM</span>
                </article>
            </div>
        </div>
    </section>

    <section id="inteligencia" class="sol-section sol-section--soft">
        <div class="sol-shell">
            <header class="sol-section-head" data-sol-reveal>
                <div><span class="sol-kicker">02 — Inteligência fiscal</span><h2 class="sol-heading">Veja a operação por competência, documento e causa.</h2></div>
                <p>Dashboards servem para investigar. O Resumo Fiscal serve para fechar. Os cruzamentos servem para encontrar aquilo que uma visão isolada não revela.</p>
            </header>
            <div class="sol-console" data-sol-reveal>
                <div class="sol-console-bar">
                    <div class="sol-console-dots"><i></i><i></i><i></i></div>
                    <span>cockpit / inteligência fiscal</span>
                    <div class="sol-console-filters">
                        <span>Últimos 12 meses</span><span>Carteira · 84 fornecedores</span><span>EFD + XML</span>
                    </div>
                </div>
                <div class="sol-console-body">
                    <div class="sol-console-kpis">
                        <div class="sol-console-kpi"><small>Faturamento</small><strong>R$ 48,2 mi</strong><span class="sol-kpi-delta sol-kpi-delta--up">▲ 6,4% vs. 12 m anteriores</span></div>
                        <div class="sol-console-kpi"><small>Compras</small><strong>R$ 12,4 mi</strong><span class="sol-kpi-delta">4.918 documentos de entrada</span></div>
                        <div class="sol-console-kpi"><small>Tributos apurados</small><strong>R$ 3,91 mi</strong><span class="sol-kpi-delta">ICMS, IPI, PIS e COFINS</span></div>
                        <div class="sol-console-kpi sol-console-kpi--alert"><small>Alertas abertos</small><strong>12</strong><span class="sol-kpi-delta sol-kpi-delta--warn">3 de severidade alta</span></div>
                    </div>
                    <div class="sol-console-chart">
                        <div class="sol-chart-box">
                            <div class="sol-chart-head">
                                <span class="sol-feature-meta">Faturamento por competência</span>
                                <em>R$ milhões</em>
                            </div>
                            <div class="sol-chart-bars">
                                @foreach([
                                    ['jul', '3,2', 62], ['ago', '3,6', 69], ['set', '3,4', 65], ['out', '4,1', 79],
                                    ['nov', '4,4', 85], ['dez', '4,9', 94], ['jan', '3,1', 60], ['fev', '3,5', 67],
                                    ['mar', '3,8', 73], ['abr', '4,2', 81], ['mai', '4,8', 92], ['jun', '5,2', 100],
                                ] as $i => [$mes, $valor, $altura])
                                    <div class="sol-chart-col {{ $loop->last ? 'sol-chart-col--last' : '' }}" data-valor="R$ {{ $valor }} mi">
                                        <i style="height: {{ $altura }}%"></i>
                                        <u>{{ $mes }}</u>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                        <div class="sol-list-box">
                            <div class="sol-chart-head">
                                <span class="sol-feature-meta">Leituras disponíveis</span>
                                <em>7 cruzamentos</em>
                            </div>
                            @foreach([
                                ['CFOP e operação', 'drill-down'],
                                ['Apuração × notas', 'confronto'],
                                ['Participantes', 'concentração'],
                                ['Catálogo', 'NCM/CST'],
                                ['ICMS-ST × regime', 'divergência'],
                                ['Estoque H010', 'inventário'],
                                ['Canceladas × escrituradas', 'exposição'],
                            ] as [$leitura, $tipo])
                                <div class="sol-list-row"><span>{{ $leitura }}</span><strong>{{ $tipo }}</strong></div>
                            @endforeach
                        </div>
                    </div>
                </div>
            </div>
            <div class="sol-feature-grid" style="margin-top:.85rem" data-sol-reveal>
                <article class="sol-feature-card">
                    <div class="sol-feature-top"><span class="sol-feature-icon"><svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M5 4h14v16H5zM8 8h8m-8 4h5m-5 4h8"/></svg></span><span class="sol-feature-state">Executivo</span></div>
                    <h3>Resumo Fiscal por competência</h3>
                    <p>Consolide a recolher, apuração de ICMS e PIS/COFINS, retenções, cruzamentos e alertas com trilha até a origem.</p>
                    <div class="sol-sheet">
                        <div class="sol-sheet-head"><span>Competência</span><em>jun/2026 · fechada</em></div>
                        <div class="sol-sheet-row"><span>ICMS a recolher</span><strong>R$ 228,7 mil</strong></div>
                        <div class="sol-sheet-row"><span>PIS/COFINS a recolher</span><strong>R$ 97,6 mil</strong></div>
                        <div class="sol-sheet-row"><span>Retenções na fonte</span><strong>R$ 12,4 mil</strong></div>
                        <div class="sol-sheet-row sol-sheet-row--total"><span>Total apurado</span><strong>R$ 326,3 mil</strong></div>
                    </div>
                    <span class="sol-feature-meta">PDF · XLSX · CSV · trilha até a nota</span>
                </article>
                <article class="sol-feature-card">
                    <div class="sol-feature-top"><span class="sol-feature-icon"><svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M4 19V9m5 10V5m5 14v-7m5 7V3"/></svg></span><span class="sol-feature-state">Analítico</span></div>
                    <h3>BI e cruzamentos fiscais</h3>
                    <p>Cada cruzamento responde uma pergunta que a visão isolada não responde — e abre até o documento que originou o número.</p>
                    <div class="sol-bi-list">
                        <div class="sol-bi-row"><span>ICMS-ST × regime</span><em>ST recolhida por quem não devia</em></div>
                        <div class="sol-bi-row"><span>Canceladas × escrituradas</span><em>crédito tomado sobre nota morta</em></div>
                        <div class="sol-bi-row"><span>Estoque H010 × movimento</span><em>saldo que não bate com as notas</em></div>
                        <div class="sol-bi-row"><span>Compras × regularidade</span><em>volume concentrado em irregular</em></div>
                    </div>
                    <span class="sol-feature-meta">Filtros · drill-down · exportação</span>
                </article>
            </div>
        </div>
    </section>

    <section id="risco" class="sol-section">
        <div class="sol-shell">
            <header class="sol-section-head" data-sol-reveal>
                <div>
                    <span class="sol-kicker">03 — Consulta e monitoramento CNPJ</span>
                    <h2 class="sol-heading">Um CNPJ deixa de ser cadastro. Vira uma decisão acompanhável.</h2>
                </div>
                <p>A consulta é a fotografia; o monitoramento é o filme. Identidade, certidões, regime, Score e movimentação mostram o que mudou, quanto isso importa e qual ação vem depois.</p>
            </header>

            <div class="sol-cnpj-workspace" data-sol-reveal>
                <article class="sol-cnpj-file">
                    <div class="sol-cnpj-file-head">
                        <div><span class="sol-cnpj-file-label">Ficha da contraparte</span><h3>Distribuidora Horizonte Ltda.</h3><span class="sol-cnpj-doc">12.345.678/0001-90 · Matriz</span></div>
                        <div class="sol-cnpj-badges">
                            <span class="sol-cnpj-badge">Ativa</span>
                            <span class="sol-cnpj-badge sol-cnpj-badge--watch">Monitorada</span>
                        </div>
                    </div>

                    <div class="sol-cnpj-tags">
                        <span>CNAE 46.35-4-02 · Bebidas</span>
                        <span>EPP</span>
                        <span>Contagem · MG</span>
                        <span>3 sócios</span>
                    </div>
                    <div class="sol-cnpj-regime">
                        <div><small>Regime tributário</small><strong>Lucro Presumido</strong></div>
                        <span class="sol-cnpj-origin">origem: estimado</span>
                    </div>

                    <div class="sol-cnpj-score">
                        <div class="sol-score-dial"><strong>18</strong></div>
                        <div class="sol-score-copy"><small>Score Fiscal · 0 a 100</small><strong>Baixo risco</strong><span>Um vencimento próximo pede acompanhamento. ▼ 4 pts vs. ciclo anterior.</span></div>
                    </div>

                    <div class="sol-cnpj-block">
                        <div class="sol-cnpj-block-head"><span>Regularidade</span><em>6 de 6 fontes</em></div>
                        <div class="sol-cnpj-signals">
                            <div class="sol-cnpj-signal"><span>CND Federal · PGFN</span><strong>Negativa</strong><i>val. 14/09</i></div>
                            <div class="sol-cnpj-signal"><span>CND Estadual</span><strong>Negativa</strong><i>val. 03/10</i></div>
                            <div class="sol-cnpj-signal sol-cnpj-signal--warning"><span>CND Municipal</span><strong>Vence em 12 dias</strong><i>val. 25/07</i></div>
                            <div class="sol-cnpj-signal"><span>CNDT · TST</span><strong>Nada consta</strong><i>val. 21/11</i></div>
                            <div class="sol-cnpj-signal"><span>CRF FGTS</span><strong>Regular</strong><i>val. 08/08</i></div>
                            <div class="sol-cnpj-signal"><span>SINTEGRA</span><strong>Habilitado</strong><i>IE ativa</i></div>
                        </div>
                    </div>

                    <div class="sol-cnpj-block">
                        <div class="sol-cnpj-block-head"><span>Relevância na sua operação</span><em>EFD · 12 meses</em></div>
                        <div class="sol-cnpj-stats">
                            <div class="sol-cnpj-stat"><small>Comprado</small><strong>R$ 1,84 mi</strong></div>
                            <div class="sol-cnpj-stat"><small>Documentos</small><strong>642</strong></div>
                            <div class="sol-cnpj-stat"><small>Concentração</small><strong>7,3%</strong></div>
                        </div>
                    </div>

                    <p class="sol-cnpj-file-foot"><b>Última consulta há 2 dias · próximo ciclo em 05/08</b>Cada campo guarda fonte, data e metodologia no detalhe</p>
                </article>

                <div class="sol-cnpj-analysis">
                    <div class="sol-cnpj-analysis-head"><h3>Quatro camadas para decidir</h3><p>Cada camada responde uma pergunta diferente antes de contratar, manter, monitorar ou revisar a relação.</p></div>
                    <div class="sol-cnpj-layers">
                        <article class="sol-cnpj-layer" data-layer="1"><small>Identidade</small><h4>Quem é e como opera?</h4><p>Situação cadastral, QSA, CNAEs, endereço, porte, capital e regime tributário.</p><span class="sol-cnpj-layer-meta">Cadastro RFB · regime real ou estimado</span></article>
                        <article class="sol-cnpj-layer" data-layer="2"><small>Regularidade</small><h4>Está apto para a decisão?</h4><p>CND Federal, Estadual e Municipal, CNDT, FGTS e inscrição no SINTEGRA.</p><span class="sol-cnpj-layer-meta">6 certidões · validade e origem</span></article>
                        <article class="sol-cnpj-layer" data-layer="3"><small>Relevância fiscal</small><h4>Quanto essa relação representa?</h4><p>Compras, vendas, concentração, documentos e período real extraídos da escrituração.</p><span class="sol-cnpj-layer-meta">EFD e XML do seu acervo</span></article>
                        <article class="sol-cnpj-layer" data-layer="4"><small>Evolução</small><h4>O que mudou desde a última leitura?</h4><p>Ciclos de monitoramento, histórico, alerta de vencimento e nova classificação de risco.</p><span class="sol-cnpj-layer-meta">Score recalculado a cada ciclo</span></article>
                    </div>
                    <div class="sol-cnpj-actions">
                        <div class="sol-cnpj-action"><i>01</i><div><small>Agora</small><strong>Consultar individual ou em lote</strong></div><svg fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M9 5l7 7-7 7"/></svg></div>
                        <div class="sol-cnpj-action"><i>02</i><div><small>Contínuo</small><strong>Adicionar a um grupo monitorado</strong></div><svg fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M9 5l7 7-7 7"/></svg></div>
                        <div class="sol-cnpj-action"><i>03</i><div><small>Evidência</small><strong>Gerar alerta, histórico e dossiê</strong></div><svg fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M9 5l7 7-7 7"/></svg></div>
                    </div>
                    <div class="sol-cnpj-sources">
                        <div class="sol-sources-head">
                            <span>Fontes conectadas</span>
                            <em>{{ $fontesFiscais }} fiscais e cadastrais · {{ $totalFontes }} no catálogo completo</em>
                        </div>
                        <div class="sol-source-cloud">
                            @foreach([['Cadastro RFB','rfb'],['CND Federal','pgfn'],['CND Estadual','sefaz'],['CND Municipal','pref'],['CNDT','tst'],['CRF FGTS','caixa'],['SINTEGRA','unificada']] as [$source, $origem])
                                <span class="sol-source-chip">{{ $source }}<i>{{ $origem }}</i></span>
                            @endforeach
                        </div>
                    </div>
                </div>
            </div>

            <article class="sol-feature-card sol-feature-card--wide sol-credit-bridge" style="margin-top:.8rem" data-sol-reveal>
                    <div class="sol-feature-top"><span class="sol-feature-icon" style="background-color:rgba(255,255,255,.09);color:#fde68a"><svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M4 7h16M7 4v6m10-6v6M6 14h4m4 0h4M6 18h12"/></svg></span><span class="sol-feature-state">Consulta + crédito</span></div>
                    <h3>A consulta CNPJ alimenta o eixo de crédito IBS/CBS.</h3>
                    <p>O resultado não fica isolado em uma certidão. Regime, regularidade e movimentação se combinam para explicar quanto crédito o relacionamento pode gerar — e onde a exposição merece atenção.</p>
                    <div class="sol-bridge-flow">
                        <div class="sol-bridge-step"><small>01 · Consulta</small><strong>Identifica MEI, Simples ou Regime Normal</strong></div>
                        <div class="sol-bridge-step"><small>02 · Qualidade</small><strong>Preserva origem real ou estimada do regime</strong></div>
                        <div class="sol-bridge-step"><small>03 · Movimento</small><strong>Usa compras e vendas escrituradas no EFD</strong></div>
                        <div class="sol-bridge-step"><small>04 · Decisão</small><strong>Calcula potencial, aproveitável e em risco</strong></div>
                    </div>
                    <p class="sol-bridge-note">Se a Receita não publicar o regime, a plataforma pode estimá-lo com origem e ressalva explícitas — nunca sobrescreve informação oficial. Certidões e regularidade qualificam o risco, mas não reduzem o valor estimado em R$ sem evidência oficial de recolhimento.</p>
            </article>
            <a href="{{ route('precos') }}#precos-consumo" class="sol-text-link" data-sol-reveal>Ver o preço de cada fonte e dos kits →</a>
        </div>
    </section>

    <section id="reforma" class="sol-section sol-reform sol-dark-grid">
        <div class="sol-shell sol-reform-grid">
            <div data-sol-reveal>
                <span class="sol-kicker sol-kicker--light">04 — Reforma Tributária</span>
                <h2 class="sol-heading">Preparado para migrar sem perder o fio do crédito.</h2>
                <p class="sol-lead">A base histórica já está organizada para comparar o regime atual com a transição IBS/CBS. A OficialData transforma volume de entradas e regime do fornecedor em uma estimativa financeira de crédito tributário.</p>
                <div class="sol-reform-bullets">
                    <div class="sol-reform-bullet">Classifica fornecedor que gera crédito integral, parcial ou nenhum crédito IBS/CBS.</div>
                    <div class="sol-reform-bullet">Calcula crédito potencial, crédito aproveitável e valor estimado em risco por fornecedor.</div>
                    <div class="sol-reform-bullet">Mantém alíquotas parametrizadas por ano da transição, de 2026 ao regime pleno.</div>
                    <div class="sol-reform-bullet">Cruza a estimativa com regularidade fiscal e volume EFD, sem misturar risco de crédito com Score de conformidade.</div>
                </div>
            </div>
            <div class="sol-credit-sheet" data-sol-reveal>
                <div class="sol-credit-sheet-head">
                    <span>Dossiê de crédito IBS/CBS</span>
                    <strong>Exemplo · {{ $dossieFornecedores }} fornecedores</strong>
                </div>
                <div class="sol-credit-formula">
                    <small>A conta auditável</small>
                    <strong>Entradas × alíquota × fator do regime</strong>
                    <div class="sol-credit-inputs">
                        <span><i>Entradas EFD · 12 m</i>{{ $milhoes($dossieEntradas) }}</span>
                        <span><i>Alíquota de referência</i>{{ number_format($fullReformRate * 100, 1, ',', '.') }}%</span>
                        <span><i>Fator</i>por fornecedor</span>
                    </div>
                </div>
                <div class="sol-credit-steps">
                    <div class="sol-credit-step"><small>01 · Potencial</small><b>{{ $milhoes($dossiePotencial) }}</b><strong>Quanto existiria no regime regular</strong></div>
                    <div class="sol-credit-step sol-credit-step--ok"><small>02 · Aproveitável</small><b>{{ $milhoes($dossieAproveitavel) }}</b><strong>Quanto o regime do fornecedor transfere</strong></div>
                    <div class="sol-credit-step sol-credit-step--risk"><small>03 · Em risco</small><b>{{ $milhares($dossieRisco) }}</b><strong>A diferença que pede decisão</strong></div>
                </div>
                <div class="sol-credit-split">
                    <div class="sol-credit-bar" role="img" aria-label="{{ $dossiePctAproveitavel }}% aproveitável, {{ $dossiePctRisco }}% em risco">
                        <i style="width: {{ $dossiePctAproveitavel }}%"></i><u style="width: {{ $dossiePctRisco }}%"></u>
                    </div>
                    <div class="sol-credit-legend">
                        <span class="sol-credit-legend--ok">{{ $dossiePctAproveitavel }}% regime regular</span>
                        <span class="sol-credit-legend--risk">{{ $dossiePctRisco }}% Simples, MEI ou regime indefinido</span>
                    </div>
                </div>
                <div class="sol-transition">
                    <div class="sol-transition-year" style="--fase: 4%"><strong>2026</strong><span>fase de teste · {{ number_format(($reformRates[2026] ?? .01) * 100, 1, ',', '.') }}%</span></div>
                    <div class="sol-transition-year" style="--fase: 32%"><strong>2027–28</strong><span>CBS ganha peso</span></div>
                    <div class="sol-transition-year" style="--fase: 68%"><strong>2029–32</strong><span>IBS sobe por fase</span></div>
                    <div class="sol-transition-year" style="--fase: 100%"><strong>2033+</strong><span>estado pleno · ref. {{ number_format($fullReformRate * 100, 1, ',', '.') }}%</span></div>
                </div>
                <p class="sol-reform-note">É uma estimativa parametrizável para planejamento, não apuração oficial nem garantia de aproveitamento. Alíquota real, opção híbrida do Simples e recolhimento efetivo dependem da regulamentação e de fontes oficiais futuras.</p>
            </div>
        </div>
    </section>

    <section id="clearance" class="sol-section sol-section--paper">
        <div class="sol-shell sol-clearance-grid">
            <div data-sol-reveal>
                <span class="sol-kicker">05 — Clearance de documentos</span>
                <h2 class="sol-heading">O declarado de um lado. A situação oficial do outro.</h2>
                <p class="sol-lead">Valide NF-e e CT-e já importados ou consulte uma chave diretamente. O motor preserva o acervo declarado e o snapshot oficial para mostrar divergência sem misturar as fontes.</p>
                <div class="sol-reform-bullets" style="color:var(--sol-ink)">
                    <div class="sol-reform-bullet" style="color:#536071">Clearance básico individual ou em lote sobre documentos do acervo.</div>
                    <div class="sol-reform-bullet" style="color:#536071">Busca avulsa por chave com confirmação antes de reconsulta e nova cobrança.</div>
                    <div class="sol-reform-bullet" style="color:#536071">Classificação operacional, exposição e relatório executivo em PDF.</div>
                </div>
            </div>
            <div class="sol-compare" data-sol-reveal>
                <div class="sol-compare-doc">
                    <div>
                        <span class="sol-compare-doc-label">NF-e modelo 55 · série 1 · nº 4.281</span>
                        <strong>3524 0658 9210 0001 5500 1000 0042 8115 9430 0917</strong>
                    </div>
                    <span class="sol-compare-verdict">1 divergência</span>
                </div>

                <div class="sol-compare-head">
                    <span>Escrituração<i>XML do contador</i></span>
                    <b></b>
                    <span>Snapshot oficial<i>SEFAZ · há 4 min</i></span>
                </div>

                @foreach([
                    ['Situação', 'Regular', 'Cancelada · evento 110111', false],
                    ['Valor total', 'R$ 12.480,00', 'R$ 12.480,00', true],
                    ['Emissão', '12/06/2026', '12/06/2026', true],
                    ['Emitente', 'Distribuidora Horizonte', 'CNPJ mascarado resolvido', true],
                ] as [$campo, $left, $right, $match])
                    <div class="sol-compare-row {{ $match ? '' : 'sol-compare-row--alert' }}">
                        <span class="sol-compare-field">{{ $campo }}</span>
                        <span class="sol-compare-value">{{ $left }}</span>
                        <span class="sol-match {{ $match ? '' : 'sol-match--alert' }}">{{ $match ? '✓' : '!' }}</span>
                        <span class="sol-compare-value">{{ $right }}</span>
                    </div>
                @endforeach

                <div class="sol-compare-foot">
                    <span>Exposição do documento <strong>R$ 12.480,00</strong></span>
                    <span class="sol-compare-tag">Acervo e snapshot preservados lado a lado</span>
                </div>
            </div>
        </div>
    </section>

    @include('landing_page.solucoes._fontes', [
        'id' => 'fontes',
        'destaque' => ['fiscal', 'passivo', 'integridade', 'societaria_licencas'],
        'titulo' => 'A regularidade do cliente não cabe em seis certidões.',
        'texto' => 'O monitoramento da carteira usa as fontes fiscais, mas a mesma conta abre o catálogo inteiro — dívida ativa, sanção, licença e patrimônio entram quando o cliente pede due diligence, sem contratar outro produto.',
    ])

    @include('landing_page.solucoes._atlas', [
        'id' => 'acao',
        'kicker' => '06 — Da análise para a rotina',
        'titulo' => 'Tudo o que fecha o ciclo operacional.',
        'texto' => 'Não basta encontrar. A plataforma organiza o tratamento, preserva o histórico e entrega a evidência no formato que cliente, equipe e auditoria conseguem consumir.',
        'cards' => [
            ['Alertas', 'Central priorizada', 'Notas duplicadas, NCM ausente, certidão positiva ou vencendo, fornecedor irregular e gaps de importação.'],
            ['Workflow', 'Status e histórico', 'Marque, trate, resolva e recalcule alertas com metodologia e fonte de dados visíveis.'],
            ['Dossiês', 'Um CNPJ ou um lote', 'Gere dossiês de cliente e participante com regularidade, movimentação e crédito IBS/CBS.'],
            ['Relatórios', 'PDF, XLSX e CSV', 'Exporte dashboards, listas, resumos, cruzamentos, catálogo, notas e Score Fiscal.'],
            ['Cadastros', 'Clientes e participantes', 'Empresa própria automática, carteira administrada, vínculos, grupos e ações em massa.'],
            ['Equipe', 'Assentos e convites', 'Convide o time do escritório, controle quem entra e mantenha a carteira sob uma conta só.'],
            ['Governança', 'LGPD e rastreabilidade', 'Consentimentos, centro de privacidade, exportação de dados, solicitação de exclusão e trilhas.'],
            ['Comercial', 'Plano + saldo em reais', 'Assinaturas com limites e recursos, saldo incluso ou avulso, recarga e controle de consumo.'],
        ],
    ])

    @include('landing_page.solucoes._outras-verticais', ['atual' => 'contadores'])

    @include('landing_page.solucoes._cta-final', [
        'persona' => 'contador',
        'kicker' => 'A plataforma cresce com a sua operação',
        'titulo' => 'Seu próximo diagnóstico pode começar com um arquivo que você já tem.',
        'texto' => 'Crie a conta com '.\App\Support\TrialOferta::comCondicao().'. Importe uma escrituração real e veja como documentos, CNPJs, crédito tributário e risco passam a conversar.',
    ])
</div>
