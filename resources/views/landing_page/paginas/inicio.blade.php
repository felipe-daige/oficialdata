@php
    $totalFontes = $totalFontes ?? \App\Support\Landing\ResumoFontesPublicas::totalCatalogo();
    $trialSaldo = (float) config('trial.saldo_reais');
    $trialDias = (int) config('trial.validade_dias');
@endphp

@push('structured-data')
<script type="application/ld+json">
{!! json_encode([
    '@context' => 'https://schema.org',
    '@type' => 'Organization',
    'name' => \App\Support\Marca::nome(),
    'url' => \App\Support\Marca::url(),
    'logo' => asset('binary_files/logo/oficialdata-icon-512.png'),
    'description' => 'Plataforma brasileira de consultas e monitoramento contínuo para operações contábeis, jurídicas e imobiliárias.',
    'areaServed' => ['@type' => 'Country', 'name' => 'Brasil'],
    'knowsAbout' => [
        'Consultas em fontes oficiais', 'Monitoramento de CNPJ e CPF', 'Monitoramento processual',
        'Certidões', 'Due diligence', 'SPED', 'EFD ICMS/IPI', 'EFD PIS/COFINS',
        'BI fiscal', 'Reforma tributária', 'Matrícula de imóveis',
    ],
    'contactPoint' => [
        '@type' => 'ContactPoint',
        'telephone' => '+55'.\App\Support\TelefoneBr::canonico(config('support.comercial_telefone')),
        'email' => \App\Support\Marca::emailContato(),
        'contactType' => 'customer support',
        'areaServed' => 'BR',
        'availableLanguage' => 'Portuguese',
    ],
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) !!}
</script>
<script type="application/ld+json">
{!! json_encode([
    '@context' => 'https://schema.org',
    '@type' => 'WebSite',
    'name' => \App\Support\Marca::nome(),
    'url' => \App\Support\Marca::url(),
    'inLanguage' => 'pt-BR',
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) !!}
</script>
@endpush

<div class="od-home">
    <section class="od-hero" aria-labelledby="od-hero-title">
        <div class="od-hero__radar" aria-hidden="true">
            <span class="od-hero__radar-contact od-hero__radar-contact--one"></span>
            <span class="od-hero__radar-contact od-hero__radar-contact--two"></span>
            <span class="od-hero__radar-contact od-hero__radar-contact--three"></span>
            <span class="od-hero__radar-contact od-hero__radar-contact--critical"></span>
        </div>
        <div class="od-shell od-hero__grid">
            <div class="od-hero__content">
                <div class="od-hero__eyebrow">
                    <span class="od-hero__eyebrow-dot" aria-hidden="true"></span>
                    Consulta + monitoramento contínuo
                </div>

                <h1 id="od-hero-title">Consulte uma vez.<br><em>Acompanhe o que muda.</em></h1>

                <p class="od-hero__sub">
                    A OficialData reúne fontes cadastrais, fiscais, processuais e patrimoniais, organiza a rotina da carteira e transforma mudanças relevantes em alertas para sua equipe agir no momento certo.
                </p>

                <p class="od-hero__convite">Teste nossas soluções e encontre a que mais cabe para você.</p>

                <div class="od-hero__actions">
                    <a href="{{ route('signup') }}" class="od-button od-button--primary">
                        Criar conta grátis
                        <svg width="16" height="16" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M5 12h14m-5-5 5 5-5 5"/>
                        </svg>
                    </a>
                    {{-- `--outline-dark` = contorno escuro sobre fundo claro. O `--outline-light`
                         que estava aqui é branco translúcido: no hero claro ele sumia. A variante
                         clara segue em uso no bloco final da página, que continua escuro. --}}
                    <a href="#operacoes" class="od-button od-button--outline-dark">Conhecer as soluções</a>
                </div>

                <p class="od-hero__trial">
                    <svg width="15" height="15" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="m5 12 4 4L19 6"/>
                    </svg>
                    @brl($trialSaldo) de saldo por {{ $trialDias }} dias · sem cartão de crédito
                </p>

                <div class="od-hero__facts" aria-label="Resumo da plataforma">
                    <div class="od-hero__fact">
                        <strong>{{ number_format($totalFontes, 0, ',', '.') }}</strong>
                        <span>fontes mapeadas no catálogo</span>
                    </div>
                    <div class="od-hero__fact">
                        <strong class="od-hero__fact-value--text">CPF + CNPJ</strong>
                        <span>pessoas e empresas no mesmo fluxo</span>
                    </div>
                    <div class="od-hero__fact">
                        <strong class="od-hero__fact-value--text">Monitoramento</strong>
                        <span>mudanças relevantes viram alertas</span>
                    </div>
                </div>
            </div>

            <div class="od-feature-deck" data-feature-deck aria-label="Principais recursos da OficialData">
                <div class="od-feature-deck__stack">
                    <article id="od-feature-card-consulta" class="od-feature-card"
                        data-deck-card data-deck-position="active" role="tabpanel"
                        aria-labelledby="od-feature-tab-consulta" aria-hidden="false">
                        <header class="od-feature-card__header">
                            <div>
                                <span class="od-feature-card__index">01 / CONSULTA OFICIAL</span>
                                <h2>Dossiê operacional</h2>
                            </div>
                            <span class="od-feature-card__status"><i aria-hidden="true"></i> Concluído</span>
                        </header>

                        <div class="od-feature-card__subject">
                            <div>
                                <span>Alvo consultado</span>
                                <strong>Empresa demonstração</strong>
                                <small>CNPJ ••.•••.•••/0001-••</small>
                            </div>
                            <dl>
                                <div><dt>Núcleos</dt><dd>04</dd></div>
                                <div><dt>Evidências</dt><dd>08</dd></div>
                            </dl>
                        </div>

                        <section class="od-feature-card__body" aria-label="Trilha de fontes consultadas">
                            <div class="od-feature-card__section-head">
                                <span>Trilha de fontes</span>
                                <small>leitura mais recente</small>
                            </div>
                            <ol class="od-feature-card__rows">
                                <li><b>RFB</b><span><small>Receita Federal</small><strong>Cadastro regular</strong></span><em>Confirmado</em></li>
                                <li><b>CND</b><span><small>Regularidade fiscal</small><strong>Certidão válida</strong></span><em>Arquivado</em></li>
                                <li><b>TJs</b><span><small>Tribunais consultados</small><strong>Retornos organizados</strong></span><em>Preservado</em></li>
                            </ol>
                        </section>

                        <footer class="od-feature-card__footer">
                            <span>Evidência rastreável</span>
                            <strong>Origem, resultado e comprovante permanecem vinculados ao alvo.</strong>
                        </footer>
                    </article>

                    <article id="od-feature-card-monitoramento" class="od-feature-card"
                        data-deck-card data-deck-position="next" role="tabpanel"
                        aria-labelledby="od-feature-tab-monitoramento" aria-hidden="true">
                        <header class="od-feature-card__header">
                            <div>
                                <span class="od-feature-card__index">02 / MONITORAMENTO CONTÍNUO</span>
                                <h2>Mudanças que chegam à equipe</h2>
                            </div>
                            <span class="od-feature-card__status"><i aria-hidden="true"></i> Ativo</span>
                        </header>

                        <div class="od-feature-card__subject">
                            <div>
                                <span>Alvo acompanhado</span>
                                <strong>Empresa demonstração</strong>
                                <small>CNPJ ••.•••.•••/0001-••</small>
                            </div>
                            <dl>
                                <div><dt>Fontes</dt><dd>06</dd></div>
                                <div><dt>Alertas</dt><dd>01</dd></div>
                            </dl>
                        </div>

                        <section class="od-feature-card__body" aria-label="Eventos monitorados">
                            <div class="od-feature-card__section-head">
                                <span>Linha do tempo</span>
                                <small>atualização automática</small>
                            </div>
                            <ol class="od-feature-card__events">
                                <li class="is-changed"><time>agora</time><span><small>Movimentação processual</small><strong>Novo evento detectado</strong></span><em>Revisar</em></li>
                                <li><time>12 dias</time><span><small>Validade de certidão</small><strong>Renovação se aproxima</strong></span><em>Previsto</em></li>
                                <li><time>hoje</time><span><small>Situação cadastral</small><strong>Sem alteração relevante</strong></span><em>Estável</em></li>
                            </ol>
                        </section>

                        <footer class="od-feature-card__footer">
                            <span>Monitoramento contínuo</span>
                            <strong>Você não precisa consultar de novo.</strong>
                            <p>Quando uma fonte relevante muda, a OficialData atualiza a trilha e chama sua equipe.</p>
                        </footer>
                    </article>

                    <article id="od-feature-card-decisao" class="od-feature-card"
                        data-deck-card data-deck-position="back" role="tabpanel"
                        aria-labelledby="od-feature-tab-decisao" aria-hidden="true">
                        <header class="od-feature-card__header">
                            <div>
                                <span class="od-feature-card__index">03 / INTELIGÊNCIA FISCAL</span>
                                <h2>Dossiê pronto para decisão</h2>
                            </div>
                            <span class="od-feature-card__status od-feature-card__status--neutral">Contábil</span>
                        </header>

                        <div class="od-feature-card__subject od-feature-card__subject--score">
                            <div>
                                <span>Score Fiscal</span>
                                <strong>Baixo risco de regularidade</strong>
                                <small>CNPJ ativo · certidões regulares</small>
                            </div>
                            <dl>
                                <div><dt>Risco</dt><dd>18</dd></div>
                                <div><dt>Escala</dt><dd>/100</dd></div>
                            </dl>
                        </div>

                        <section class="od-feature-card__body od-feature-card__body--decision" aria-label="Sinais para decisão fiscal">
                            <div class="od-feature-card__section-head">
                                <span>Leitura da contraparte</span>
                                <small>fornecedor</small>
                            </div>
                            <dl class="od-feature-card__checks">
                                <div><dt>Situação cadastral</dt><dd>Ativa</dd></div>
                                <div><dt>Regularidade fiscal</dt><dd>Regular</dd></div>
                                <div><dt>Regime tributário</dt><dd>Simples Nacional</dd></div>
                            </dl>

                            <aside class="od-feature-card__credit-risk">
                                <span>Crédito IBS/CBS em risco</span>
                                <strong>Aproveitamento parcial estimado</strong>
                                <p>O regime do fornecedor e as entradas da EFD ajudam a estimar o crédito apropriável pelo cliente.</p>
                                <small>Estimativa de planejamento · não é apuração nem garantia de aproveitamento.</small>
                            </aside>
                        </section>

                        <footer class="od-feature-card__footer">
                            <span>Decisão assistida</span>
                            <strong>Priorize as contrapartes que exigem revisão antes do fechamento.</strong>
                        </footer>
                    </article>
                </div>

                <div class="od-feature-deck__controls">
                    <div class="od-feature-deck__tabs" role="tablist" aria-label="Selecionar recurso exibido">
                        <button id="od-feature-tab-consulta" type="button" role="tab" aria-selected="true"
                            aria-controls="od-feature-card-consulta" data-deck-trigger="0">
                            <span>01</span><strong>Consultar</strong>
                        </button>
                        <button id="od-feature-tab-monitoramento" type="button" role="tab" aria-selected="false" tabindex="-1"
                            aria-controls="od-feature-card-monitoramento" data-deck-trigger="1">
                            <span>02</span><strong>Acompanhar</strong>
                        </button>
                        <button id="od-feature-tab-decisao" type="button" role="tab" aria-selected="false" tabindex="-1"
                            aria-controls="od-feature-card-decisao" data-deck-trigger="2">
                            <span>03</span><strong>Decidir</strong>
                        </button>
                    </div>
                    <button type="button" class="od-feature-deck__pause" data-deck-pause
                        aria-pressed="false" aria-label="Pausar troca automática dos recursos">
                        <svg data-deck-pause-icon width="13" height="13" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M8 5v14M16 5v14"/>
                        </svg>
                        <strong data-deck-pause-label>Pausar</strong>
                    </button>
                </div>
            </div>
        </div>
    </section>

    {{-- Ferramenta aberta, encaixada NO hero e não lá embaixo antes do preço.

         A home promete "consulte uma vez, acompanhe o que muda" e depois pedia três telas de
         leitura antes de deixar alguém consultar qualquer coisa. Aqui a prova vem na primeira
         dobra: o cartão sobe por cima da faixa escura (margem negativa) para ler como um módulo
         do hero, não como mais uma seção de texto.

         CSS autocontido, igual header e footer: `public-site.css` passa pelo build do Vite e
         classe nova exigiria `npm run build`. --}}
    <section class="od-tool" aria-labelledby="od-tool-title">
        <div class="od-shell">
            {{-- Sem `od-reveal` de propósito: `.od-js .od-reveal` nasce com `opacity: 0` e só
                 aparece quando o observer do inicio.js marca `--visible`. Conteúdo da primeira
                 dobra não pode depender de JS para existir — com o script atrasado ou quebrado,
                 o visitante vê um bloco branco vazio onde deveria estar a busca. --}}
            <div class="od-tool__card">
                {{-- `od-tool__main` não tem regra em CSS de propósito: é a primeira coluna do grid
                     do cartão e o posicionamento automático já a resolve. A classe fica como par
                     nomeado de `od-tool__facts`, a segunda coluna. --}}
                <div class="od-tool__main">
                    <span class="od-tool__kicker">Grátis · sem cadastro · sem limite</span>
                    <h2 id="od-tool-title">Consulte qualquer CNPJ do Brasil agora.</h2>
                    <p class="od-tool__lead">
                        Cadastro, situação, CNAEs, quadro societário e regime tributário — direto dos dados
                        abertos da Receita Federal, com download em PDF, CSV ou JSON.
                    </p>

                    <form action="{{ route('consulta') }}" method="GET" class="od-tool__form">
                        <label for="od-tool-cnpj" class="sr-only">CNPJ</label>
                        <input type="text" id="od-tool-cnpj" name="cnpj" inputmode="numeric" autocomplete="off"
                               placeholder="00.000.000/0000-00" required>
                        <button type="submit" class="btn-cta">Consultar grátis</button>
                    </form>

                    <p class="od-tool__examples">
                        Exemplos:
                        <a href="{{ route('consulta.show', ['cnpj' => '00000000000191']) }}">Banco do Brasil</a> ·
                        <a href="{{ route('consulta.show', ['cnpj' => '33000167000101']) }}">Petrobras</a> ·
                        <a href="{{ route('consulta.show', ['cnpj' => '47960950000121']) }}">Magazine Luiza</a>
                    </p>
                </div>

                <ul class="od-tool__facts">
                    <li><strong>R$ 0,00</strong><span>por consulta, sem cartão e sem cadastro</span></li>
                    <li><strong>PDF · CSV · JSON</strong><span>exportação livre do dossiê</span></li>
                    {{-- Total do catálogo (mesmo número do hero, via `$totalFontes`), não o de
                         vendáveis agora: os dois convivem na home e trocar de base entre um bloco
                         e outro faz a página se contradizer a duas dobras de distância.

                         O número leva ao catálogo em vez de só se anunciar. "Vocês têm a fonte que
                         eu preciso?" é pergunta de qualificação — quem a faz não vai rolar cinco
                         seções até achar a resposta, e a seção "Catálogo aberto" continua no fim
                         porque lá ela é o par do preço.

                         Âncora, não modal: desde que a vitrine passou a viver na própria página,
                         abrir uma janela por cima seria uma SEGUNDA cópia da mesma lista na mesma
                         página — duas listas para o mesmo catálogo divergem. --}}
                    <li>
                        <strong>
                            <a href="#catalogo" class="od-tool__facts-link">{{ number_format($totalFontes, 0, ',', '.') }} fontes</a>
                        </strong>
                        <span>no catálogo, com o preço de cada uma</span>
                    </li>
                </ul>
            </div>
        </div>
    </section>

    <style>
        /* O cartão encostava na faixa "Da fonte à rotina" logo abaixo. A faixa não tem margem
           própria (`.od-source-rail__inner` só tem `padding-block: 21px`), então o respiro tem
           de sair daqui. */
        .od-tool { position: relative; z-index: 5; padding-bottom: 3.75rem; }

        /* E o inverso do outro lado: a faixa é um respiro de uma linha, mas `#operacoes` abre com
           `padding-block: clamp(76px, 8vw, 124px)` e jogava "Uma base, três operações" ~115px
           abaixo dela. Só o topo encolhe, e só depois da faixa — que existe apenas nesta página,
           então nenhuma outra `.od-section` do site muda. */
        .od-source-rail + .od-section { padding-top: clamp(40px, 4vw, 60px); }
        .od-tool__card {
            display: grid; gap: 1.75rem; grid-template-columns: 1fr;
            margin-top: -3.25rem;
            padding: 1.75rem;
            /* Borda opaca, não `rgba(148,197,255,.18)`: aquela só existia porque o cartão branco
               subia sobre o hero navy. Com o hero claro, branco sobre branco precisa de linha. */
            border: 1px solid #dce4ef;
            border-radius: 18px;
            background: #ffffff;
            box-shadow: 0 40px 80px -40px rgba(2, 8, 23, .55);
        }
        .od-tool__kicker {
            display: inline-block; border-radius: 999px; background: #eaf1fb;
            padding: .3rem .8rem; font-size: 0.875rem; font-weight: 800;
            letter-spacing: .08em; text-transform: uppercase; color: #133a73;
        }
        .od-tool__card h2 {
            margin-top: .85rem; font-size: clamp(1.35rem, 2.6vw, 1.85rem);
            font-weight: 700; line-height: 1.2; color: #0b1f3a; letter-spacing: -.02em;
        }
        .od-tool__lead { margin-top: .6rem; max-width: 38rem; font-size: .95rem; color: #374151; line-height: 1.6; }
        .od-tool__form { display: flex; flex-wrap: wrap; gap: .75rem; margin-top: 1.25rem; max-width: 34rem; }
        .od-tool__form input {
            flex: 1 1 15rem; min-height: 52px; padding: .75rem 1rem;
            font-size: 1.05rem; color: #111827;
            border: 1px solid #cbd5e1; border-radius: 10px; background: #fff;
            transition: border-color .15s ease, box-shadow .15s ease;
        }
        .od-tool__form input:focus {
            outline: none; border-color: #1e4fa0; box-shadow: 0 0 0 4px rgba(30, 79, 160, .14);
        }
        .od-tool__examples { margin-top: .85rem; font-size: 0.875rem; color: #6b7280; }
        .od-tool__examples a { color: #1e4fa0; text-decoration: underline; }
        .od-tool__facts { display: grid; gap: .75rem; align-content: start; }
        .od-tool__facts li {
            border-left: 3px solid #facc15; padding: .15rem 0 .15rem .85rem;
            list-style: none;
        }
        .od-tool__facts strong { display: block; font-size: 1rem; font-weight: 700; color: #0b1f3a; }
        .od-tool__facts span { font-size: 0.875rem; color: #6b7280; line-height: 1.45; }
        /* O número que abre o catálogo é <button> (abre modal, não navega) mas precisa ler como o
           resto da lista: mesma fonte e mesmo peso do <strong> que o embrulha, com o sublinhado
           dizendo que dá para clicar. Tailwind v4 não põe `cursor: pointer` em <button>. */
        .od-tool__facts-link {
            padding: 0; border: 0; background: none; cursor: pointer;
            font: inherit; color: #1e4fa0;
            text-decoration: underline; text-underline-offset: 3px;
            text-decoration-color: rgba(30, 79, 160, .35);
        }
        .od-tool__facts-link:hover, .od-tool__facts-link:focus-visible { text-decoration-color: currentColor; }
        /* Abaixo de 900px o deck de cartões desempilha e cai logo acima deste bloco: o
           `margin-top: -3.25rem` (que no desktop faz o cartão subir sobre o hero) passava a comer
           o espaço dos controles 01/02/03, medido em -9px, ou seja, sobrepondo. Aqui o cartão
           volta ao fluxo e ganha respiro próprio. */
        @media (max-width: 899px) {
            .od-tool__card { margin-top: 1.5rem; }
        }
        @media (min-width: 900px) {
            /* Subia 3.25rem sobre o hero. Com o hero mais baixo, esses 52px passavam por cima da
               linha de fatos e cortavam "mesmo fluxo" e "alertas". 2rem mantém a leitura de
               módulo encaixado sem comer o conteúdo de cima. */
            .od-tool__card { margin-top: -2rem; }
            .od-tool__card { grid-template-columns: minmax(0, 1.65fr) minmax(0, 1fr); padding: 2.25rem 2.5rem; align-items: center; }
            .od-tool__facts { border-left: 1px solid #e5e7eb; padding-left: 2rem; gap: 1.1rem; }
        }
        @media (prefers-reduced-motion: reduce) { .od-tool__form input { transition: none; } }
    </style>

    <div class="od-source-rail" aria-label="Tipos de dados consultados">
        <div class="od-shell od-source-rail__inner">
            <span class="od-source-rail__label">Da fonte à rotina</span>
            <div class="od-source-rail__items">
                <span class="od-source-rail__item">Dados cadastrais</span>
                <span class="od-source-rail__item">Regularidade fiscal</span>
                <span class="od-source-rail__item">Processos</span>
                <span class="od-source-rail__item">Certidões</span>
                <span class="od-source-rail__item">Patrimônio</span>
                <span class="od-source-rail__item">Documentos fiscais</span>
            </div>
        </div>
    </div>

    <section id="operacoes" class="od-section" aria-labelledby="od-operacoes-title">
        <div class="od-shell">
            <div class="od-section-head od-reveal">
                <div>
                    <span class="od-kicker">Uma base, três operações</span>
                    <h2 id="od-operacoes-title" class="od-heading od-heading--compact">A mesma informação oficial, organizada para decisões diferentes.</h2>
                </div>
                <p class="od-section-head__aside">Cada visão abre com a tela que a equipe usa todo dia. Mesma base, mesmo histórico, mesmo monitoramento.</p>
            </div>

            <div class="od-verticals">
                <article class="od-vertical-card od-reveal">
                    {{-- A captura de celular é OUTRA foto do mesmo painel, tirada no viewport de
                         430px — não o recorte da larga. Espremer a de desktop num quadro de celular
                         cortava fora o seletor e os dois últimos meses do gráfico. --}}
                    <figure class="od-vertical-card__shot">
                        <picture>
                            <source media="(max-width: 640px)" srcset="{{ asset('images/landing/painel-contador-mobile.webp') }}?v=4" width="398" height="378">
                            <img
                                src="{{ asset('images/landing/painel-contador.webp') }}?v=4"
                                width="605"
                                height="374"
                                loading="lazy"
                                decoding="async"
                                alt="Painel do contador na OficialData: gráfico de entradas e saídas da carteira nos últimos seis meses"
                            >
                        </picture>
                        <figcaption>Entradas e saídas da carteira · seis meses de escrituração</figcaption>
                    </figure>
                    <div class="od-vertical-card__body">
                        <span class="od-vertical-card__label">Contabilidade</span>
                        <h3>Da escrituração ao risco da carteira.</h3>
                        <p>SPED, notas e certidões viram uma carteira navegável. Você vê qual cliente exige ação antes de ele ligar cobrando.</p>
                        <a href="{{ route('solucoes.vertical', ['vertical' => 'contadores']) }}" class="od-link">Ver solução para contadores <svg width="14" height="14" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 12h14m-5-5 5 5-5 5"/></svg></a>
                    </div>
                </article>

                <article class="od-vertical-card od-reveal">
                    <figure class="od-vertical-card__shot">
                        <picture>
                            <source media="(max-width: 640px)" srcset="{{ asset('images/landing/painel-advogado-mobile.webp') }}?v=4" width="398" height="402">
                            <img
                                src="{{ asset('images/landing/painel-advogado.webp') }}?v=4"
                                width="605"
                                height="402"
                                loading="lazy"
                                decoding="async"
                                alt="Painel jurídico da OficialData com a agenda de prazos e audiências, cada compromisso com data, parte e número do processo"
                            >
                        </picture>
                        <figcaption>Prazos e audiências · com a parte e o processo em cada linha</figcaption>
                    </figure>
                    <div class="od-vertical-card__body">
                        <span class="od-vertical-card__label">Advocacia</span>
                        <h3>O tribunal publicou. Você já sabe.</h3>
                        <p>Acervo, prazos, audiências e cálculos no mesmo lugar — e a movimentação nova chega como alerta, não como susto.</p>
                        <a href="{{ route('solucoes.vertical', ['vertical' => 'advogados']) }}" class="od-link">Ver solução para advogados <svg width="14" height="14" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 12h14m-5-5 5 5-5 5"/></svg></a>
                    </div>
                </article>

                <article class="od-vertical-card od-reveal">
                    <figure class="od-vertical-card__shot">
                        <picture>
                            <source media="(max-width: 640px)" srcset="{{ asset('images/landing/painel-imobiliaria-mobile.webp') }}?v=4" width="398" height="402">
                            <img
                                src="{{ asset('images/landing/painel-imobiliaria.webp') }}?v=4"
                                width="605"
                                height="402"
                                loading="lazy"
                                decoding="async"
                                alt="Painel imobiliário da OficialData com as matrículas pedidas por cartório, cada uma marcada como inteiro teor ou visualização"
                            >
                        </picture>
                        <figcaption>Matrículas pedidas · inteiro teor ou visualização, com data</figcaption>
                    </figure>
                    <div class="od-vertical-card__body">
                        <span class="od-vertical-card__label">Imobiliário</span>
                        <h3>Matrícula, certidão e vendedor no mesmo dossiê.</h3>
                        <p>Due diligence de quem vende e do que é vendido, com a evidência guardada e a validade acompanhada até a assinatura.</p>
                        <a href="{{ route('solucoes.vertical', ['vertical' => 'imobiliarias']) }}" class="od-link">Ver solução para imobiliárias <svg width="14" height="14" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 12h14m-5-5 5 5-5 5"/></svg></a>
                    </div>
                </article>
            </div>

            <p class="od-shots-nota">Telas do produto em uso. Nomes, documentos e números de processo trocados por dados fictícios.</p>
        </div>
    </section>

    <section class="od-section od-workflow" aria-labelledby="od-fluxo-title">
        <div class="od-shell">
            <div class="od-section-head od-reveal">
                <div>
                    <span class="od-kicker od-kicker--light">O núcleo do produto</span>
                    <h2 id="od-fluxo-title" class="od-heading od-heading--compact od-heading--light">Consultar é o começo.<br>Continuar sabendo é o valor.</h2>
                </div>
                <p class="od-section-head__aside od-lead--light">Cada resultado entra em uma trilha de trabalho, com contexto, evidência e próximo passo.</p>
            </div>

            {{-- A etapa abre com o que ela ACEITA ou ENTREGA, não com um número de enfeite: "01" só
                 informava a ordem, que a leitura da esquerda para a direita já dava. O que o leitor
                 quer saber em cada passo é concreto — o que dá para pesquisar, quantas fontes
                 existem, o que sobra como prova, quando o alerta chega. --}}
            <div class="od-flow">
                <article class="od-flow__item od-reveal">
                    <span class="od-flow__tag">CNPJ · CPF · processo · NF-e · matrícula</span>
                    <h3>Identifique o alvo</h3>
                    <p>A consulta começa pelo objeto real da decisão — a empresa que vai fornecer, a parte do processo, o imóvel que vai ser vendido.</p>
                </article>
                <article class="od-flow__item od-reveal">
                    <span class="od-flow__tag"><strong>{{ $totalFontes }}</strong> fontes no catálogo</span>
                    <h3>Consulte as fontes</h3>
                    <p>Escolha um plano pronto ou monte a consulta fonte a fonte. O preço aparece antes de executar, e você só paga o que selecionou.</p>
                </article>
                <article class="od-flow__item od-reveal">
                    <span class="od-flow__tag">PDF da fonte · data e hora · o que falhou</span>
                    <h3>Revise a evidência</h3>
                    <p>O resultado guarda o documento original e diz de onde veio. Fonte que não respondeu aparece como falha declarada, não como ausência.</p>
                </article>
                <article class="od-flow__item od-reveal">
                    <span class="od-flow__tag">certidão a vencer · publicação nova</span>
                    <h3>Monitore o que muda</h3>
                    <p>A varredura relê as fontes na frequência do plano e avisa quando algo muda — a certidão perto de vencer, o tribunal que publicou.</p>
                </article>
            </div>
        </div>
    </section>

    <section class="od-section od-section--muted" aria-labelledby="od-capacidades-title">
        <div class="od-shell">
            <div class="od-section-head od-reveal">
                <div>
                    <span class="od-kicker">Além da consulta</span>
                    <h2 id="od-capacidades-title" class="od-heading od-heading--compact">O dado oficial entra. A operação continua dentro da plataforma.</h2>
                </div>
                <p class="od-section-head__aside">Cada resultado fica ligado ao cliente, à parte, ao processo ou ao documento que deu origem ao trabalho — com equipe, histórico e próximo passo.</p>
            </div>

            <div class="od-workspace-grid">
                <article class="od-workspace od-workspace--contador od-reveal">
                    <header class="od-workspace__header">
                        <div>
                            <span>Visão Contador</span>
                            <strong>Painel da carteira fiscal</strong>
                        </div>
                        <em><i aria-hidden="true"></i> Operação conectada</em>
                    </header>

                    <div class="od-workspace__summary" aria-label="Estrutura da operação contábil">
                        <div><span>Carteira</span><strong>Clientes + participantes</strong></div>
                        <div><span>Documentos</span><strong>EFD + XML</strong></div>
                        <div><span>Decisão</span><strong>BI + Score</strong></div>
                    </div>

                    <div class="od-workspace__body">
                        <div class="od-workspace__copy">
                            <span>Rotina contábil</span>
                            <h3>Uma carteira que pode ser filtrada, acompanhada e explicada.</h3>
                            <p>O cliente deixa de ser apenas um CNPJ consultado: reúne documentos, participantes, apurações, riscos, alertas e o histórico do trabalho realizado.</p>
                        </div>
                        <ol class="od-workspace__steps">
                            <li><i>01</i><span><strong>Importações e notas</strong><small>Acervo fiscal vinculado ao cliente</small></span></li>
                            <li><i>02</i><span><strong>Apuração e cruzamentos</strong><small>Resumo Fiscal, BI e clearance</small></span></li>
                            <li><i>03</i><span><strong>Riscos e pendências</strong><small>O que precisa da atenção da equipe</small></span></li>
                        </ol>
                    </div>

                    <footer class="od-workspace__modules" aria-label="Módulos da operação contábil">
                        <span>Dashboard</span><span>Clientes</span><span>Arquivos</span><span>Relatórios</span><span>Equipe</span>
                    </footer>
                </article>

                <article class="od-workspace od-workspace--advogado od-reveal">
                    <header class="od-workspace__header">
                        <div>
                            <span>Visão Advogado</span>
                            <strong>Painel do contencioso</strong>
                        </div>
                        <em><i aria-hidden="true"></i> Acompanhamento ativo</em>
                    </header>

                    <div class="od-workspace__summary" aria-label="Estrutura da operação jurídica">
                        <div><span>Acervo</span><strong>Processos por cliente</strong></div>
                        <div><span>Agenda</span><strong>Prazos + audiências</strong></div>
                        <div><span>Decisão</span><strong>Cálculos + bens</strong></div>
                    </div>

                    <div class="od-workspace__body">
                        <div class="od-workspace__copy">
                            <span>Rotina jurídica</span>
                            <h3>O caso continua organizado depois que a busca termina.</h3>
                            <p>Clientes, partes, processos, movimentações, compromissos, cálculos e evidências permanecem no mesmo contexto para a equipe saber onde agir.</p>
                        </div>
                        <ol class="od-workspace__steps">
                            <li><i>01</i><span><strong>Movimentações relevantes</strong><small>Linha do tempo preservada</small></span></li>
                            <li><i>02</i><span><strong>Prazos e audiências</strong><small>Compromissos reunidos na agenda</small></span></li>
                            <li><i>03</i><span><strong>Cálculos e evidências</strong><small>Memória, relatório e histórico</small></span></li>
                        </ol>
                    </div>

                    <footer class="od-workspace__modules" aria-label="Módulos da operação jurídica">
                        <span>Dashboard</span><span>Clientes</span><span>Processos</span><span>Agenda</span><span>Equipe</span>
                    </footer>
                </article>
            </div>

            <div class="od-cap-grid">
                <article id="consulta-e-evidencia" class="od-cap od-cap--core od-reveal">
                    <div class="od-cap__copy">
                        <span class="od-cap__index">Consulta e evidência</span>
                        <h3>Uma busca, várias dimensões do risco.</h3>
                        <p>Combine dados cadastrais, regularidade, processos, sanções, certidões e patrimônio. O resultado preserva a origem e deixa claro o que foi localizado, o que não foi e o que exige revisão humana.</p>
                        <div class="od-cap__chips" aria-label="Exemplos de fontes e informações">
                            <span class="od-cap__chip">CPF e CNPJ</span>
                            <span class="od-cap__chip">Certidões</span>
                            <span class="od-cap__chip">Tribunais</span>
                            <span class="od-cap__chip">Patrimônio</span>
                        </div>
                    </div>

                    {{-- Cada achado nasce no respectivo ponto do radar e entra como um balão
                         compacto neste espaço. Os dois permanecem listados antes do reset. --}}
                    <div class="od-target-alerts" aria-hidden="true">
                        <div class="od-target-alert od-target-alert--attention">
                            <i>01</i>
                            <span><strong>Atenção</strong><small>Certidão fora da validade</small></span>
                            <em>Revisar</em>
                        </div>
                        <div class="od-target-alert od-target-alert--critical">
                            <i>02</i>
                            <span><strong>Risco crítico</strong><small>Movimentação processual recente</small></span>
                            <em>Prioridade</em>
                        </div>
                    </div>

                    <div class="od-target-scan" aria-hidden="true">
                        <div class="od-target-scan__radar-wrap">
                            <div class="od-target-scan__label"><i></i> Varredura de alvos</div>
                            <div class="od-target-scan__radar">
                                <span class="od-target-scan__sweep"></span>
                                <i class="od-target-scan__contact od-target-scan__contact--one"></i>
                                <i class="od-target-scan__contact od-target-scan__contact--two"></i>
                                <i class="od-target-scan__contact od-target-scan__contact--three"></i>
                                <i class="od-target-scan__contact od-target-scan__contact--four"></i>
                                <i class="od-target-scan__contact od-target-scan__contact--five"></i>
                                <i class="od-target-scan__contact od-target-scan__contact--attention"></i>
                                <i class="od-target-scan__contact od-target-scan__contact--critical"></i>
                            </div>
                            <div class="od-target-scan__counts"><span><i></i>5 regulares</span><span><i></i>2 alertas</span></div>
                        </div>
                    </div>
                </article>

                <article class="od-cap od-cap--monitor od-reveal">
                    <span class="od-cap__index">Monitoramento</span>
                    <h3>A informação volta quando importa.</h3>
                    <p>O que precisa de acompanhamento ganha histórico e alerta — para a equipe não depender de planilha, lembrete manual ou uma nova peregrinação por portais.</p>
                    <div class="od-monitor-list" aria-hidden="true">
                        <div class="od-monitor-event"><i class="od-monitor-event__dot"></i><span><strong>Movimentação processual</strong><span>Evento novo detectado</span></span><time>agora</time></div>
                        <div class="od-monitor-event"><i class="od-monitor-event__dot"></i><span><strong>Validade de certidão</strong><span>Janela de renovação próxima</span></span><time>12 dias</time></div>
                        <div class="od-monitor-event"><i class="od-monitor-event__dot"></i><span><strong>Situação cadastral</strong><span>Histórico sem mudança</span></span><time>hoje</time></div>
                    </div>
                </article>

                <article class="od-cap od-cap--third od-reveal">
                    <span class="od-cap__index">Carteira e contexto</span>
                    <h3>Cada dado sabe a qual trabalho pertence.</h3>
                    <p>Clientes, participantes, partes, processos e documentos preservam seus vínculos para a equipe navegar da visão geral até a evidência que originou o achado.</p>
                </article>

                <article class="od-cap od-cap--third od-reveal">
                    <span class="od-cap__index">Equipe e controle</span>
                    <h3>Cada pessoa vê e faz o que precisa.</h3>
                    <p>Conta compartilhada, assentos, convites, papéis e permissões por módulo mantêm a operação conjunta sem compartilhar credenciais nem abrir acesso além do necessário.</p>
                </article>

                <article class="od-cap od-cap--third od-reveal">
                    <span class="od-cap__index">Arquivos e relatórios</span>
                    <h3>A evidência permanece pronta para circular.</h3>
                    <p>Uploads privados, comprovantes preservados, histórico e exportações em PDF, planilha ou CSV dão continuidade ao trabalho sem depender de pastas e controles paralelos.</p>
                </article>
            </div>
        </div>
    </section>

    <section id="catalogo" class="od-section" aria-labelledby="od-evidencia-title">
        <div class="od-shell">
            <div class="od-section-head od-reveal">
                <div>
                    <span class="od-kicker">Catálogo aberto</span>
                    <h2 id="od-evidencia-title" class="od-heading od-heading--compact">Você vê a fonte e o preço antes de criar conta.</h2>
                </div>
                {{-- O título dizia "a fonte, o ESTADO e o preço", e o estado é justamente o que a
                     vitrine pública não mostra: `catalogoPublico()` traz o catálogo inteiro sem
                     marcar disponibilidade, porque quem ainda decide se cria conta não tem o que
                     fazer com uma indisponibilidade que muda sozinha. Prometer o selo aqui e não
                     entregá-lo era a promessa quebrada mais barata da página. --}}
                <p class="od-section-head__aside">São {{ number_format($totalFontes, 0, ',', '.') }} consultas no catálogo, cada uma com órgão de origem declarado e custo por alvo em reais — sem conversão em “créditos” e sem criar conta para descobrir o preço.</p>
            </div>

            {{-- Aqui estava uma CAPTURA do catálogo, e depois seis cartões com um botão que abria
                 o resto num modal. Print de preço envelhece calado — o valor muda em `fonte_precos`
                 e a imagem segue anunciando o antigo. E seis cartões faziam a página parecer ter
                 seis fontes: o catálogo inteiro já estava no HTML por causa do modal, então
                 escondê-lo atrás de um clique custava a mesma coisa e mostrava menos.

                 Agora o catálogo INTEIRO está aqui, com busca e filtro, cortado em
                 {{ $catalogoDestaques }} cartões até o visitante pedir o resto. A ordem não é a do
                 config: `catalogoComDestaques()` põe na frente as fontes que explicam o produto a
                 quem chega — a grátis primeiro, depois órgão reconhecível e dor concreta, com as
                 três verticais representadas. --}}
            @include('landing_page.partials.catalogo-vitrine', [
                'id' => 'catalogo-home',
                'fontes' => $catalogoFontes,
                'totalPj' => $catalogoFontesPj,
                'totalPf' => $catalogoFontesPf,
                'limite' => $catalogoDestaques,
                'limiteEstreito' => 6,
            ])

            <ul class="od-proof-points od-reveal">
                <li>
                    <strong>Disponibilidade real, dentro da conta</strong>
                    <span>Origem fora do ar aparece pausada na hora de consultar e não vira chamada cobrada. O catálogo aqui é a cobertura; o estado de cada fonte é dito antes de executar.</span>
                </li>
                <li>
                    <strong>Preço antes do clique</strong>
                    <span>Cada consulta mostra o valor por alvo antes de executar, e o total do pedido antes da confirmação.</span>
                </li>
                <li>
                    <strong>Evidência que fica</strong>
                    <span>Resultado, comprovante e histórico permanecem vinculados ao cliente, ao processo ou ao imóvel que gerou a decisão.</span>
                </li>
            </ul>
        </div>
    </section>

    <section class="od-section od-pricing" aria-labelledby="od-precos-title">
        <div class="od-shell">
            <div class="od-section-head od-reveal">
                <div>
                    <span class="od-kicker">Preço sem armadilha</span>
                    <h2 id="od-precos-title" class="od-heading od-heading--compact">Comece grátis. Pague pela estrutura e pelo uso que fizer sentido.</h2>
                </div>
                <p class="od-section-head__aside">Assinatura e consumo têm funções diferentes. A página de preços mostra cada uma sem misturar mensalidade com custo de fonte oficial.</p>
            </div>

            {{-- Os três cards fecham com PREÇO, não com adjetivo: numa seção chamada "preço sem
                 armadilha", "planos mensais transparentes" era exatamente a frase que uma página
                 com armadilha também escreveria. E o "01 ·", "02 ·", "03 ·" saiu junto — não é uma
                 sequência a cumprir, são as três formas de pagar, e quem chega já usando saldo não
                 passou por etapa nenhuma. --}}
            <div class="od-pricing-grid">
                <article class="od-price-step od-reveal">
                    <span class="od-price-step__number">Experimente</span>
                    <h3>Conta gratuita</h3>
                    <p>Entre sem cartão e receba saldo de boas-vindas com os benefícios do Corporativo durante o trial.</p>
                    <strong>@brl($trialSaldo) por {{ $trialDias }} dias</strong>
                </article>
                <article class="od-price-step od-price-step--accent od-reveal">
                    <span class="od-price-step__number">Estruture</span>
                    <h3>Assinatura</h3>
                    <p>Escolha o plano de estrutura, equipe, armazenamento e capacidades recorrentes adequado à sua operação.</p>
                    <strong>
                        @if($planoDeEntradaMensal)
                            A partir de @brl($planoDeEntradaMensal)/mês
                        @else
                            Planos mensais, sem fidelidade
                        @endif
                    </strong>
                </article>
                <article class="od-price-step od-reveal">
                    <span class="od-price-step__number">Consulte</span>
                    <h3>Saldo em reais</h3>
                    <p>Consultas a fontes externas consomem saldo conforme o produto ou a fonte selecionada. Sem conversão em “créditos”.</p>
                    <strong>
                        @if($consultaMaisBarata)
                            Consulta a partir de @brl($consultaMaisBarata), vista antes de executar
                        @else
                            Você vê o custo antes de executar
                        @endif
                    </strong>
                </article>
            </div>

            <div class="od-pricing__actions od-reveal">
                <a href="{{ route('signup') }}" class="od-button od-button--primary">Criar conta grátis</a>
                <a href="{{ route('precos') }}" class="od-button od-button--outline-dark">Entender todos os preços</a>
            </div>
        </div>
    </section>

    <section class="od-section" aria-labelledby="od-faq-title">
        <div class="od-shell od-faq-grid">
            <div class="od-reveal">
                <span class="od-kicker">Antes de começar</span>
                <h2 id="od-faq-title" class="od-heading od-heading--compact">Perguntas diretas, respostas sem letra miúda.</h2>
                <p class="od-lead">Quer aprofundar em preços, segurança ou funcionamento? A central de dúvidas cobre o restante.</p>
                <a href="{{ route('duvidas') }}" class="od-link" style="margin-top: 24px;">Ver todas as dúvidas <svg width="14" height="14" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 12h14m-5-5 5 5-5 5"/></svg></a>
            </div>

            <div class="od-faq-list od-reveal">
                <details class="od-faq-item" open>
                    <summary>O que eu consigo testar sem pagar?</summary>
                    <p>A conta começa com @brl($trialSaldo) de saldo por {{ $trialDias }} dias, sem cartão. Esse valor permite conhecer consultas e recursos elegíveis com dados reais da sua operação; cada chamada externa mostra seu custo.</p>
                </details>
                <details class="od-faq-item">
                    <summary>A OficialData serve só para contadores?</summary>
                    <p>Não. A plataforma possui visões próprias para contabilidade, advocacia e imobiliárias. Todas compartilham o mesmo núcleo de consulta, histórico, documentos e monitoramento, mas cada uma organiza o trabalho de acordo com sua rotina.</p>
                </details>
                <details class="od-faq-item">
                    <summary>A OficialData é apenas uma plataforma de consultas?</summary>
                    <p>Não. A consulta alimenta uma operação contínua: carteira de clientes, processos, documentos, prazos, cálculos, arquivos, relatórios, equipe e permissões permanecem conectados no mesmo ambiente. O painel muda conforme a atuação contábil, jurídica ou imobiliária.</p>
                </details>
                <details class="od-faq-item">
                    <summary>As fontes ficam disponíveis o tempo todo?</summary>
                    <p>A disponibilidade depende também dos portais e provedores de origem. A OficialData publica no catálogo o estado de cada fonte e evita vender uma consulta quando a origem está pausada ou indisponível.</p>
                </details>
                <details class="od-faq-item">
                    <summary>O resultado substitui a análise profissional?</summary>
                    <p>Não. A plataforma reúne evidências, organiza retornos e sinaliza mudanças. Decisões contábeis, jurídicas e imobiliárias continuam exigindo a análise responsável do profissional e, quando aplicável, revisão humana do documento oficial.</p>
                </details>
            </div>
        </div>
    </section>

    <section class="od-final" aria-labelledby="od-final-title">
        <div class="od-shell">
            <div class="od-final__panel od-reveal">
                <div class="od-final__content">
                    <h2 id="od-final-title">Comece por uma consulta. Continue com a informação sob controle.</h2>
                    <p>Crie sua conta, escolha a visão da sua operação e use @brl($trialSaldo) de saldo por {{ $trialDias }} dias. Sem cartão de crédito.</p>
                    <div class="od-final__actions">
                        <a href="{{ route('signup') }}" class="od-button od-button--primary">Criar conta grátis</a>
                        <a href="{{ route('agendar') }}" class="od-button od-button--outline-light">Falar com especialista</a>
                    </div>
                </div>
            </div>
        </div>
    </section>
</div>
