@php
    // Bônus de qualificação (2026-09-30): o cadastro não concede trial; saldo é "até" o teto.
    $trialBalance = \App\Support\TrialOferta::maximo();
    $trialDays = (int) config('trial.validade_dias');

    // Preços vêm do config que a cobrança usa (config/monitoramento_processos.php e
    // config/advocacia.php). A landing não repete número em copy: preço ajustado por env
    // aparece aqui no mesmo deploy, e vigilância desligada some da página em vez de virar
    // promessa de produto que o usuário não consegue contratar.
    //
    // 🔴 Por PROCESSO/MÊS desde 2026-10-31, com cota inclusa no plano — a unidade que o mercado
    // usa. Sai do catálogo de planos, a mesma fonte da cobrança.
    $escadaProcesso = app(\App\Services\Monitoramento\PrecoMonitoramento::class)->escadaPorProcessoMes();
    $processoSemPlano = (float) (collect($escadaProcesso)->firstWhere('codigo', 'free')['mensal'] ?? 0);
    $processoMenor = (float) (collect($escadaProcesso)->min('mensal') ?? 0);
    $processosInclusos = collect($escadaProcesso)->where('inclusos', '>', 0)->pluck('inclusos');
    $vigilanciaLigada = (bool) config('monitoramento_processos.vigilancia_parte.habilitada');
    // Preço por CADÊNCIA desde 2026-08-18: a manchete leva o piso e a copy diz o teto. Citar só um
    // dos dois deixaria o cartão prometendo varredura diária pelo preço da mensal.
    $cadenciasVigilancia = app(\App\Services\Monitoramento\VigilanciaPartes::class)->cadencias();
    $precoVigilancia = $cadenciasVigilancia ? min(array_column($cadenciasVigilancia, 'preco')) : 0.0;
    $precoVigilanciaDiario = $cadenciasVigilancia ? max(array_column($cadenciasVigilancia, 'preco')) : 0.0;
    // Degrau por plano da linha diária (R$ 5 do Equipe para cima), do mesmo config da cobrança.
    $precoVigilanciaEquipe = (float) config('monitoramento_processos.vigilancia_parte.precos_por_plano.escritorio.1', $precoVigilanciaDiario);
    $precoFonte = (float) config('advocacia.preco_fonte_default', 1.0);

    // Contagem viva por grupo da vitrine — ver App\Support\Landing\ResumoFontesPublicas.
    // O detalhamento por grupo vive na seção compartilhada `_fontes`; aqui só o que a copy do
    // hero cita.
    $fontesProcessuais = $fontesPorGrupo['processual']['disponiveis'] ?? 0;
    $fontesJudiciais = $fontesPorGrupo['judicial']['disponiveis'] ?? 0;

    $solutionCatalog = [
        ['name' => 'Busca processual por CPF ou CNPJ', 'description' => 'Descubra a relação de processos de uma parte nos tribunais cobertos, sem número de processo em mãos.', 'anchor' => 'descoberta'],
        ['name' => 'Monitoramento de movimentações', 'description' => 'Andamento novo no processo vira alerta por e-mail, com linha do tempo e teor do ato.', 'anchor' => 'monitoramento'],
        ['name' => 'Vigilância da parte', 'description' => 'Novidades na relação de processos de um CPF/CNPJ, por tribunal e grau, em comparação com a linha de base.', 'anchor' => 'monitoramento'],
        ['name' => 'Agenda de prazos e feed .ics', 'description' => 'Prazo extraído do teor do ato entra no calendário do escritório sem login.', 'anchor' => 'prazos'],
        ['name' => 'Cálculos judiciais', 'description' => 'Atualização de débito judicial e custas processuais com exportação em PDF e Excel.', 'anchor' => 'calculos'],
        ['name' => 'Certidões e consultas à la carte', 'description' => 'Certidões judiciais, sanções, protestos e dívida ativa numa seleção só, com preço por fonte.', 'anchor' => 'fontes'],
    ];
@endphp

