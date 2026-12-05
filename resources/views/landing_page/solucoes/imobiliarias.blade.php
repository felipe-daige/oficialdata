@php
    // Bônus de qualificação (2026-09-30): o cadastro não concede trial; saldo é "até" o teto.
    $trialBalance = \App\Support\TrialOferta::maximo();
    $trialDays = (int) config('trial.validade_dias');
    $precoFonte = (float) config('advocacia.preco_fonte_default', 1.0);

    // Contagem viva por grupo da vitrine — ver App\Support\Landing\ResumoFontesPublicas.
    // Dois grupos desde 2026-08-26 (registro urbano+rural e imóvel rural): a página de
    // imobiliária anuncia o total de fontes de imóvel, então soma os dois — ler só um
    // encolheria o número pela metade sem que nada quebrasse para avisar.
    $fontesImoveis = ($fontesPorGrupo['imoveis_registro']['disponiveis'] ?? 0)
        + ($fontesPorGrupo['imoveis_rural']['disponiveis'] ?? 0);
    $fontesPassivo = $fontesPorGrupo['passivo']['disponiveis'] ?? 0;
    $fontesJudiciais = $fontesPorGrupo['judicial']['disponiveis'] ?? 0;
    $fontesFiscais = $fontesPorGrupo['fiscal']['disponiveis'] ?? 0;

    // Custo do dossiê à la carte. Sem plano: é soma de fontes, e por isso a página consegue
    // mostrar a conta em vez de prometer "a partir de".
    $fontesDossiePj = 12;
    $fontesDossiePf = 11;

    $solutionCatalog = [
        ['name' => 'Due diligence do vendedor', 'description' => 'Regularidade fiscal, execuções, dívida ativa e integridade do vendedor PJ ou PF antes da escritura.', 'anchor' => 'dossie'],
        ['name' => 'Rastreio de execução e insolvência', 'description' => 'Ações e execuções em curso, protesto e dívida ativa, os sinais de fraude à execução.', 'anchor' => 'execucao'],
        ['name' => 'Consultas de imóvel rural e da União', 'description' => 'INCRA/SIGEF, CAR, CAFIR e SPU a partir do titular ou do imóvel.', 'anchor' => 'imovel'],
        ['name' => 'Certidões com validade acompanhada', 'description' => 'Alerta antes de vencer e re-emissão em um clique, para o pacote não vencer na véspera da assinatura.', 'anchor' => 'validade'],
        ['name' => 'Carteira e equipe da imobiliária', 'description' => 'Clientes, corretores, saldo em reais e arquivos organizados por transação.', 'anchor' => 'gestao'],
    ];
@endphp