@push('structured-data')
@include('landing_page.partials.breadcrumb-schema', [
    'trail' => [
        ['name' => 'Início', 'url' => url('/')],
        ['name' => 'Para advogados', 'url' => url('/solucoes/advogados')],
    ],
])
<script type="application/ld+json">
{!! json_encode([
    '@@context' => 'https://schema.org',
    '@type' => 'ItemList',
    'name' => 'OficialData para advogados',
    'itemListElement' => collect($solutionCatalog)->map(fn ($solution, $index) => [
        '@type' => 'ListItem',
        'position' => $index + 1,
        'name' => $solution['name'],
        'description' => $solution['description'],
        'url' => url('/solucoes/advogados#'.$solution['anchor']),
    ])->all(),
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) !!}
</script>
@endpush

@include('landing_page.solucoes._estilos')

<div class="solutions-page">
    <section class="sol-hero" aria-labelledby="solutions-title">
        <div class="sol-shell sol-hero-grid">
            <div>
                <span class="sol-kicker sol-kicker--light">OficialData para escritórios de advocacia</span>
                <h1 id="solutions-title" class="sol-serif">O escritório inteiro.<br><em>Com o motor de dados por dentro.</em></h1>
                <p class="sol-hero-copy">
                    Clientes, tarefas, prazos, conversas da equipe e arquivos no mesmo lugar — e,
                    por baixo, a consulta às fontes oficiais, a certidão, a investigação, a busca
                    processual e o cálculo que o seu sistema de gestão manda você buscar fora.
                    O trabalho e a informação que o sustenta param de morar em dois sistemas.
                </p>
                <div class="sol-hero-actions">
                    <a href="{{ route('signup', ['persona' => 'advogado']) }}" class="btn-cta">Criar conta e solicitar trial</a>
                    <a href="#gestao" class="sol-btn-secondary">Ver como funciona <svg width="17" height="17" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg></a>
                </div>
                <div class="sol-hero-facts">
                    <span class="sol-hero-fact">Clientes, tarefas e chat da equipe</span>
                    <span class="sol-hero-fact">{{ $fontesProcessuais + $fontesJudiciais }} fontes processuais e de certidão</span>
                    <span class="sol-hero-fact">Sem plano: paga por fonte</span>
                </div>
            </div>

            <aside class="sol-radar" aria-label="Painel do contencioso">
                <div class="sol-radar-top">
                    <span class="sol-radar-label">Painel do contencioso</span>
                    <span class="sol-radar-live">Varredura de hoje</span>
                </div>

                <div class="sol-radar-stage sol-radar-stage--done">
                    <div class="sol-radar-stage-head"><span>01 · Descoberta</span><strong>Busca por documento</strong></div>
                    <div class="sol-radar-track"><i style="width: 100%; --delay: 0ms"></i></div>
                    <div class="sol-radar-stage-foot"><em>TJSP 1º e 2º grau · TJRJ/eproc</em><b>38 processos</b></div>
                </div>

                <div class="sol-radar-stage sol-radar-stage--live">
                    <div class="sol-radar-stage-head"><span>02 · Vigilância</span><strong>Partes acompanhadas</strong></div>
                    <div class="sol-radar-track"><i style="width: 68%; --delay: 260ms"></i></div>
                    <div class="sol-radar-stage-foot"><em>Ação nova contra o cliente</em><b>17 partes</b></div>
                </div>

                <div class="sol-radar-stage sol-radar-stage--done">
                    <div class="sol-radar-stage-head"><span>03 · Entrega</span><strong>Alerta · agenda · PDF</strong></div>
                    <div class="sol-radar-track"><i style="width: 100%; --delay: 520ms"></i></div>
                    <div class="sol-radar-stage-foot"><em>E-mail, feed .ics e relatório do processo</em><b>enviado</b></div>
                </div>

                <div class="sol-radar-output">
                    <div class="sol-radar-kpi"><small>Movimentações</small><strong>24</strong><span>últimas 24 h</span></div>
                    <div class="sol-radar-kpi sol-radar-kpi--risk"><small>Prazo em curso</small><strong>3</strong><span>vencem em 5 dias</span></div>
                    <div class="sol-radar-kpi"><small>Processo novo</small><strong>1</strong><span>parte vigiada</span></div>
                </div>

                <p class="sol-radar-foot">Cada linha abre o teor do ato e a origem da leitura no tribunal</p>
            </aside>
        </div>
    </section>

    {{-- 🔴 Hierarquia invertida em 28/10/2026 (decisão do Felipe): a página passa a abrir pela
         ROTINA do escritório e trata o motor de dados como o que a sustenta, não o contrário.
         Antes, a gestão era a seção 06, depois de descoberta, monitoramento, prazos e cálculos, e
         a página lia como ferramenta de consulta que também organiza o escritório. A home segue
         vendendo o motor — é o que as pessoas buscam e foi o que trouxe cliente; esta página é a
         peça de software de escritório, para onde apontam outbound e proposta. Mexer na ordem
         daqui sem mexer nas âncoras quebra a navegação lateral. --}}
    @include('landing_page.solucoes._nav-ancoras', ['links' => [
        ['gestao', 'Rotina do escritório'],
        ['descoberta', 'Descoberta'],
        ['monitoramento', 'Monitoramento'],
        ['prazos', 'Prazos'],
        ['calculos', 'Cálculos'],
        ['fontes', 'Certidões e fontes'],
    ]])

    @include('landing_page.solucoes._atlas', [
        'id' => 'gestao',
        'kicker' => '01 — A rotina do escritório',
        'titulo' => 'O dia do escritório cabe num sistema só.',
        'texto' => 'Carteira de clientes, tarefas com responsável, conversas da equipe, prazos, arquivos e permissões — a mesma base que as consultas, os processos e os cálculos alimentam. Não são dois sistemas conversando: é um só, e por isso o resultado de uma consulta já nasce no cliente certo, com a trilha de quem a pediu.',
        'cards' => [
            ['Tarefas', 'Responsáveis e revisão', 'Delegue tarefas avulsas ou ligadas a cliente, consulta, investigação e processo. Prioridade, prazo de entrega, execução e revisão com histórico.'],
            ['Conversas', 'Chat interno da equipe', 'Converse sobre o caso, mencione colegas e compartilhe anexos privados sem precisar abrir tarefa.'],
            ['Carteira', 'Clientes e partes', 'Cada parte consultada nasce vinculada ao cliente dono, e o acervo pode ser lido por cliente ou pelo escritório inteiro.'],
            ['Equipe', 'Assentos e permissões', 'Convide advogados e estagiários sob uma conta, com a mesma carteira, o mesmo saldo e acesso por papel.'],
            ['Prazos', 'Agenda do escritório', 'O prazo lido no teor do ato entra no calendário por feed, sem exigir login de quem só precisa ver a data.'],
            ['Arquivos', 'Documento ligado à origem', 'Todo PDF de certidão e todo relatório fica em Meus Arquivos, ligado ao cliente e à consulta que o gerou.'],
            ['Alertas', 'Uma fila de trabalho', 'Movimentação, prazo, certidão vencendo e processo novo da parte chegam na mesma lista priorizada.'],
            ['Governança', 'LGPD e rastreabilidade', 'Finalidade declarada nas fontes sensíveis, centro de privacidade, exportação e trilha de quem consultou o quê.'],
            ['Saldo', 'Pré-pago em reais', 'Sem mensalidade obrigatória: recarrega, consulta e vê o consumo por lote, com estorno quando a origem falha.'],
        ],
    ])

    <section id="descoberta" class="sol-section sol-section--soft">
        <div class="sol-shell">
            <header class="sol-section-head" data-sol-reveal>
                <div><span class="sol-kicker">02 — Descoberta</span><h2 class="sol-heading">Comece pelo documento da parte, não pelo número do processo.</h2></div>
                <p>Informe CPF ou CNPJ e receba a relação de processos nos tribunais cobertos. A cobertura é declarada por tribunal e grau — o que não está coberto aparece dito, em vez de sumir num resultado vazio.</p>
            </header>

            <div class="sol-journey" data-sol-reveal>
                @foreach([
                    ['01 / Buscar', 'CPF ou CNPJ', 'Uma consulta resolve a parte e devolve a relação de processos nos tribunais cobertos, sem número em mãos.', 'M21 21l-4.35-4.35M11 19a8 8 0 100-16 8 8 0 000 16z'],
                    ['02 / Escolher', 'Ativação em lote', 'Selecione o que interessa e coloque sob monitoramento de uma vez, com a prévia do que vai ser cobrado.', 'M9 12l2 2 4-4m5 2a8 8 0 11-16 0 8 8 0 0116 0z'],
                    ['03 / Acompanhar', 'Linha do tempo', 'Cada processo guarda partes, classe, valor, apensos, audiências e o teor de cada movimentação.', 'M12 8v4l3 2m6-2a9 9 0 11-18 0 9 9 0 0118 0z'],
                    ['04 / Entregar', 'Relatório e agenda', 'Gere PDF do processo ou do lote e mande os prazos direto para o calendário do escritório.', 'M9 17v-6h13M4 7h16M4 7l3-3m-3 3l3 3'],
                ] as [$number, $title, $text, $icon])
                    <article class="sol-journey-step"><span class="sol-journey-num">{{ $number }}</span><h3>{{ $title }}</h3><p>{{ $text }}</p><span class="sol-journey-token"><svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="{{ $icon }}"/></svg></span></article>
                @endforeach
            </div>

            <article class="sol-feature-card sol-feature-card--wide" style="margin-top:.85rem" data-sol-reveal>
                <div class="sol-feature-top"><span class="sol-feature-state">Como a busca é cobrada</span></div>
                <h3>A descoberta é caução, não uma segunda receita.</h3>
                <p>A busca por documento é uma chamada paga ao tribunal e por isso é cobrada na hora. Quando você coloca o primeiro processo daquela parte sob monitoramento, o valor volta para o saldo. Quem converte não paga pela descoberta; quem só olha, paga.</p>
                <div class="sol-note">Numeração antiga também resolve: processo anterior ao padrão CNJ é reconhecido e ligado ao número atual, e apensos aparecem como processos ligados em vez de linhas soltas.</div>
            </article>
        </div>
    </section>

    <section id="monitoramento" class="sol-section">
        <div class="sol-shell">
            <header class="sol-section-head" data-sol-reveal>
                <div><span class="sol-kicker">03 — Monitoramento</span><h2 class="sol-heading">Dois produtos, duas perguntas diferentes.</h2></div>
                <p>Monitorar processo responde “o que aconteceu no processo X?”. Vigiar a parte responde “entrou ação nova contra ela?”. São cobranças separadas porque são varreduras diferentes — e a segunda é a que evita revelia.</p>
            </header>

            <div class="sol-price-grid" data-sol-reveal>
                <article class="sol-price-card">
                    <small>Por processo</small>
                    <strong>@brl($processoSemPlano)</strong>
                    <b>por processo acompanhado / mês</b>
                    <p>Movimentação nova vira alerta por e-mail, com o teor do ato, a classificação e a linha do tempo completa do processo.</p>
                    {{-- 🔴 `@endif` NUNCA encostado em palavra (`@endifO`): o Blade não compila e a
                         página inteira cai em 500. O espaço antes do texto é obrigatório. --}}
                    <em>@if($processosInclusos->isNotEmpty()){{ $processosInclusos->first() }} a {{ $processosInclusos->last() }} processos já vêm inclusos no plano; acima da cota, a partir de @brl($processoMenor) por processo no mês. @endif O preço é por processo, não por verificação: processo que se movimenta é lido todo dia útil e a conta não muda.</em>
                </article>
                @if($vigilanciaLigada)
                    <article class="sol-price-card">
                        <small>Por parte</small>
                        <strong>@brl($precoVigilancia)</strong>
                        <b>por parte vigiada / mês, por tribunal e grau</b>
                        <p>Varredura da relação da parte na frequência que você escolher, em dia útil. Processo que aparece pela primeira vez é notificado como novo — antes de a citação chegar ao escritório.</p>
                        <em>@brl($precoVigilancia) verificando 1x por mês, @brl($precoVigilanciaDiario) verificando todo dia útil (@brl($precoVigilanciaEquipe) a partir do plano Equipe). Linha de base é montada logo após a contratação, para o primeiro alerta ser novidade de verdade.</em>
                    </article>
                @endif
                <article class="sol-price-card">
                    <small>Avulso</small>
                    <strong>@brl($precoFonte)</strong>
                    <b>por fonte consultada</b>
                    <p>Sem plano e sem assinatura: monte a seleção de fontes, veja o total antes de executar e pague pelo que consultou.</p>
                    <em>Falha na origem estorna o que foi cobrado, fonte a fonte.</em>
                </article>
            </div>

            <div class="sol-split" style="margin-top:2rem" data-sol-reveal>
                <div>
                    <span class="sol-kicker">O que chega até você</span>
                    <h3 class="sol-heading" style="font-size:clamp(1.7rem,2.6vw,2.3rem)">O alerta traz o ato, não um aviso de que algo mudou.</h3>
                    <p class="sol-lead">A movimentação é classificada e o e-mail carrega o teor. Nos dias sem novidade, o resumo periódico diz que a varredura rodou — silêncio de sistema e silêncio de tribunal deixam de ser a mesma coisa.</p>
                    <div class="sol-reform-bullets" style="color:var(--sol-ink)">
                        <div class="sol-reform-bullet" style="color:#536071">Alerta imediato ou digest, na cadência que o escritório escolher.</div>
                        <div class="sol-reform-bullet" style="color:#536071">Linha do tempo com classe, partes, valor da ação, audiências e apensos.</div>
                        <div class="sol-reform-bullet" style="color:#536071">Relatório do processo em PDF, individual ou em lote, para anexar ou mandar ao cliente.</div>
                    </div>
                </div>
                <div>
                    <div class="sol-timeline">
                        <div class="sol-timeline-row sol-timeline-row--alert">
                            <small>hoje</small>
                            <span>Sentença publicada — prazo de recurso começa em 11/08</span>
                            <b>prazo</b>
                        </div>
                        <div class="sol-timeline-row">
                            <small>ontem</small>
                            <span>Juntada de petição da parte contrária</span>
                            <b>andamento</b>
                        </div>
                        <div class="sol-timeline-row">
                            <small>03/08</small>
                            <span>Audiência de conciliação designada para 22/09, 14h</span>
                            <b>audiência</b>
                        </div>
                        <div class="sol-timeline-row">
                            <small>01/08</small>
                            <span>Processo novo contra cliente vigiado — execução fiscal, 1º grau</span>
                            <b>parte vigiada</b>
                        </div>
                    </div>
                    <div class="sol-note">A cobrança acontece antes da consulta e a espera diz em que etapa está. Consulta que falha na origem devolve o valor — não fica saldo preso em varredura que não aconteceu.</div>
                </div>
            </div>
        </div>
    </section>

    <section id="prazos" class="sol-section sol-section--paper">
        <div class="sol-shell sol-split">
            <div data-sol-reveal>
                <span class="sol-kicker">04 — Agenda de prazos</span>
                <h2 class="sol-heading">O prazo vai até onde você já organiza o dia.</h2>
                <p class="sol-lead">O classificador extrai a data de publicação do teor do ato — um dado que é futuro em relação à movimentação. Dá para avisar antes de o prazo começar a correr, em vez de depois.</p>
                <div class="sol-reform-bullets" style="color:var(--sol-ink)">
                    <div class="sol-reform-bullet" style="color:#536071">Agenda abre pelo que vem, não pelo que já passou.</div>
                    <div class="sol-reform-bullet" style="color:#536071">Feed <code>.ics</code> por token: Google Agenda e Outlook assinam e atualizam sozinhos, sem login.</div>
                    <div class="sol-reform-bullet" style="color:#536071">Audiência marcada entra junto — é o compromisso mais caro de perder.</div>
                    <div class="sol-reform-bullet" style="color:#536071">A agenda declara de quem é cada compromisso e onde a cobertura ainda não alcança.</div>
                </div>
            </div>
            <div class="sol-timeline" data-sol-reveal style="align-self:center">
                <div class="sol-timeline-row"><small>seg 11/08</small><span>Recurso — Ação de cobrança nº 1004…-62.2026</span><b>início do prazo</b></div>
                <div class="sol-timeline-row sol-timeline-row--alert"><small>qui 14/08</small><span>Contestação — Execução fiscal nº 0041…-62.2006</span><b>vence em 3 d</b></div>
                <div class="sol-timeline-row"><small>seg 22/09</small><span>Audiência de conciliação · Foro Central</span><b>audiência</b></div>
                <div class="sol-timeline-row"><small>—</small><span>2 partes sem cobertura no tribunal do processo</span><b>lacuna</b></div>
            </div>
        </div>
    </section>

    <section id="calculos" class="sol-section">
        <div class="sol-shell">
            <header class="sol-section-head" data-sol-reveal>
                <div><span class="sol-kicker">05 — Cálculos judiciais</span><h2 class="sol-heading">Duas perguntas, dois motores. Nenhum total cruza para o outro.</h2></div>
                <p>Quanto vale hoje um valor de outra data é uma pergunta. Quanto custa tocar o processo é outra, com insumos próprios. Somar as duas produziria um número que não significa nada.</p>
            </header>
            <div class="sol-feature-grid" data-sol-reveal>
                <article class="sol-feature-card">
                    <div class="sol-feature-top"><span class="sol-feature-icon"><svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M12 3v18m6-13H9a3 3 0 000 6h6a3 3 0 010 6H6"/></svg></span><span class="sol-feature-state">Em produção</span></div>
                    <h3>Atualização de débito judicial</h3>
                    <p>Traz um valor de outra data para hoje: correção, juros, multa e honorários, com a memória de cálculo que a petição precisa mostrar.</p>
                    <span class="sol-feature-meta">Prévia antes de salvar · exportação em PDF e Excel</span>
                </article>
                <article class="sol-feature-card">
                    <div class="sol-feature-top"><span class="sol-feature-icon"><svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M4 6h16M4 12h16M4 18h10M18 15v6m3-3h-6"/></svg></span><span class="sol-feature-state">Em produção</span></div>
                    <h3>Custas processuais</h3>
                    <p>Quanto o escritório gasta para tocar o caso no período, com custo total e custo líquido — a conta que decide se o processo se paga.</p>
                    <span class="sol-feature-meta">Cálculo salvo no processo · PDF em lote</span>
                </article>
            </div>
            <div class="sol-note" data-sol-reveal>O cálculo fica preso ao processo em que foi feito: abrir o processo mostra o que já foi calculado, e o PDF do lote resolve todos os cálculos salvos de uma vez.</div>
        </div>
    </section>

    @include('landing_page.solucoes._fontes', [
        'id' => 'fontes',
        'destaque' => ['processual', 'judicial', 'passivo', 'integridade', 'pessoa_fisica'],
        'titulo' => 'O contencioso não para no tribunal.',
        'texto' => 'Processo é uma fonte entre muitas. A mesma seleção que busca ações da parte levanta certidão, dívida ativa, protesto, sanção e patrimônio — sem plano, com preço por fonte e comprovante arquivado em cada uma.',
    ])

    <section class="sol-section">
        <div class="sol-shell">
            <div class="sol-note" data-sol-reveal>Fonte cuja origem oficial sai do ar deixa de ser vendida sozinha e volta quando a origem responde. A certidão emitida entra no registro com validade acompanhada e alerta antes de vencer, para não refazer o pacote inteiro por causa de um documento vencido.</div>
            <a href="{{ route('precos') }}" class="sol-text-link" data-sol-reveal>Ver preços e saldo →</a>
        </div>
    </section>

    <section class="sol-section">
        <div class="sol-shell">
            <div class="sol-note" data-sol-reveal>Cobertura é declarada, não presumida: a plataforma diz em quais tribunais e graus a parte está coberta — e onde ainda não está.</div>
            <h2>Relatórios e organização do escritório</h2>
            <p>Conheça os <a href="/solucoes/relatorios" class="sol-text-link">relatórios e dossiês</a> e o detalhe de <a href="/solucoes/escritorio" class="sol-text-link">clientes, tarefas e conversas da equipe</a>.</p>
        </div>
    </section>

    @include('landing_page.solucoes._outras-verticais', ['atual' => 'advogados'])

    @include('landing_page.solucoes._cta-final', [
        'persona' => 'advogado',
        'kicker' => 'Comece pela parte que mais te preocupa',
        'titulo' => 'Uma busca por CPF ou CNPJ já mostra o que o escritório não estava vendo.',
        'texto' => 'Crie a conta com '.\App\Support\TrialOferta::comCondicao().'. Busque uma parte real e decida o que colocar sob monitoramento depois de ver a relação.',
    ])
</div>