@push('structured-data')
@include('landing_page.partials.breadcrumb-schema', [
    'trail' => [
        ['name' => 'Início', 'url' => url('/')],
        ['name' => 'Para imobiliárias', 'url' => url('/solucoes/imobiliarias')],
    ],
])
<script type="application/ld+json">
{!! json_encode([
    '@@context' => 'https://schema.org',
    '@type' => 'ItemList',
    'name' => 'OficialData para imobiliárias',
    'itemListElement' => collect($solutionCatalog)->map(fn ($solution, $index) => [
        '@type' => 'ListItem',
        'position' => $index + 1,
        'name' => $solution['name'],
        'description' => $solution['description'],
        'url' => url('/solucoes/imobiliarias#'.$solution['anchor']),
    ])->all(),
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) !!}
</script>
@endpush

@include('landing_page.solucoes._estilos')

<div class="solutions-page">
    <section class="sol-hero" aria-labelledby="solutions-title">
        <div class="sol-shell sol-hero-grid">
            <div>
                <span class="sol-kicker sol-kicker--light">OficialData para imobiliárias</span>
                <h1 id="solutions-title" class="sol-serif">O risco da escritura mora no <em>CPF do vendedor.</em></h1>
                <p class="sol-hero-copy">
                    Vendedor com execução em curso transforma o comprador em réu de embargos anos
                    depois. A matrícula mostra o imóvel; as certidões mostram a pessoa que está
                    vendendo. Conecte os dois lados do dossiê e acompanhe a operação até a assinatura.
                </p>
                <div class="sol-hero-actions">
                    <a href="{{ route('signup', ['persona' => 'imobiliaria']) }}" class="btn-cta">Criar conta e solicitar trial</a>
                    <a href="#dossie" class="sol-btn-secondary">Ver o dossiê <svg width="17" height="17" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg></a>
                </div>
                <div class="sol-hero-facts">
                    <span class="sol-hero-fact">@brl($precoFonte) por fonte consultada</span>
                    <span class="sol-hero-fact">Vendedor PF e PJ</span>
                    <span class="sol-hero-fact">Comprovante em PDF de cada certidão</span>
                </div>
            </div>

            <aside class="sol-radar" aria-label="Dossiê do vendedor">
                <div class="sol-radar-top">
                    <span class="sol-radar-label">Dossiê do vendedor</span>
                    <span class="sol-radar-live">Compra e venda</span>
                </div>

                <div class="sol-radar-stage sol-radar-stage--done">
                    <div class="sol-radar-stage-head"><span>01 · Identidade</span><strong>Cadastro e situação</strong></div>
                    <div class="sol-radar-track"><i style="width: 100%; --delay: 0ms"></i></div>
                    <div class="sol-radar-stage-foot"><em>Pessoa física ou jurídica</em><b>ok</b></div>
                </div>

                <div class="sol-radar-stage sol-radar-stage--done">
                    <div class="sol-radar-stage-head"><span>02 · Regularidade</span><strong>Certidões nas 3 esferas</strong></div>
                    <div class="sol-radar-track"><i style="width: 100%; --delay: 260ms"></i></div>
                    <div class="sol-radar-stage-foot"><em>Federal, estadual, municipal e trabalhista</em><b>6 negativas</b></div>
                </div>

                <div class="sol-radar-stage sol-radar-stage--live">
                    <div class="sol-radar-stage-head"><span>03 · Execução</span><strong>Ações e dívida ativa</strong></div>
                    <div class="sol-radar-track"><i style="width: 72%; --delay: 520ms"></i></div>
                    <div class="sol-radar-stage-foot"><em>Judicial, protesto e inadimplência</em><b>1 achado</b></div>
                </div>

                <div class="sol-radar-output">
                    <div class="sol-radar-kpi"><small>Fontes no dossiê</small><strong>{{ $fontesDossiePj }}</strong><span>vendedor PJ</span></div>
                    <div class="sol-radar-kpi sol-radar-kpi--risk"><small>Execução ativa</small><strong>1</strong><span>1º grau</span></div>
                    <div class="sol-radar-kpi"><small>Certidão vencendo</small><strong>2</strong><span>em 15 dias</span></div>
                </div>

                <p class="sol-radar-foot">Cada linha guarda o PDF oficial, a data de emissão e a validade</p>
            </aside>
        </div>
    </section>

    @include('landing_page.solucoes._nav-ancoras', ['links' => [
        ['dossie', 'Dossiê do vendedor'],
        ['execucao', 'Execução e passivo'],
        ['imovel', 'Consultas de imóvel'],
        ['validade', 'Validade e alertas'],
        ['fontes', 'Catálogo de fontes'],
        ['gestao', 'Carteira e equipe'],
    ]])

    <section id="dossie" class="sol-section sol-section--soft">
        <div class="sol-shell">
            <header class="sol-section-head" data-sol-reveal>
                <div><span class="sol-kicker">01: Due diligence do vendedor</span><h2 class="sol-heading">O pacote que o despachante leva dias para montar, numa seleção só.</h2></div>
                <p>Você marca as fontes, vê o total antes de executar e recebe cada comprovante em PDF, arquivado junto ao cliente da transação. Sem plano e sem mensalidade: o preço é por fonte consultada.</p>
            </header>

            <div class="sol-split" data-sol-reveal>
                <div>
                    <h3 class="sol-heading" style="font-size:clamp(1.55rem,2.4vw,2rem)">Vendedor pessoa jurídica</h3>
                    <p class="sol-lead">Empresa vendendo imóvel próprio soma passivo tributário, trabalhista e de integridade ao risco da operação.</p>
                    <div class="sol-kit-grid">
                        @foreach([
                            ['Cadastro e situação', 'Situação cadastral, sócios e atividade'],
                            ['Certidões tributárias', 'Federal, estadual e municipal'],
                            ['Dívida ativa', 'Devedores PGFN e dívida ativa estadual'],
                            ['Trabalhista', 'CNDT e certidão de débitos do MTE'],
                            ['Processos', 'Ações e execuções em 1º e 2º grau'],
                            ['Integridade', 'Improbidade, CEIS e CNEP'],
                        ] as [$titulo, $detalhe])
                            <div class="sol-kit-item">
                                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M5 13l4 4L19 7"/></svg>
                                <div><strong>{{ $titulo }}</strong><span>{{ $detalhe }}</span></div>
                            </div>
                        @endforeach
                    </div>
                </div>
                <div>
                    <h3 class="sol-heading" style="font-size:clamp(1.55rem,2.4vw,2rem)">Vendedor pessoa física</h3>
                    <p class="sol-lead">No residencial a maioria dos vendedores é PF, e o conjunto de fontes é outro, porque quatro delas só existem para CNPJ.</p>
                    <div class="sol-kit-grid">
                        @foreach([
                            ['Cadastro da pessoa', 'Situação do CPF na Receita Federal'],
                            ['Certidão federal', 'CND da União e regularidade trabalhista'],
                            ['Superiores e federal', 'STJ, Justiça Federal e Ministério Público Federal'],
                            ['Dívida ativa', 'Devedores PGFN e CADIN'],
                            ['Processos', 'Ações e execuções em 1º e 2º grau'],
                            ['Integridade', 'Improbidade, CEIS e CNEP'],
                        ] as [$titulo, $detalhe])
                            <div class="sol-kit-item">
                                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M5 13l4 4L19 7"/></svg>
                                <div><strong>{{ $titulo }}</strong><span>{{ $detalhe }}</span></div>
                            </div>
                        @endforeach
                    </div>
                    <div class="sol-note">Fonte que só aceita CNPJ não é executada, nem cobrada, quando o alvo é pessoa física. O que não se aplica aparece dito, em vez de voltar “nada consta” a preço cheio.</div>
                </div>
            </div>
        </div>
    </section>

    <section id="execucao" class="sol-section">
        <div class="sol-shell sol-split">
            <div data-sol-reveal>
                <span class="sol-kicker">02: Execução e passivo</span>
                <h2 class="sol-heading">Fraude à execução é o achado que derruba o negócio.</h2>
                <p class="sol-lead">Certidão negativa de tributo não responde se existe ação de execução em curso. É a relação de processos da parte que responde, e ela é consultada pelo mesmo documento do vendedor, sem número de processo em mãos.</p>
                <div class="sol-reform-bullets" style="color:var(--sol-ink)">
                    <div class="sol-reform-bullet" style="color:#536071">Relação de ações e execuções da parte em 1º e 2º grau.</div>
                    <div class="sol-reform-bullet" style="color:#536071">Protesto em cartório e dívida ativa estadual e municipal.</div>
                    <div class="sol-reform-bullet" style="color:#536071">{{ $fontesPassivo }} fontes de passivo e {{ $fontesJudiciais }} de certidão judicial disponíveis agora.</div>
                    <div class="sol-reform-bullet" style="color:#536071">Achado abre o registro, com data, origem e o comprovante que sustenta a recusa.</div>
                </div>
                <div class="sol-note">Cobertura processual é declarada por tribunal e grau. Parte de fora da cobertura aparece como lacuna, não como “nada consta”, que seria um falso negativo cobrado a preço cheio.</div>
            </div>
            <div data-sol-reveal>
                <div class="sol-timeline">
                    <div class="sol-timeline-row"><small>federal</small><span>CND da União · nada consta</span><b>negativa</b></div>
                    <div class="sol-timeline-row"><small>trabalh.</small><span>CNDT · nada consta</span><b>negativa</b></div>
                    <div class="sol-timeline-row sol-timeline-row--alert"><small>judicial</small><span>Execução fiscal em curso · 1º grau · distribuída em 2023</span><b>achado</b></div>
                    <div class="sol-timeline-row"><small>protesto</small><span>Cartório · nenhum título protestado</span><b>negativa</b></div>
                    <div class="sol-timeline-row"><small>integrid.</small><span>Improbidade, CEIS e CNEP · nada consta</span><b>negativa</b></div>
                </div>
                <div class="sol-note">Fonte cuja origem oficial sai do ar deixa de ser vendida sozinha e volta quando responde. Falha depois da cobrança estorna o valor, fonte a fonte.</div>
            </div>
        </div>
    </section>

    <section id="imovel" class="sol-section sol-section--paper">
        <div class="sol-shell">
            <header class="sol-section-head" data-sol-reveal>
                <div><span class="sol-kicker">03: Consultas de imóvel</span><h2 class="sol-heading">Do mapa do registro à matrícula e à certidão de inteiro teor.</h2></div>
                <p>{{ $fontesImoveis }} fontes do grupo de imóveis estão disponíveis agora. A plataforma cobre imóvel rural, patrimônio da União e o fluxo registral pelo Registro de Imóveis, sempre conforme o serviço e o cartório atendido.</p>
            </header>
            <div class="sol-feature-grid" data-sol-reveal>
                <article class="sol-feature-card">
                    <div class="sol-feature-top"><span class="sol-feature-state">Disponível</span></div>
                    <h3>Rural: INCRA, CAR e CAFIR</h3>
                    <p>Parcelas por titular no SIGEF, dados e polígono do imóvel no CAR, demonstrativo de Reserva Legal e APP, e a ficha do imóvel rural na Receita Federal.</p>
                    <span class="sol-feature-meta">Consulta por titular ou pelo identificador do imóvel</span>
                </article>
                <article class="sol-feature-card">
                    <div class="sol-feature-top"><span class="sol-feature-state">Disponível</span></div>
                    <h3>Imóveis da União</h3>
                    <p>Relação de imóveis da União vinculados ao titular e a certidão correspondente, o caso que costuma aparecer tarde demais em terreno de marinha.</p>
                    <span class="sol-feature-meta">SPU · comprovante em PDF</span>
                </article>
                <article class="sol-feature-card">
                    <div class="sol-feature-top"><span class="sol-feature-state">Disponível</span></div>
                    <h3>Cartório e visualização da matrícula</h3>
                    <p>Descubra o registro competente e consulte o conteúdo da matrícula: titularidade, atos, ônus e penhoras. A visualização serve para análise, mas não tem fé pública nem validade de certidão.</p>
                    <span class="sol-feature-meta">Registro de Imóveis · preço confirmado por cartório</span>
                </article>
                <article class="sol-feature-card">
                    <div class="sol-feature-top"><span class="sol-feature-state">Disponível</span></div>
                    <h3>Certidão de inteiro teor</h3>
                    <p>Peça o documento assinado digitalmente pelo cartório, com fé pública. O prazo, o emolumento e a disponibilidade são confirmados antes do protocolo.</p>
                    <span class="sol-feature-meta">Entrega assíncrona · conforme cobertura do cartório</span>
                </article>
            </div>
            <div class="sol-note" data-sol-reveal>O dossiê conecta duas investigações diferentes: <b>a pessoa do vendedor</b> e <b>o registro do imóvel</b>. A cobertura e o preço do ato registral variam por cartório.</div>
            <p style="margin-top:20px" data-sol-reveal><a href="{{ route('solucoes.ferramenta', ['ferramenta' => 'imoveis']) }}" class="sol-btn-secondary" style="color:var(--sol-blue);border-color:var(--sol-line)">Ver tudo o que pedimos ao cartório: certidões, monitor da matrícula e registro de título →</a></p>
        </div>
    </section>

    <section id="validade" class="sol-section">
        <div class="sol-shell sol-split">
            <div data-sol-reveal>
                <span class="sol-kicker">04: Validade e alertas</span>
                <h2 class="sol-heading">Certidão vencida na véspera da assinatura é problema resolvido.</h2>
                <p class="sol-lead">Toda certidão emitida entra num registro com data de emissão, validade e a origem daquela validade, se veio da própria certidão ou da regra do órgão. Órgão sem prazo conhecido fica sem validade de propósito: alerta errado é pior que alerta nenhum.</p>
                <div class="sol-reform-bullets" style="color:var(--sol-ink)">
                    <div class="sol-reform-bullet" style="color:#536071">Avisos em 15, 7 e 1 dia antes do vencimento, e um quando vence.</div>
                    <div class="sol-reform-bullet" style="color:#536071">Re-emissão em um clique a partir do próprio alerta.</div>
                    <div class="sol-reform-bullet" style="color:#536071">O PDF fica em Meus Arquivos, ligado ao cliente e à consulta que o gerou.</div>
                    <div class="sol-reform-bullet" style="color:#536071">Refaz só o documento vencido, não o pacote inteiro.</div>
                </div>
            </div>
            <div class="sol-timeline" data-sol-reveal style="align-self:center">
                <div class="sol-timeline-row"><small>14/09</small><span>CND Federal · vendedor da unidade 142</span><b>válida</b></div>
                <div class="sol-timeline-row sol-timeline-row--alert"><small>21/08</small><span>CND Municipal · vence em 15 dias</span><b>re-emitir</b></div>
                <div class="sol-timeline-row"><small>03/10</small><span>CNDT · vendedor da unidade 142</span><b>válida</b></div>
                <div class="sol-timeline-row"><small>-</small><span>Certidão de órgão sem prazo publicado</span><b>sem validade</b></div>
            </div>
        </div>
    </section>

    @include('landing_page.solucoes._fontes', [
        'id' => 'fontes',
        'destaque' => ['imoveis_registro', 'imoveis_rural', 'passivo', 'processual', 'fiscal', 'judicial'],
        'titulo' => 'O dossiê é montado a partir deste catálogo.',
        'texto' => 'Nada aqui é exclusivo de um pacote fechado: você escolhe as fontes de cada negócio, vê o total antes de executar e guarda o comprovante de cada uma. O que ainda não está integrado não aparece na lista.',
    ])

    @include('landing_page.solucoes._atlas', [
        'id' => 'gestao',
        'kicker' => '05, Carteira e equipe',
        'titulo' => 'Uma imobiliária é uma carteira com várias transações abertas.',
        'texto' => 'O produto já trata carteira, equipe, saldo e arquivos, é a mesma base que o escritório contábil usa para administrar dezenas de clientes.',
        'cards' => [
            ['Carteira', 'Um cliente por transação', 'Cada vendedor, comprador ou locatário consultado nasce vinculado ao cliente dono, e o histórico fica com ele.'],
            ['Equipe', 'Corretores com assento', 'Convide o time, com a mesma carteira e o mesmo saldo sob uma conta só.'],
            ['Arquivos', 'PDF de cada certidão', 'Todo comprovante fica arquivado, pronto para anexar ao processo de escritura.'],
            ['Saldo', 'Pré-pago em reais', 'Sem mensalidade obrigatória: recarrega, consulta e vê quanto custou cada dossiê.'],
            ['Alertas', 'Fila única', 'Certidão vencendo, achado novo e pendência de consulta chegam no mesmo lugar.'],
            ['Seleção salva', 'Repetir o pacote', 'A seleção de fontes que a casa usa vira um preset nomeado, em vez de ser remontada a cada negócio.'],
            ['Governança', 'LGPD', 'Finalidade declarada nas fontes sensíveis, centro de privacidade, exportação e trilha de acesso.'],
            ['Exportação', 'PDF e planilha', 'Leve o resultado para o cliente, para o advogado do negócio ou para o cartório.'],
        ],
    ])

    @include('landing_page.solucoes._outras-verticais', ['atual' => 'imobiliarias'])

    @include('landing_page.solucoes._cta-final', [
        'persona' => 'imobiliaria',
        'kicker' => 'Comece pelo negócio que está na mesa hoje',
        'titulo' => 'Um dossiê de vendedor custa menos que o cafezinho da assinatura.',
        'texto' => 'Crie a conta com '.\App\Support\TrialOferta::comCondicao().'. Levante o dossiê de um vendedor real antes de fechar a próxima proposta.',
    ])
</div>
