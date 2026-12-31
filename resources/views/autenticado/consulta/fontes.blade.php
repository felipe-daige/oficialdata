<link rel="stylesheet" href="/css/acesso-restrito.css?v={{ filemtime(public_path('css/acesso-restrito.css')) }}">
<script src="/js/estudio-navegacao.js?v={{ filemtime(public_path('js/estudio-navegacao.js')) }}"></script>
<link rel="stylesheet" href="/css/consulta-cnd-ufs.css?v={{ filemtime(public_path('css/consulta-cnd-ufs.css')) }}">
<script type="application/json" id="cnd-estados-marcas">@json(collect(\App\Support\Uf::NOMES)->map(fn ($nome, $uf) => ['nome' => $nome] + (\App\Support\Consultas\MarcaCnd::para('cnd_estadual', ['uf' => $uf]) ?? [])))</script>
{{-- Chaves que abrem o seletor "em quais estados?". Vem do BACKEND (`CndEstadualMultiUf::CHAVES`),
     que é quem fatia o lote por UF — repetir a lista no JS já custou o seletor da CND própria, que
     nasceu com card e sem como escolher o estado. --}}
<script type="application/json" id="cnd-multiuf-chaves">@json(\App\Services\Consultas\CndEstadualMultiUf::CHAVES)</script>
{{-- Catálogo compartilhado. Piloto por alvo: Alvos → Fontes, consulta avulsa,
     dados e preço na mesma página. O fluxo tradicional mantém suas três etapas.
     /app/monitoramento/contratar reutiliza a view e o motor com frequência própria.
     docs/produtos/consulta-cnpj/fluxo-por-alvo.md
     docs/produtos/consulta-cnpj/monitoramento-continuo/README.md --}}
@php
    $fluxoPorAlvo = $fluxoPorAlvo ?? false;
    $modoMonitoramento = $modoMonitoramento ?? false;
@endphp
@unless($fluxoPorAlvo)
    <link rel="stylesheet" href="/css/consulta-fontes-alvos.css?v={{ filemtime(public_path('css/consulta-fontes-alvos.css')) }}">
@endunless
<div class="bg-gray-100 min-h-screen flex flex-col" id="consulta-fontes-container" data-etapa="1"
     data-fluxo-alvos="{{ $fluxoPorAlvo ? '1' : '0' }}"
     data-modo-monitoramento="{{ $modoMonitoramento ? '1' : '0' }}"
     data-precos-previa-uf='@json($precosPreviaPorUf ?? [], JSON_FORCE_OBJECT)'
     @if($fluxoPorAlvo)
     data-confirmar-valor="{{ (float) config('consulta_alvo.confirmacao.valor_minimo', 50) }}"
     data-confirmar-fracao-saldo="{{ (float) config('consulta_alvo.confirmacao.fracao_saldo', 0.5) }}"
     data-confirmar-execucoes="{{ (int) config('consulta_alvo.confirmacao.execucoes_minimas', 20) }}"
     @endif
     data-rascunho-chave="consulta-alvos:{{ auth()->id() }}:{{ app()->bound(\App\Support\AccountContext::class) ? app(\App\Support\AccountContext::class)->actor()->id : auth()->id() }}"
     data-freq-min="{{ (int) ($freqMinDias ?? 1) }}"
     data-max-fontes="{{ \App\Http\Controllers\Dashboard\ConsultaController::MAX_FONTES_POR_CONSULTA }}"
     data-ja-monitorados='@json($jaMonitorados ?? [])'
     data-ja-monitorados-plano='@json($jaMonitoradosPorPlano ?? [])'
     @if(!empty($prefill)) data-prefill='@json($prefill)' @endif>
    {{-- Sem teto de largura (12/11/2026, pedido do Felipe): o shell usa a tela toda e os cards
         crescem junto, porque a grade mantém o número de colunas. O teto de 1440 px (2026-10-14,
         para casar com o lote) deixava faixas vazias dos dois lados em monitor largo. --}}
    <div class="mx-auto w-full flex flex-1 flex-col px-3 pt-3 pb-4 sm:px-6 sm:pt-8 lg:px-8" data-fontes-shell>
        @if(!$modoMonitoramento && !$fluxoPorAlvo)
            <x-planos.regras-consultas :compacto="true" class="mb-3" />
        @endif
        {{-- Header. No piloto por alvo, o topo (trilha + Suas consultas) é o
             partial comum às duas etapas, incluído logo abaixo no lugar da trilha. --}}
        @if(!$fluxoPorAlvo)
        <div class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between mb-3">
                <div class="min-w-0">
                    <h1 class="text-xl sm:text-2xl font-bold text-gray-900">{{ $modoMonitoramento ? 'Novo monitoramento' : 'Nova Consulta' }}</h1>
                    <p class="text-sm text-gray-500 mt-0.5">{{ $modoMonitoramento ? 'Escolha as fontes, os alvos e a frequência para acompanhar mudanças.' : 'Monte a consulta por CPF ou CNPJ escolhendo exatamente as fontes necessárias. Cadastro básico grátis vale apenas para CNPJ.' }}</p>
                </div>
            <div class="flex w-full items-center gap-2 sm:w-auto sm:flex-shrink-0">
                <a href="/app/consulta/historico" class="inline-flex flex-1 items-center justify-center gap-1.5 rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm font-medium text-gray-700 transition hover:bg-gray-50 sm:flex-none sm:px-4 sm:text-sm" data-link>
                    <svg class="w-4 h-4 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                    <span>Histórico</span>
                </a>
                <div class="inline-flex flex-1 items-center justify-center gap-2 rounded-lg border border-gray-200 bg-white px-3 py-2 text-sm sm:flex-none sm:px-4 sm:text-sm">
                    <svg class="h-4 w-4 flex-shrink-0 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M3 10h18M7 15h.01M3 7a2 2 0 012-2h14a2 2 0 012 2v10a2 2 0 01-2 2H5a2 2 0 01-2-2V7z"></path></svg>
                    <span class="text-gray-500">Saldo</span>
                    <strong class="text-gray-900 font-mono">{{ \App\Support\Dinheiro::brl($saldoReais) }}</strong>
                </div>
            </div>
        </div>
        @endif

        {{-- ================= LAYOUT: coluna única =================
             A trilha já morou numa faixa horizontal do topo e depois numa coluna lateral à direita.
             Os dois desenhos partiam o mesmo assunto em dois lugares: a barra de progresso dizia
             "Etapa 1 de 3" num cartão e os três passos viviam noutro, do lado, com o resumo de
             cada um ("Nenhuma escolhida", "Nenhum alvo") longe da barra que mede exatamente esse
             avanço. Agora é um bloco só — barra e passos no mesmo cartão, acima do formulário.

             O que a lateral dava e este arranjo não dá é navegação sempre à vista durante a
             rolagem. Quem cobre isso é a `#etapas-barra`, que é `sticky bottom-0` e carrega
             Voltar/Continuar — a navegação continua alcançável sem rolar de volta ao topo.

             O passo é ESTADO DO DOM (`data-etapa` no container), nunca rota: a seleção inteira vive
             em memória (checkboxes marcados + o mapa `alvos` do JS), e trocar de URL a jogaria
             fora. Voltar é sempre livre; avançar passa pelo mesmo gate que já travava o Executar. --}}
        <div class="flex min-w-0 flex-1 flex-col">

        {{-- Cartão de progresso + trilha. O cartão responde "onde estou" (título, "Etapa N de 3",
             barra e a linha de ajuda) e os passos respondem "o que já escolhi" e levam o clique.
             Some na etapa 3 não — a barra cheia é o fecho da leitura.

             O markup é o partial compartilhado com `/app/monitoramento`: a trilha das duas telas é
             a mesma peça, e enquanto era markup local aqui, a de lá foi ficando para trás (perdeu
             "Etapa N de 3", a cor do rótulo e o resumo que some vazio). --}}
        @if($fluxoPorAlvo)
            @include('autenticado.consulta.partials._topo-consulta-alvo', ['etapaAtual' => 2])
        @else
        @include('autenticado.consulta.partials._trilha-etapas', [
            'prefixo' => 'etapa',
            'etapas' => $fluxoPorAlvo ? [1 => 'Alvos', 2 => 'Consultas', 3 => 'Revisão'] : [1 => 'Consultas', 2 => 'Alvos e dados', 3 => 'Revisão e frequência'],
            'curtos' => $fluxoPorAlvo ? [] : [2 => 'Alvos', 3 => 'Revisão'],
            'ajuda' => 'Escolha as consultas que vão rodar.',
            'aria' => 'Etapas da consulta',
            'classe' => 'mb-3',
        ])
        @endif


        {{-- ======================= ETAPA 1 — CATÁLOGO ======================= --}}
        {{-- A grade vive num partial porque o monitoramento (`/app/monitoramento`) mostra a MESMA
             lista. Enquanto ela era markup local desta tela, cada fonte nova só entrava aqui e o
             monitoramento ficava para trás. --}}
        @if($fluxoPorAlvo)
            <div class="cfa-topo-catalogo">
            <header class="cfa-titulo"><h1>Escolha as fontes</h1></header>
            <section class="cfa-contexto" data-etapa-painel="1" aria-label="Alvos desta consulta">
                <details id="cfa-alvos-detalhes" class="cfa-alvos-detalhes">
                    <summary title="Ver detalhes dos alvos desta consulta"><span class="cfa-alvo-marca" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><circle cx="12" cy="8" r="4"/><path d="M5 21v-2a7 7 0 0 1 14 0v2"/></svg></span><strong id="cfa-alvos-contagem">Quem será consultado</strong><svg width="16" height="16" class="cfa-alvos-seta" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg></summary>
                    <p id="cfa-alvos-resumo"></p><ul id="cfa-alvos-chips" class="cfa-alvos-chips" hidden></ul>
                </details>
                {{-- Quem e, ao lado, o quê (23/11/2026, pedido do Felipe): as marcas das fontes já
                     escolhidas ficam coladas no nome do alvo, para bater o olho na consulta inteira
                     sem abrir a lista. O clique abre o mesmo painel do "Selecionados" da barra.
                     Pintado por `renderFontesNoContexto` em `consulta-fontes.js`. --}}
                <button type="button" class="cfa-alvo-fontes" id="cfa-alvo-fontes" disabled aria-controls="cfa-relacao" aria-expanded="false">
                    <span class="cfa-alvo-fontes-logos" aria-hidden="true"></span>
                    <span class="cfa-alvo-fontes-texto">Nenhuma fonte escolhida</span>
                </button>
                <button type="button" class="cfa-voltar-alvos" id="cfa-editar-alvos" aria-label="Editar alvos">
                    <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="m16 4 4 4M4 20l4-1L20 7a2.8 2.8 0 0 0-4-4L4 15v5Z"/></svg>
                    <span>Editar</span>
                </button>
            </section>
            </div>
            <div class="cfa-layout cfa-sem-fontes" data-etapa-painel="1">
                <div class="cfa-catalogo">
                    @include('autenticado.consulta.partials._catalogo-fontes')
                </div>
                <aside class="cfa-relacao" id="cfa-relacao" aria-label="Fontes selecionadas">
                    <div id="cfa-vazio" class="cfa-vazio">
                        <strong>Sua consulta começa aqui</strong>
                        <p>Selecione uma fonte no catálogo para montar a consulta dos alvos escolhidos.</p>
                        <span>Você confere o valor antes de consultar.</span>
                    </div>
                    <details id="cfa-detalhes" hidden>
                        <summary class="cfa-cabecalho">
                            <span><strong id="cfa-contagem">0</strong> <span id="cfa-contagem-label">fontes selecionadas</span></span>
                            <span class="cfa-ver-lista">Ver lista</span><span class="cfa-ocultar-lista">Ocultar</span>
                        </summary>
                        <div id="cfa-lista"></div>
                        <p class="cfa-rodape">{{ $modoMonitoramento ? 'O valor por ciclo aparece antes de contratar. A cobrança só ocorre ao clicar em Contratar monitoramento.' : 'O valor total aparece antes de consultar. A cobrança só ocorre ao clicar em Consultar agora.' }}</p>
                    </details>
                </aside>
            </div>
        @else
            @include('autenticado.consulta.partials._catalogo-fontes')
        @endif


        {{-- ======================= ETAPA 2 — ALVOS E DADOS ======================= --}}
        <section id="etapa-alvos" data-etapa-painel="2" class="space-y-4 sm:space-y-6" style="display:none">

            {{-- Declaração de finalidade (LGPD art. 11) — ABRE a etapa. Estava no rodapé, embaixo da
                 lista de alvos: é o gate que trava o executar, e quem rolava até o botão já tinha
                 passado por cima dele. Cartão vermelho inteiro (antes só a faixa era tingida, o
                 corpo era branco e o card sumia entre os outros) e corpo curto: a finalidade que a
                 pessoa escreve cabe em uma linha, não em um parágrafo.
                 Conteúdo dinâmico (chips das consultas sensíveis) é do `sincronizarBlocoSensivel` em
                 `public/js/consulta-fontes.js`, por id. Contador e atalhos do motivo são a peça global
                 de todo campo de motivo (`public/js/finalidade-contador.js`, 15/12/2026). --}}
            @if($fluxoPorAlvo)
            <section id="fontes-sensivel-bloco" class="hidden cfa-finalidade" aria-labelledby="cfa-finalidade-label">
                <label id="cfa-finalidade-label" for="fontes-sensivel-finalidade">Motivo da consulta <span aria-hidden="true">*</span></label>
                <p id="cfa-finalidade-ajuda">Descreva para que você precisa destes dados.</p>
                <textarea id="fontes-sensivel-finalidade" rows="2" maxlength="2000"
                          data-minimo="{{ (int) config('advocacia.sensivel.finalidade_min', 10) }}"
                          aria-required="true" aria-describedby="cfa-finalidade-ajuda"
                          placeholder="Escreva ou use um atalho abaixo"></textarea>
                <details class="cfa-finalidade-detalhes">
                    <summary>Por que preciso informar?</summary>
                    <p>As consultas abaixo exigem uma finalidade para o uso de dados pessoais sensíveis:</p>
                    <p id="fontes-sensivel-fontes"></p>
                    <p>LGPD art. 11 · {{ config('advocacia.sensivel.base_legal') }}. A declaração fica registrada por {{ (int) config('advocacia.sensivel.retencao_dias', 180) }} dias.</p>
                </details>
            </section>
            @else
            <div id="fontes-sensivel-bloco" class="hidden overflow-hidden rounded border" style="border-color:var(--ui-tint-red-border);background-color:var(--ui-tint-red-bg);">
                <div class="flex items-start gap-2 px-3 py-2" style="background-color:var(--ui-tint-red-bg);border-bottom:1px solid var(--ui-tint-red-border);">
                    <svg class="mt-0.5 h-4 w-4 flex-shrink-0" fill="none" stroke="#b91c1c" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 3l7 3v6c0 4.4-3 8.2-7 9-4-.8-7-4.6-7-9V6l7-3z"/>
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v3.5M12 16h.01"/>
                    </svg>
                    <div class="min-w-0">
                        <p class="text-sm font-bold" style="color:var(--ui-tint-red-text);">Dado pessoal sensível · LGPD art. 11</p>
                        <p class="mt-0.5 text-sm leading-snug" style="color:var(--ui-tint-red-text);">Declare por que precisa deste dado de terceiro. Sem a declaração a consulta não executa, e ela fica na trilha de auditoria.</p>
                    </div>
                </div>

                <div class="space-y-1.5 px-3 py-2">
                    {{-- Rótulo e chips na MESMA linha: em duas linhas o cartão ganhava altura sem
                         ganhar informação. Os chips vêm do `data-nome` dos checkboxes marcados —
                         sem eles a pessoa via a exigência sem saber qual consulta a disparou. --}}
                    <div class="flex flex-wrap items-center gap-x-2 gap-y-1">
                        <p class="text-sm font-semibold" style="color:var(--ui-tint-red-text);">Sensíveis nesta seleção</p>
                        <div id="fontes-sensivel-fontes" class="flex flex-wrap gap-1"></div>
                    </div>

                    <div>
                        <label for="fontes-sensivel-finalidade" class="mb-0.5 block text-sm font-semibold" style="color:var(--ui-tint-red-text);">Motivo da consulta</label>
                        {{-- Uma linha de altura: a finalidade real é uma frase ("diligência da parte
                             contrária no processo X"), e a caixa de duas linhas ocupava o dobro sem
                             nunca ser preenchida. Cresce por rolagem se alguém escrever mais. --}}
                        <textarea id="fontes-sensivel-finalidade" rows="1" maxlength="2000"
                                  data-minimo="{{ (int) config('advocacia.sensivel.finalidade_min', 10) }}"
                                  placeholder="Escreva ou use um atalho abaixo"
                                  class="fontes-textarea-lgpd w-full rounded border px-2 py-1.5 text-sm" style="border-color:var(--ui-tint-red-border);background-color:var(--ui-surface);"></textarea>
                        {{-- Contador e atalhos: a peça global do campo de motivo (`finalidade-contador.js`). --}}
                    </div>

                    <p class="text-sm leading-snug" style="color:var(--ui-tint-purple-text);border-top:1px dashed var(--ui-tint-red-border);padding-top:0.375rem;">
                        <strong class="font-semibold" style="color:var(--ui-tint-red-text);">Base legal:</strong> {{ config('advocacia.sensivel.base_legal') }}
                        Guardada por {{ (int) config('advocacia.sensivel.retencao_dias', 180) }} dias na trilha de auditoria, com quem consultou, quando e contra qual documento.
                    </p>
                </div>
            </div>
            @endif

            {{-- Espelho da etapa 1: o que foi escolhido continua visível enquanto o usuário decide
                 CONTRA QUEM rodar — sem isso ele volta à etapa 1 só para conferir, e volta perdido.

                 Era um CARTÃO (cabeçalho cinza + corpo branco + estado vazio ilustrado): ~150px
                 de altura para repetir o que a etapa anterior já disse, empurrando a lista de
                 alvos — o único lugar da etapa onde se decide algo — para fora da primeira tela.
                 Agora é uma FAIXA de uma linha: contagem, preço, os chips e o Editar. O estado
                 vazio virou uma frase na mesma faixa (com seleção vazia a etapa nem abre). --}}
            {{-- `id`: é ELA o destino da rolagem automática ao entrar na etapa (não o card de
                 alvos), porque é a faixa que responde "com o que estou entrando aqui" e, sendo de
                 uma linha só, a lista já entra na tela logo abaixo. --}}
            <div id="faixa-escolhidas" class="flex flex-wrap items-center gap-x-3 gap-y-1.5 rounded border border-gray-200 bg-white px-3 py-2">
                <div class="flex flex-shrink-0 items-baseline gap-1.5">
                    <span class="text-base font-semibold text-gray-900">Escolhidas</span>
                    <strong id="etapa2-contagem" class="text-sm font-semibold text-gray-900">0</strong>
                    <span class="text-sm text-gray-500">·</span>
                    <span id="etapa2-preco" class="font-mono text-sm text-gray-600">R$ 0,00</span>
                    <span id="etapa2-preco-sufixo" class="text-sm text-gray-500">por alvo</span>
                </div>
                {{-- `hidden flex`: sem a classe `flex` o container é `block` e cada chip (que não
                     quebra palavra) cai numa linha própria — cinco consultas viravam cinco linhas.
                     A ordem importa: `hidden` vence `flex` no CSS buildado, e o JS tira `hidden`. --}}
                <div id="consultas-selecao-chips" class="hidden flex min-w-0 flex-1 flex-wrap items-center gap-1"></div>
                <span id="consultas-selecao-vazia" class="min-w-0 flex-1 text-sm text-gray-500">Nenhuma consulta escolhida, volte ao catálogo.</span>
                <button type="button" class="ir-etapa inline-flex flex-shrink-0 items-center gap-1 rounded px-2 py-1 text-sm font-medium text-gray-500 transition hover:bg-gray-100 hover:text-gray-900" data-ir-etapa="1">
                    <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"></path></svg>
                    Editar
                </button>
            </div>

            {{-- Consulta que saiu da seleção sozinha (nenhum alvo escolhido aceita o tipo de
                 documento dela). O sumiço já existia; o que faltava era dizer que aconteceu.
                 Texto por `atualizarCompatibilidade` em `public/js/consulta-fontes.js`. --}}
            <p id="fontes-removidas-aviso" class="hidden rounded border px-3 py-2 text-sm leading-snug"
               style="background-color:var(--ui-tint-amber-bg);border-color:var(--ui-tint-red-border);color:var(--ui-tint-amber-text)"></p>


                {{-- Card alvos. `id` é âncora de rolagem: entrar na etapa 2 desce direto para cá
                     (`irParaEtapa`), porque a lista é a única coisa que se decide neste passo. --}}
                <div id="card-alvos" class="bg-white rounded border border-gray-300 overflow-hidden">
                    <div class="bg-gray-50 px-4 py-2.5 border-b border-gray-200 flex items-center justify-between gap-2">
                        <div class="flex items-center gap-2.5 min-w-0">
                            {{-- O número do passo saiu daqui: quem numera as etapas agora é a trilha
                                 no topo, e dois "2" na mesma tela competiam. --}}
                            <div class="min-w-0">
                                <h2 class="text-base font-semibold text-gray-900">{{ $fluxoPorAlvo ? 'Dados da consulta' : 'Quem consultar' }}</h2>
                                <p class="text-sm text-gray-500 leading-tight">{{ $fluxoPorAlvo ? 'Confira os dados exigidos pelas consultas escolhidas.' : 'Nome, nome fantasia, cidade ou parte do CPF/CNPJ: pode digitar fora de ordem.' }}</p>
                            </div>
                        </div>
                        @unless($fluxoPorAlvo)<span class="text-sm font-semibold text-gray-500 bg-gray-200 px-2 py-0.5 rounded flex-shrink-0">{{ $totalParticipantes }} na base</span>@endunless
                    </div>
                    <div class="p-3 sm:p-4">
                        <div class="flex items-center gap-2" @if($fluxoPorAlvo) style="display:none" @endif>
                            <div class="relative flex-1">
                                <svg class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 h-4 w-4 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"></path></svg>
                                <input type="search" id="fontes-busca-alvo" placeholder="Nome, cidade ou documento: ex.: silva joao" autocomplete="off"
                                       class="w-full border border-gray-300 rounded text-sm sm:text-sm pl-9 pr-3 py-2.5 focus:ring-1 focus:ring-gray-400 focus:border-gray-400 focus:outline-none">
                            </div>
                            <button type="button" id="fontes-ver-todos" aria-label="Ver todos os alvos" title="Ver todos os alvos" class="inline-flex items-center gap-1.5 rounded border border-gray-300 bg-white px-3 py-2.5 text-sm font-medium text-gray-700 transition hover:bg-gray-50 flex-shrink-0">
                                <svg class="chev-todos h-4 w-4 text-gray-400 transition-transform" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path></svg>
                                <span class="hidden sm:inline">Ver todos</span>
                            </button>
                            <button type="button" id="fontes-colar-lista" aria-label="Colar lista de CPF ou CNPJ" class="inline-flex items-center gap-1.5 rounded border border-gray-300 bg-white px-3 py-2.5 text-sm font-medium text-gray-700 transition hover:bg-gray-50 flex-shrink-0" title="Colar uma lista de CPF/CNPJ e adicionar em massa">
                                <svg class="h-4 w-4 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"></path></svg>
                                <span class="hidden sm:inline">Colar lista</span>
                            </button>
                        </div>
                        {{-- Entrada em massa (dor "vários CNPJs"): cola uma lista e casa SÓ contra a base
                             já cadastrada. Não cria entidade (a criação avulsa exige associação, feita
                             1-a-1). Desconhecidos voltam pra cadastro manual. --}}
                        <div id="fontes-lote-panel" class="hidden mt-2 rounded border border-gray-200 bg-gray-50 p-3">
                            <label for="fontes-lote-input" class="block text-sm font-semibold text-gray-600">Cole CPFs/CNPJs (um por linha, ou separados por vírgula/espaço)</label>
                            <textarea id="fontes-lote-input" rows="4" placeholder="11.222.333/0001-81&#10;529.982.247-25&#10;…"
                                      class="mt-1 w-full rounded border border-gray-300 px-2 py-1.5 text-sm font-mono focus:ring-1 focus:ring-gray-400 focus:border-gray-400 focus:outline-none"></textarea>
                            <div class="mt-2 flex flex-col items-stretch gap-2 sm:flex-row sm:items-center sm:justify-between">
                                <p class="text-sm text-gray-500 leading-tight">Casa contra seus participantes e clientes. Documentos fora da base voltam pra você cadastrar.</p>
                                <button type="button" id="fontes-lote-add" class="flex-shrink-0 rounded bg-gray-900 px-3 py-2 text-sm font-semibold text-white transition hover:bg-gray-700 disabled:opacity-40">Adicionar em lote</button>
                            </div>
                            <div id="fontes-lote-resultado" class="hidden mt-2 space-y-2 text-sm"></div>
                        </div>
                        {{-- Filtros (aparecem ao expandir "Ver todos") --}}
                        <div id="fontes-filtros" class="hidden mt-2 grid grid-cols-2 sm:grid-cols-4 gap-2">
                            <select id="filtro-tipo-pessoa" class="border border-gray-300 rounded text-sm sm:text-sm px-3 py-2.5 focus:ring-1 focus:ring-gray-400 focus:border-gray-400 focus:outline-none">
                                <option value="">Pessoa (todas)</option>
                                <option value="PF">Pessoa física</option>
                                <option value="PJ">Pessoa jurídica</option>
                            </select>
                            <select id="filtro-uf" class="border border-gray-300 rounded text-sm sm:text-sm px-3 py-2.5 focus:ring-1 focus:ring-gray-400 focus:border-gray-400 focus:outline-none">
                                <option value="">UF (todas)</option>
                                @foreach($participantesUfs as $uf)<option value="{{ $uf }}">{{ $uf }}</option>@endforeach
                            </select>
                            <select id="filtro-situacao" class="border border-gray-300 rounded text-sm sm:text-sm px-3 py-2.5 focus:ring-1 focus:ring-gray-400 focus:border-gray-400 focus:outline-none">
                                <option value="">Situação (todas)</option>
                                @foreach($participantesSituacoes as $sit)<option value="{{ $sit }}">{{ ucfirst(mb_strtolower($sit)) }}</option>@endforeach
                            </select>
                            <select id="filtro-relacao" class="border border-gray-300 rounded text-sm sm:text-sm px-3 py-2.5 focus:ring-1 focus:ring-gray-400 focus:border-gray-400 focus:outline-none">
                                <option value="">Relação (todas)</option>
                                <option value="fornecedor">Fornecedor</option>
                                <option value="cliente">Cliente</option>
                                <option value="sem_movimentacao">Sem movimentação</option>
                            </select>
                        </div>
                        {{-- Aplicabilidade da SELEÇÃO, dita uma vez (era uma frase laranja repetida
                             embaixo de cada uma das 100 linhas). Preenchida por
                             `sincronizarAvisoTipos` em `public/js/consulta-fontes.js`; o texto com
                             o nome de cada consulta fica no `title`. --}}
                        {{-- Faixa de aviso da lista. Uma frase corrida em laranja sobre creme é
                             o desenho de "erro" — e isto não é erro nenhum: é a régua do que a
                             seleção alcança. Vira uma linha com ícone, o FATO em tinta forte e a
                             consequência em tinta fraca, sobre fundo neutro com um filete âmbar
                             à esquerda: presente sem gritar. --}}
                        {{-- Ressalva, não alerta: uma linha de texto com o filete âmbar à esquerda,
                             sem cartão, sem ícone e sem fundo. Ela responde "vou pagar por isso?" e
                             some quando a resposta não interessa — o cartão cinza com ícone de aviso
                             pesava como se fosse um problema a resolver, e não é. O texto completo,
                             com o nome de cada consulta, continua no `title`. --}}
                        <div id="fontes-tipo-aviso" class="hidden mt-2 py-0.5 pl-2 text-sm leading-snug"
                             style="border-left:2px solid var(--ui-tint-red-border)">
                            <span id="fontes-tipo-aviso-fato" class="font-medium text-gray-700"></span>
                            <span id="fontes-tipo-aviso-nota" class="text-gray-500"></span>
                        </div>
                        {{-- max-height inline: `max-h-[32rem]` não saiu no CSS buildado e a lista crescia sem teto. --}}
                        <div id="fontes-resultados-alvo" class="mt-2 overflow-y-auto divide-y divide-gray-100 border border-gray-200 rounded hidden" style="max-height:32rem"></div>
                        <p id="fontes-compat-aviso" class="hidden mt-2 rounded px-3 py-2 text-sm" style="background-color:var(--ui-tint-amber-bg);color:var(--ui-tint-amber-text);"></p>
                        {{-- Fila dos alvos que entraram SEM os dados que as consultas marcadas exigem.
                             Ela existe por causa do lote: colar 30 documentos não pode abrir 30 janelas
                             seguidas, então a pendência se acumula aqui e o usuário entra na fila quando
                             quiser. Nasce escondida e some enquanto a janela está aberta — quem a pinta é
                             `pintarBarraPendentes` em `public/js/consulta-fontes.js`. --}}
                        <div id="fontes-pendentes-barra" class="hidden mt-3 flex-col gap-2 rounded border px-3 py-2 sm:flex-row sm:items-center sm:justify-between"
                             style="border-color:var(--ui-tint-red-border);background-color:var(--ui-tint-amber-bg)">
                            <p id="fontes-pendentes-texto" class="min-w-0 text-sm leading-snug" style="color:var(--ui-tint-amber-text)"></p>
                            <button type="button" id="fontes-pendentes-abrir"
                                    class="flex-shrink-0 rounded px-3 py-2 text-sm font-semibold text-white sm:py-1.5"
                                    style="background-color:var(--ui-action)">Preencher agora</button>
                        </div>
                        <div id="fontes-selecionados" class="mt-3 space-y-2"></div>
                    </div>
                </div>

            {{-- Gates de ENTRADA da seleção que dependem do alvo escolhido (escopo geográfico)
                 moram aqui, e não na revisão: descobri-los só no passo final significa voltar. Sem
                 cartão em volta: nasce `hidden`, e uma moldura fixa deixaria um retângulo branco
                 vazio na maioria das seleções. A declaração LGPD subiu para o TOPO da etapa — ver
                 o bloco vermelho na abertura da seção. --}}
                        {{-- Alvo fora do escopo geográfico da fonte. Aviso, não trava: dívida inscrita
                             em SP, processo no TRF5 e inquérito no MP-SP existem contra empresa de
                             qualquer UF — quem bloqueia por domicílio produz falso negativo. As
                             fontes que RECUSAM (a base é o registro daquele estado) vêm marcadas
                             pelo config e o texto avisa que não roda nem cobra. --}}
                        <p id="fontes-escopo-aviso" class="hidden text-sm rounded px-2 py-1.5 mt-3 leading-snug" style="background-color:var(--ui-tint-amber-bg);color:var(--ui-tint-amber-text);"></p>
        </section>


        {{-- ======================= ETAPA 3 — REVISÃO ======================= --}}
        <section id="etapa-revisao" data-etapa-painel="3" style="display:none">
            @if($fluxoPorAlvo)
            <details id="cfa-revisao" class="cfa-revisao">
                {{-- Fechado, o fecho precisa DIZER o que há dentro. "Revisar…" sozinho não informa
                     quantas consultas foram escolhidas nem quanto sai — e é justamente isso que
                     decide se vale abrir. O resumo é escrito por `atualizarSumarioRevisao`.
                     Nada de `display:flex` no summary: o Chrome apaga o triângulo de abrir. --}}
                <summary>Revisar consultas e conferir cobrança<span id="cfa-revisao-resumo" class="cfa-revisao-resumo"></span></summary>
            @endif
            <div class="grid grid-cols-1 lg:grid-cols-3 gap-4 sm:gap-6">
                <div class="lg:col-span-2 space-y-4 sm:space-y-6">
                    {{-- FONTES PRIMEIRO. A revisão abria pelo ALVO, e as consultas — que são o que
                         se escolheu, o que custa e o que pode estar errado — desciam para chips
                         cinzas de 14px no rodapé de cada linha. Quem confere a compra confere a
                         LISTA DE CONSULTAS; o alvo a alvo vem depois, como desdobramento. --}}
                    <div id="revisao-fontes-card" class="bg-white rounded border border-gray-300 overflow-hidden">
                        <div class="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-0.5 border-b border-gray-200 bg-gray-50 px-4 py-2.5">
                            <h2 class="text-base font-semibold text-gray-900">As consultas escolhidas</h2>
                            <span id="revisao-fontes-contagem" class="text-sm text-gray-500"></span>
                        </div>
                        {{-- 🔴 ÚLTIMO momento antes de cobrar. PESQUISA processual e CERTIDÃO judicial
                             custam o mesmo (R$ 1,00) e vivem no mesmo catálogo — o usuário 533 comprou
                             `tjsp_primeiro_grau` esperando a certidão do TJSP e recebeu o print da tela
                             do e-SAJ (lote 324, 2026-08-17). Aqui ele ainda consegue voltar e desmarcar;
                             no resultado, não. Preenchido pelo JS a partir de `data-pesquisa-processual`.
                             Mora no cartão das CONSULTAS: o aviso é sobre elas, não sobre o alvo. --}}
                        <div id="revisao-aviso-pesquisa" class="hidden border-b px-4 py-3"
                             style="background-color:var(--ui-tint-amber-bg);border-color:var(--ui-tint-amber-border)">
                            <p class="text-sm font-semibold leading-snug" style="color:var(--ui-tint-amber-text)">
                                <span id="revisao-aviso-pesquisa-titulo"></span>
                            </p>
                            <p class="mt-1 text-sm leading-snug" style="color:var(--ui-tint-amber-text)">
                                Pesquisa processual <strong>lista os processos</strong> em que o documento
                                figura como parte e entrega o espelho da tela do órgão. <strong>Não é
                                certidão</strong>: não tem número, validade nem fé pública, e não serve
                                para instruir processo, licitação ou cartório. Se você precisa do
                                documento oficial, volte e escolha uma consulta de
                                <strong>Certidões judiciais</strong>.
                            </p>
                            <p id="revisao-aviso-pesquisa-quais" class="mt-1.5 text-sm leading-snug" style="color:var(--ui-tint-amber-text)"></p>
                        </div>
                        {{-- Uma linha por CONSULTA: nome, preço por alvo e em quantos alvos roda.
                             Montado pelo JS a partir dos mesmos checkboxes que viram payload. --}}
                        <div id="revisao-fontes-lista" class="divide-y divide-gray-100"></div>
                    </div>

                    <div id="revisao-alvos-card" class="bg-white rounded border border-gray-300 overflow-hidden">
                        <div class="bg-gray-50 px-4 py-2.5 border-b border-gray-200">
                            <h2 class="text-base font-semibold text-gray-900">Alvo a alvo</h2>
                            <p class="text-sm text-gray-500 leading-tight">Cada consulta roda uma vez por alvo. O que estiver fora do escopo é recusado sem cobrar.</p>
                        </div>
                        {{-- Montado pelo JS a partir da MESMA fonte do payload (checkboxes marcados +
                             mapa `alvos`): revisão que se escreve sozinha diverge do que é enviado. --}}
                        <div id="revisao-lista" class="divide-y divide-gray-100"></div>
                    </div>

                    {{-- ========== FREQUÊNCIA — o que era a vitrine do monitoramento ==========

                         Mora na etapa 3, e não numa 4ª, porque recorrência muda o PREÇO: a
                         pergunta pertence à tela onde o número fecha, e um passo a mais cobraria
                         um clique de todo mundo (a maioria dos lotes é avulsa). `Apenas uma vez`
                         é o default e é a primeira opção — quem veio comprar uma consulta não
                         pode ser obrigado a recusar uma assinatura.

                         Fica na coluna larga, abaixo do que vai ser executado: é decisão, e o
                         cartão de preço à direita responde a ela com o segundo número. --}}
                    {{-- Fluxo por alvo: só no modo monitoramento (contratar pelo alvo, fase B1). --}}
                    @if(! $fluxoPorAlvo || $modoMonitoramento)
                    <div class="bg-white rounded border border-gray-300 overflow-hidden">
                        <div class="bg-gray-50 px-4 py-2.5 border-b border-gray-200">
                            <h2 class="text-base font-semibold text-gray-900">Com que frequência</h2>
                            <p class="text-sm text-gray-500 leading-tight">Repetindo, esta mesma seleção roda sozinha e avisamos quando o resultado mudar.</p>
                        </div>
                        <div class="p-3 sm:p-4 space-y-2">
                            @php
                                $freqMin = (int) ($freqMinDias ?? 1);
                                $freqOpcoes = \App\Support\FrequenciaMonitoramento::DIAS;
                            @endphp
                            {{-- Alvo de toque e legibilidade: o radio nativo nasce com ~13px e a
                                 opção inteira vinha em 13px cinza-claro. É a última decisão antes
                                 de cobrar, e boa parte de quem compra não enxerga bem — 20px de
                                 radio (a mesma régua da checkbox de alvo) e 14px de texto. --}}
                            @unless($modoMonitoramento)
                            <label class="flex items-center gap-2.5 rounded border border-gray-300 p-3 cursor-pointer hover:bg-gray-50">
                                <input type="radio" name="consulta-frequencia" class="h-5 w-5 flex-shrink-0 cursor-pointer" value="{{ \App\Support\FrequenciaMonitoramento::UMA_VEZ }}" data-dias="0" checked>
                                <span class="min-w-0 flex-1 text-sm text-gray-900">Apenas uma vez
                                    <span class="text-gray-500">· roda agora e pronto</span>
                                </span>
                            </label>
                            @endunless
                            @foreach($freqOpcoes as $chave => $dias)
                                @php $bloqueada = $dias < $freqMin; @endphp
                                <label class="flex items-center gap-2.5 rounded border p-3 {{ $bloqueada ? 'cursor-not-allowed border-gray-200 bg-gray-50 opacity-70' : 'cursor-pointer border-gray-300 hover:bg-gray-50' }}">
                                    <input type="radio" name="consulta-frequencia" class="h-5 w-5 flex-shrink-0 {{ $bloqueada ? 'cursor-not-allowed' : 'cursor-pointer' }}" value="{{ $chave }}" data-dias="{{ $dias }}" @disabled($bloqueada) @checked($modoMonitoramento && $chave === 'mensal' && ! $bloqueada)>
                                    <span class="min-w-0 flex-1 text-sm text-gray-900">{{ \App\Support\FrequenciaMonitoramento::ROTULO[$chave] }}
                                        <span class="text-gray-500">· repete a cada {{ $dias }} {{ $dias === 1 ? 'dia' : 'dias' }}</span>
                                    </span>
                                    @if($bloqueada)
                                        <span class="flex-shrink-0 text-sm text-gray-600">Requer plano superior</span>
                                    @endif
                                </label>
                            @endforeach

                            {{-- O que roda hoje mas NÃO entra na assinatura, nomeado. Fonte
                                 sensível (LGPD art. 11 — não há humano declarando finalidade por
                                 ciclo), fonte que exige dado do alvo e fonte fora do ar. Sumir em
                                 silêncio é o que faz o cliente achar que vigia o que ninguém
                                 vigia. Só aparece com recorrência escolhida. --}}
                            {{-- Fonte sensível PODE ser monitorada — o que a autoriza é a finalidade
                                 declarada na etapa 2, congelada na assinatura e carimbada no lote de
                                 cada ciclo (LGPD art. 11 + art. 6º, I e III). Dizer isso aqui é o que
                                 impede a leitura de que o texto vale só para a consulta de hoje. --}}
                            <p id="freq-sensivel" class="hidden rounded border px-3 py-2 text-sm leading-snug"
                               style="background-color:var(--ui-tint-action-bg);border-color:var(--ui-tint-action-border);color:var(--ui-tint-action-text)"></p>
                            <div id="freq-barradas" class="hidden rounded border px-3 py-2 text-sm leading-snug"
                                 style="background-color:var(--ui-tint-amber-bg);border-color:var(--ui-tint-amber-border);color:var(--ui-tint-amber-text)"></div>
                            {{-- Sugestão de renovação por vencimento: só texto, nunca recusa fonte.
                                 Preenchido por `atualizarRecorrencia` com `monitoravel.renovaveis`. --}}
                            <p id="freq-renovacao" class="hidden rounded border px-3 py-2 text-sm leading-snug"
                               style="background-color:var(--ui-tint-action-bg);border-color:var(--ui-tint-action-border);color:var(--ui-tint-action-text)"></p>
                            {{-- Alvo que já tem assinatura viva: a contratação SOMA as consultas
                                 novas à existente (merge no servidor), não cria uma segunda —
                                 duas assinaturas do mesmo CNPJ cobrariam dois ciclos para sempre. --}}
                            <p id="freq-ja-monitorado" class="hidden rounded border px-3 py-2 text-sm leading-snug"
                               style="background-color:var(--ui-tint-action-bg);border-color:var(--ui-tint-action-border);color:var(--ui-tint-action-text)"></p>
                        </div>
                    </div>
                    @endif
                </div>

                <div>
                    <div class="bg-white rounded border border-gray-300 overflow-hidden lg:sticky lg:top-4">
                        <div class="bg-gray-50 px-4 py-2.5 border-b border-gray-200">
                            <h2 class="text-base font-semibold text-gray-900">Resumo</h2>
                        </div>
                        <div class="p-3 sm:p-4">

                        <div class="grid grid-cols-2 divide-x divide-gray-200 border border-gray-200 rounded mb-3">
                            <div class="px-3 py-2.5 text-center">
                                <p class="text-sm font-semibold text-gray-600">Consultas</p>
                                <p id="fontes-resumo-fontes" class="text-lg font-bold text-gray-900">0</p>
                            </div>
                            <div class="px-3 py-2.5 text-center">
                                <p class="text-sm font-semibold text-gray-600">Alvos</p>
                                <p id="fontes-resumo-alvos" class="text-lg font-bold text-gray-900">0</p>
                            </div>
                        </div>
                        <div class="space-y-1.5 text-sm">
                            <div class="flex justify-between"><span class="text-gray-500">Preço por alvo</span><strong id="fontes-resumo-unitario" class="text-gray-900 font-mono">R$ 0,00</strong></div>
                            <div id="fontes-resumo-desconto-linha" class="hidden flex justify-between"><span style="color:var(--ui-tint-green-text)">Desconto <span id="fontes-resumo-kit-nome"></span></span><strong id="fontes-resumo-desconto" class="font-mono" style="color:var(--ui-tint-green-text)">−R$ 0,00</strong></div>
                            {{-- Cota do plano. "Preço por alvo R$ 4,00" acima de "Total R$ 0,00"
                                 é uma conta que não fecha na tela, e o cliente conclui que vai
                                 pagar: a linha diz de onde veio a diferença. O valor é MEDIDO pelo
                                 servidor (antes × depois da cota) — cartório coberto segue pagando
                                 emolumento + taxa do degrau, então aqui nunca entra preço de tabela. --}}
                            <div id="fontes-resumo-cota-linha" class="hidden flex justify-between"><span style="color:var(--ui-tint-green-text)">Incluído no plano <span id="fontes-resumo-cota-qtd" class="text-gray-500"></span></span><strong id="fontes-resumo-cota-valor" class="font-mono" style="color:var(--ui-tint-green-text)">−R$ 0,00</strong></div>
                        </div>
                        <div class="flex items-baseline justify-between border-t border-gray-200 pt-3 mt-3">
                            <span id="fontes-resumo-total-rotulo" class="text-gray-700 font-medium text-sm">Total</span>
                            <strong id="fontes-resumo-total" class="text-xl font-bold text-gray-900 font-mono">R$ 0,00</strong>
                        </div>
                        {{-- 🔴 DOIS números quando há recorrência. "Hoje R$ X" e "depois R$ Y a
                             cada N dias" são valores diferentes sempre que a seleção tem fonte
                             que não pode ser monitorada: ela roda agora e fica fora da
                             assinatura. Anunciar um só faria a tela cobrar um valor que o ciclo
                             nunca vai debitar — e cobrança recorrente nascida de tela de compra
                             avulsa é ímã de estorno. --}}
                        <div id="fontes-resumo-recorrencia" class="hidden mt-2 rounded border border-gray-200 bg-gray-50 px-3 py-2">
                            <div class="flex items-baseline justify-between text-sm">
                                <span class="text-gray-600">Depois</span>
                                <strong id="fontes-resumo-ciclo" class="font-mono font-semibold" style="color:var(--ui-action)">R$ 0,00</strong>
                            </div>
                            <p id="fontes-resumo-ciclo-detalhe" class="mt-0.5 text-sm leading-snug text-gray-500">-</p>
                            {{-- A projeção mensal é o número que decide a compra: "R$ 4,00 por
                                 ciclo" diário e mensal são a MESMA frase e custam 30× diferente. --}}
                            <p id="fontes-resumo-ciclo-mes" class="mt-0.5 text-sm leading-snug text-gray-500">-</p>
                        </div>
                        {{-- Fonte de repasse (matrícula) custa o emolumento do cartório, que varia por
                             município. Enquanto o cartório não estiver cotado, o número acima é piso. --}}
                        <p id="fontes-resumo-estimado" class="hidden text-sm leading-snug text-gray-500 mt-1">
                            Inclui documento com emolumento de cartório, que varia por município. Preencha o imóvel para ver o valor exato.
                        </p>
                        {{-- Preço único da busca processual (11/11/2026): o tribunal sai R$ 0,25, mas a busca tem mínimo. --}}
                        <p id="fontes-resumo-piso-busca" class="hidden text-sm leading-snug text-gray-500 mt-1">
                            Inclui o valor mínimo por busca de processos.
                        </p>
                        <p id="fontes-saldo-aviso" class="hidden text-sm leading-snug rounded px-2 py-1.5 mt-2" style="background-color:var(--ui-tint-amber-bg);color:var(--ui-tint-amber-text);">Saldo insuficiente para esta seleção. <a href="/app/saldo" class="underline font-medium" data-link>Adicionar saldo</a></p>
                        {{-- Grátis do dia ANTES do envio (lote só grátis ou misto): o selo com as usadas
                             depois desta escolha, ou o aviso âmbar quando passa do limite. Pintado por
                             `pintarCapGratuito` em `public/js/consulta-fontes.js`. --}}
                        <div id="fontes-cap-gratis" class="hidden mt-2 flex flex-wrap items-center gap-2 text-sm leading-snug text-gray-500"></div>
                        <p id="fontes-cap-aviso" class="hidden text-sm leading-snug rounded px-2 py-1.5 mt-2" style="background-color:var(--ui-tint-amber-bg);color:var(--ui-tint-amber-text);"><span data-mensagem></span> <a href="/app/planos" class="underline font-medium" data-link>Ver Planos</a></p>

                        {{-- O QUE NÃO VAI RODAR, dito ANTES do débito.

                             🔴 Lote 517: a cliente comprou a CND Municipal para um CNPJ de
                             Maceió/AL. Nada quebrou e nada foi cobrado — a fonte cai em
                             INDISPONÍVEL dentro do job —, mas ela só descobriu isso na tela do
                             resultado, olhando uma célula vazia de um lote pelo qual esperou. O
                             servidor já mandava a resposta (`fontes_resumo`, a mesma matriz de
                             aplicabilidade que o `/executar` usa); era a tela que a ignorava.

                             Só entra fonte marcada que NÃO roda em algum alvo. Cobertura parcial
                             ("em 1 de 3 alvos") também aparece: é decisão de compra, não erro. --}}
                        <div id="fontes-resumo-nao-rodam" class="hidden mt-2 rounded border px-3 py-2 text-sm leading-snug"
                             style="background-color:var(--ui-tint-amber-bg);border-color:var(--ui-tint-amber-border);color:var(--ui-tint-amber-text);"></div>

                        {{-- ARMAZENAMENTO: aviso, jamais gate.

                             Toda consulta arquiva o comprovante, e documento de cartório pesa
                             dezenas de MB — uma matrícula digitalizada real trouxe 47 MB (lote 355),
                             19% da cota do plano Free de uma vez só. O lugar de descobrir que o
                             espaço acabou é ANTES de gastar.

                             🔴 E é só aviso. A entrega paga GRAVA mesmo com a conta estourada:
                             cota é limite de PLANO, documento é COMPRA, e recusar por espaço
                             empurraria o cliente para a URL da origem, que morre em 7 dias. Barrar
                             a compra também está fora — o dinheiro é dele e o pacote extra existe
                             exatamente para isto.

                             Aparece a partir de 80%, o mesmo corte de atenção que `/app/arquivos`
                             usa na barra de uso. Abaixo disso seria ruído numa tela de compra. --}}
                        {{-- Bloco `@php`, não a forma curta `@php(...)`: com parênteses aninhados
                             (`(float) (... ?? 0)`) o compilador do Blade emite `<?php(` sem fechar e
                             a view inteira vira erro de sintaxe. --}}
                        @php
                            $usoArmazenamento = (float) ($armazenamento['percentual'] ?? 0);
                            $armazenamentoIlimitado = (bool) ($armazenamento['ilimitado'] ?? true);
                            $armazenamentoCheio = $usoArmazenamento >= 100;
                        @endphp
                        @if(! $armazenamentoIlimitado && $usoArmazenamento >= 80)
                            <div class="text-sm rounded px-2 py-1.5 mt-2 leading-snug"
                                 style="background-color:{{ $armazenamentoCheio ? 'var(--ui-tint-red-bg)' : 'var(--ui-tint-amber-bg)' }};color:{{ $armazenamentoCheio ? 'var(--ui-tint-red-text)' : 'var(--ui-tint-amber-text)' }}">
                                @if($armazenamentoCheio)
                                    Seu armazenamento está cheio ({{ $armazenamento['usado_formatado'] }} de {{ $armazenamento['quota_formatada'] }}).
                                    <strong>A consulta roda e o documento é guardado assim mesmo</strong>: o que você comprou nunca fica de fora.
                                @else
                                    Armazenamento em {{ number_format($usoArmazenamento, 0, ',', '.') }}%
                                    ({{ $armazenamento['disponivel_formatado'] }} livres). Comprovantes e documentos desta consulta contam aqui.
                                @endif
                                <a href="/app/arquivos" class="underline font-medium" data-link>Liberar espaço</a>
                                ou <a href="/app/planos" class="underline font-medium" data-link>contratar mais</a>.
                            </div>
                        @endif
                        {{-- Motivo do botão travado (há seleção, mas falta finalidade sensível ou dados PF). --}}
                        <p id="fontes-executar-motivo" class="hidden text-sm rounded px-2 py-1.5 mt-3" style="background-color:var(--ui-tint-amber-bg);color:var(--ui-tint-amber-text);"></p>
                        {{-- Navy da marca inline (não `bg-gray-900`): é a cor de AÇÃO da plataforma,
                             a mesma da faixa da sidebar e do passo ativo da trilha. Hex inline pela
                             regra do design system — Tailwind v4 compila cor em oklch. --}}
                        @unless($fluxoPorAlvo)
                        <button type="button" id="fontes-executar" disabled
                                style="background-color:var(--ui-action)"
                                class="w-full mt-2 inline-flex items-center justify-center gap-2 rounded px-4 py-2.5 text-sm font-semibold text-white transition hover:opacity-90 disabled:opacity-40 disabled:cursor-not-allowed">
                            Executar consulta
                        </button>
                        @endunless
                        <p class="text-sm text-gray-500 mt-2 leading-snug">Consultas que falharem por indisponibilidade da fonte oficial são estornadas automaticamente.</p>
                        {{-- No piloto, Monitorar esta seleção fica no resultado e abre a contratação. --}}
                        </div>
                    </div>
                </div>
            </div>
            @if($fluxoPorAlvo)</details>@endif
        </section>


        </div>{{-- /coluna do conteúdo --}}

    </div>

    {{-- Barra da trilha: contagem + navegação, colada no rodapé da janela. Com o catálogo
         inteiro na página, o "Continuar" ficava a uma rolagem de distância do card que o
         usuário acabou de marcar — e o Executar da etapa 3 continua onde sempre esteve, no
         cartão de resumo, porque é lá que está o preço que ele confirma. --}}
    {{-- Sem `mt-auto`: quem empurra a barra para o rodapé quando o conteúdo é curto é o `flex-1`
         da coluna acima, e margem automática em item de flex é um dos casos em que o WebKit
         larga o deslocamento do `sticky`. Redundante aqui, e caro no iPhone. --}}
    <div id="etapas-barra" hidden class="sticky bottom-0 z-30 border-t border-gray-300 bg-white shadow-lg"
         {{-- iPhone com barra de gestos: sem o safe-area o "Continuar" fica embaixo do
              indicador de home. Inline (não classe) porque `env()` não vira utilitário. --}}
         style="padding-bottom: env(safe-area-inset-bottom)">
            <div id="salvar-plano-form" class="hidden flex flex-col items-stretch gap-2 border-b border-gray-200 px-3 py-2.5 sm:flex-row sm:items-center sm:px-5">
                <div class="flex min-w-0 flex-1 items-center gap-2">
                    <svg class="hidden h-4 w-4 flex-shrink-0 text-gray-400 sm:block" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 5a2 2 0 012-2h8l4 4v10a2 2 0 01-2 2H7a2 2 0 01-2-2V5z"></path><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 3v4h6"></path></svg>
                    <input type="text" id="salvar-plano-nome" maxlength="120" placeholder="Nome do plano (ex.: Diligência padrão)"
                           class="min-w-0 flex-1 rounded border border-gray-300 px-2.5 py-2 text-sm focus:border-gray-400 focus:outline-none focus:ring-1 focus:ring-gray-400">
                </div>
                <div class="flex items-center justify-end gap-2">
                    <button type="button" id="salvar-plano-confirmar" class="rounded bg-gray-900 px-4 py-2 text-sm font-semibold text-white hover:bg-gray-700">Salvar</button>
                    <button type="button" id="salvar-plano-cancelar" class="rounded px-3 py-2 text-sm text-gray-500 hover:bg-gray-100 hover:text-gray-800">Cancelar</button>
                </div>
            </div>
        <div class="flex flex-col items-stretch gap-2 px-3 py-2.5 sm:flex-row sm:items-center sm:justify-between sm:gap-3 sm:px-4 sm:py-3">
            <span id="etapas-barra-info" class="min-w-0 text-sm leading-tight text-gray-500 sm:truncate sm:text-sm"></span>
            <div class="flex w-full items-center gap-2 sm:w-auto sm:flex-shrink-0">
                <button type="button" id="etapa-voltar" class="hidden rounded border border-gray-300 bg-white px-3 py-2.5 text-sm font-medium text-gray-700 transition hover:bg-gray-50 sm:py-2">Voltar</button>
                {{-- Só aparece com ≥1 consulta na seleção (togglado pelo JS) --}}
                <span id="salvar-plano-bloco" class="hidden">
                    <button type="button" id="btn-salvar-plano" class="inline-flex items-center gap-1.5 rounded border border-gray-300 bg-white px-3 py-2.5 text-sm font-semibold text-gray-700 transition hover:bg-gray-100 sm:py-2">
                        <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 5a2 2 0 012-2h8l4 4v10a2 2 0 01-2 2H7a2 2 0 01-2-2V5z"></path><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 3v4h6"></path></svg>
                        <span class="hidden sm:inline">Salvar como plano</span><span class="sm:hidden">Salvar</span>
                    </button>
                </span>
                {{-- Mesmo navy do Executar e da faixa da sidebar (cor de ação). --}}
                @if($fluxoPorAlvo)
                    <button type="button" id="fontes-executar" disabled class="cfa-consultar">{{ $modoMonitoramento ? 'Contratar monitoramento' : 'Consultar agora' }}</button>
                @else
                <button type="button" id="etapa-continuar" disabled style="background-color:var(--ui-action)" class="flex-1 rounded px-4 py-2.5 text-sm font-semibold text-white transition hover:opacity-90 disabled:cursor-not-allowed disabled:opacity-40 sm:flex-none sm:px-5 sm:py-2">Continuar</button>
                @endif
            </div>
        </div>
        @if($fluxoPorAlvo)
            {{-- "Ver lista" abre a relação de fontes (`#cfa-relacao`) como painel sobre a barra. A
                 relação era coluna fixa à direita do catálogo e tirava a grade do eixo da tela. --}}
            <div class="cfa-acoes-pendentes">
                <button type="button" id="cfa-ver-selecao" hidden aria-controls="cfa-relacao" aria-expanded="false">Selecionados</button>
                <button type="button" id="cfa-recotar" hidden>Tentar calcular novamente</button>
                <button type="button" id="cfa-conferir-resumo">Detalhes do valor</button>
            </div>
        @endif
        {{-- Por que o Continuar está travado (sem seleção, sem alvo, campo faltando). --}}
        <p id="etapa-continuar-motivo" class="hidden border-t border-gray-100 px-4 py-2 text-sm" style="background-color:var(--ui-tint-amber-bg);color:var(--ui-tint-amber-text)"></p>
    </div>

    @if($fluxoPorAlvo)
    {{-- ============ MODAL: confirmar antes de cobrar (piloto por alvo) ============ --}}
    {{-- Só abre quando o erro custa caro (cartório, total alto, fatia grande do saldo, lote grande
         — limites em config/consulta_alvo.php). No resto o total do rodapé já é a confirmação.
         Conteúdo e regra em `public/js/consulta-fontes.js` (`motivosConfirmacao`). --}}
    <div id="cfa-confirmar-modal" class="fixed inset-0 z-[70] hidden" role="dialog" aria-modal="true" aria-labelledby="cfa-confirmar-titulo">
        <div class="absolute inset-0 bg-black/50" id="cfa-confirmar-backdrop"></div>
        <div class="absolute inset-0 overflow-y-auto">
            <div class="flex min-h-full items-center justify-center p-4">
                <div class="relative w-full mc-caixa mc-caixa--centro bg-white shadow-2xl">
                    <x-modal-cabecalho titulo="Confirmar a consulta" titulo-id="cfa-confirmar-titulo" :alca="false"
                                       fechar="document.getElementById('cfa-confirmar-backdrop').click()" />
                    <div class="space-y-3 px-5 py-4">
                        <ul id="cfa-confirmar-motivos" class="space-y-1.5 text-sm leading-snug text-gray-700"></ul>
                        <div id="cfa-confirmar-cartorio" class="hidden overflow-hidden rounded border border-gray-200">
                            <p class="border-b border-gray-200 bg-gray-50 px-3 py-2 text-sm font-semibold text-gray-600">Confira o imóvel antes do pedido</p>
                            <ul id="cfa-confirmar-cartorio-lista" class="divide-y divide-gray-100"></ul>
                        </div>
                        <div class="rounded border border-gray-200">
                            <div class="flex items-baseline justify-between gap-3 px-3 py-2">
                                <span class="text-sm text-gray-600">Total</span>
                                <strong id="cfa-confirmar-total" class="font-mono text-base font-semibold" style="color:var(--ui-action)">-</strong>
                            </div>
                            <div class="flex items-baseline justify-between gap-3 border-t border-gray-100 px-3 py-2">
                                <span class="text-sm text-gray-600">Saldo depois</span>
                                <span id="cfa-confirmar-saldo" class="font-mono text-sm text-gray-800">-</span>
                            </div>
                        </div>
                    </div>
                    <div class="flex flex-col-reverse gap-2 border-t border-gray-200 px-5 py-3 sm:flex-row sm:justify-end">
                        <button type="button" id="cfa-confirmar-voltar" class="rounded border border-gray-300 bg-white px-4 py-2.5 text-sm font-medium text-gray-700 hover:bg-gray-50 sm:py-2">Voltar e revisar</button>
                        <button type="button" id="cfa-confirmar-ok" class="rounded px-4 py-2.5 text-sm font-semibold text-white hover:opacity-90 sm:py-2" style="background-color:var(--ui-action)">Confirmar e consultar</button>
                    </div>
                </div>
            </div>
        </div>
    </div>
    @endif

    {{-- ============ MODAL: associar alvo digitado na hora (CPF/CNPJ novo) ============ --}}
    {{-- Aberto quando o usuário consulta um documento que ainda não está na base. Escolha de
         associação obrigatória antes de criar. F1/F2 de docs/plataforma/camada-consultas/criar-alvo-avulso.md.
         O markup vive no partial (fonte única) — até 2026-09-17 havia uma cópia inline aqui. --}}
    @include('autenticado.consulta.partials._modal-alvo-assoc')

    {{-- ============ MODAL: corrigir CPF de alvo recém-criado ============ --}}
    {{-- Documento é identidade, não campo comum. O servidor só aceita a troca quando o alvo nasceu
         neste painel e ainda não possui consulta, certidão, monitoramento ou outro histórico. --}}
    {{-- Clique no fundo fecha CLICANDO NO X (`corrigir-cpf-fechar`), que é quem o
         `consulta-fontes.js` escuta. Como há CPF digitado aqui, o primeiro clique só avisa:
         reusa `modalPainelFundoArmado`/`Desarmar`, os mesmos helpers do `x-modal-painel`. --}}
    <div id="modal-corrigir-cpf" class="fixed inset-0 z-[60] hidden">
        <div class="absolute inset-0 bg-black/50 overflow-y-auto"
             onclick="if (event.target.closest('[data-mp-caixa]')) { window.modalPainelFundoDesarmar(this) } else if (window.modalPainelFundoArmado(this)) { document.getElementById('corrigir-cpf-fechar').click() }">
            <div class="flex min-h-full items-start sm:items-center justify-center p-0 sm:p-4">
                <div data-mp-caixa class="relative w-full bg-white mc-caixa mc-caixa--centro shadow-2xl flex flex-col" style="max-height: 88vh">
                    <x-modal-cabecalho titulo="Corrigir CPF do cadastro" :alca="false" fecharId="corrigir-cpf-fechar"
                                       subtitulo="Use somente quando o documento foi digitado errado ao criar este alvo." />

                    <div class="overflow-y-auto px-5 py-4 space-y-4 flex-1">
                        <div class="rounded border border-gray-200 bg-gray-50 px-3 py-2">
                            <p class="text-sm font-semibold text-gray-500">CPF atual</p>
                            <p id="corrigir-cpf-atual" class="mt-0.5 font-mono text-sm text-gray-900"></p>
                        </div>

                        <div>
                            <label for="corrigir-cpf-novo" class="mb-1 block text-sm font-semibold text-gray-600">CPF correto</label>
                            <input type="text" id="corrigir-cpf-novo" inputmode="numeric" autocomplete="off" maxlength="14"
                                   placeholder="000.000.000-00"
                                   class="w-full rounded border border-gray-300 px-3 py-2 text-base sm:text-sm focus:border-gray-400 focus:outline-none focus:ring-1 focus:ring-gray-400">
                        </div>

                        <div class="rounded border px-3 py-2.5" style="border-color:var(--ui-tint-amber-border);background-color:var(--ui-tint-amber-bg);color:var(--ui-tint-amber-text);">
                            <p class="text-sm leading-snug"><strong>O histórico nunca será transferido.</strong> Se já houver consulta ou certidão, a correção será recusada e você deverá adicionar o CPF correto como outro alvo.</p>
                        </div>

                        <p id="corrigir-cpf-erro" class="hidden rounded px-3 py-2 text-sm" style="background-color:var(--ui-tint-red-bg);color:var(--ui-tint-red-text);"></p>
                    </div>

                    <p data-mp-aviso-fundo hidden role="status"
                       class="flex-shrink-0 border-t border-gray-200 px-5 py-2 text-sm leading-relaxed"
                       style="background-color: var(--ui-tint-amber-bg); color: var(--ui-tint-amber-text)">
                        Fechar agora descarta o que você preencheu. Clique fora de novo para sair.
                    </p>

                    <div class="flex items-center justify-end gap-2 px-5 py-3 border-t border-gray-200 flex-shrink-0">
                        <button type="button" id="corrigir-cpf-cancelar" class="rounded border border-gray-300 bg-white px-3 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50">Cancelar</button>
                        <button type="button" id="corrigir-cpf-confirmar" class="rounded px-4 py-2 text-sm font-semibold text-white disabled:opacity-50" style="background-color:var(--ui-action)" disabled>Confirmar correção</button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- ============ MODAL: dados que as consultas pedem DESTE alvo ============ --}}
    {{-- 🔴 HÍBRIDO, não substituição. O card do alvo na lista continua sendo o dono dos campos e o
         lugar onde tudo se confere de uma vez antes de executar; esta janela é o ATALHO do único
         caso que trava a execução — alvo recém-escolhido cujas consultas marcadas exigem um campo
         que ninguém preencheu (o mesmo gate que já forçava o card aberto).

         O corpo NÃO é um segundo formulário: `renderSelecionados` MOVE para cá o mesmo card
         (mesmos inputs, mesmo painel de municípios do ONR, mesma cotação de emolumento) e o
         devolve à lista ao fechar. Um formulário clonado aqui duplicaria também o gate do
         Executar, e as duas listas divergindo é o beco sem saída de sempre.

         🔴 `z-index` INLINE, e o mesmo vale para o canto superior e a largura do cartão. As três
         classes que este bloco pediria (`z-[55]`, `rounded-t-lg`, `sm:max-w-2xl`) não existem no
         CSS buildado: sem `npm run build` a classe nova simplesmente não pinta, e aqui o custo é
         silencioso e caro — sem z-index o modal cai para `auto` e a `#etapas-barra` (sticky, z-30)
         desenha POR CIMA dele, escondendo Pular/Concluir. 55 fica abaixo do `#modal-corrigir-cpf`
         (z-60, aberto de DENTRO deste card) e do `#modal-sem-alvo`/`#modal-aviso` (z-70), e acima
         do resto da etapa 2.

         Pular está sempre disponível: no lote, prender o usuário na janela do alvo 1 de 30 é pior
         que o campo em branco, que a faixa amarela da lista continua cobrando. --}}
    <x-estilo-modal />
    <style>
    #consulta-fontes-container[data-fluxo-alvos="1"] #fontes-resultados-alvo,
    #consulta-fontes-container[data-fluxo-alvos="1"] #fontes-tipo-aviso,
    #consulta-fontes-container[data-fluxo-alvos="1"] #fontes-filtros { display: none !important; }
    #consulta-fontes-container[data-fluxo-alvos="1"][data-etapa="2"] #etapas-barra { position: static; }
    #consulta-fontes-container[data-fluxo-alvos="1"] #etapa-revisao { margin-top: 1rem; }

        /* Corpo da janela: o card MOVIDO da lista não tem caixa própria, então a moldura é daqui. */
        /* Texto, não caixa: com borda e fundo próprio a linha lia como campo desabilitado, logo
           acima de um campo de verdade. O peso vai no NOME da consulta, em negrito. */
        /* Nesta janela de formulário, as ações ficam fora da área rolável. */
        #modal-alvo-dados { overflow: hidden; }
        #modal-alvo-dados > div {
            display: flex; flex-direction: column; overflow: hidden !important;
            max-height: 92vh !important; max-height: 92dvh !important;
        }
        #modal-alvo-dados > div > div:nth-child(2) {
            min-height: 0; flex: 1 1 auto; overflow-y: auto !important;
            overscroll-behavior: contain; scrollbar-gutter: stable;
        }
        #modal-alvo-dados > div > div:first-child { padding: 12px 16px; }
        #modal-alvo-dados > div > div:first-child h2 { font-size: 18px; overflow-wrap: anywhere; }
        #modal-alvo-dados .modal-linha-acoes { display: flex; justify-content: flex-end; }
        #modal-alvo-dados .modal-linha-botoes { width: 100%; justify-content: flex-end; }
        #modal-alvo-dados #alvo-dados-motivo { margin-bottom: 8px; padding: 6px 10px; max-height: 64px; overflow-y: auto; }
        #modal-alvo-dados #cfa-finalidade-modal .cfa-finalidade { padding: 0; border: 0; background: transparent; }
        #modal-alvo-dados #cfa-finalidade-modal textarea { min-height: 56px; margin-top: 6px; }
        #modal-alvo-dados #cfa-finalidade-modal .cfa-finalidade-detalhes { margin-top: 0; }
        #alvo-dados-corpo .grid { gap: 12px; }
        #alvo-dados-corpo label { min-width: 0; }
        #alvo-dados-corpo label > span:first-child { font-size: 16px; font-weight: 600; color: var(--ui-text); margin-bottom: 4px; }
        #alvo-dados-corpo input:not([type="checkbox"]), #alvo-dados-corpo select {
            min-height: 48px; width: 100%; min-width: 0; padding: 10px 12px;
            font-size: 16px; line-height: 1.5; color: var(--ui-text); background: var(--ui-surface);
        }
        #alvo-dados-corpo select { padding-right: 36px; }
        #alvo-dados-corpo input:focus, #alvo-dados-corpo select:focus {
            outline: 2px solid var(--ui-action); outline-offset: 2px;
        }
        #alvo-dados-fontes { font-size: 16px; }
        #alvo-dados-fontes strong { font-weight: 600; color: var(--ui-text); }
        #alvo-dados-pular, #alvo-dados-proximo { cursor: pointer; }
        #alvo-dados-proximo:disabled { opacity: .45; cursor: not-allowed; }
        #alvo-dados-proximo { background-color: var(--ui-action-solido) !important; }
        @media (max-width: 767px) { .modal-linha-botoes > #alvo-dados-proximo { flex: 1; } }
    </style>
    <x-modal-painel id="modal-alvo-dados" data-modal-linha tamanho="media" :z="55"
                    fechar-id="alvo-dados-fechar" fundo="confirma" :esc-externo="true">
        {{-- O ASSUNTO da janela é a pessoa, não a categoria: o nome era `text-sm font-bold` abaixo de
             um rótulo cinza que pesava igual. O propósito desceu para o subtítulo, junto do progresso
             que o `pintarChromeModalAlvo` escreve. --}}
        <x-slot:titulo><span id="alvo-dados-titulo">-</span></x-slot:titulo>
        {{-- Documento no CHIP, não no título: junto do nome ele empurrava a linha de 24px para duas
             alturas em qualquer nome comum. --}}
        <x-slot:chip>
            <span class="ml-2 inline-flex items-center gap-1.5 rounded px-2 py-0.5 align-middle" style="background-color:var(--ui-surface)">
                <span id="alvo-dados-doc" class="font-mono text-sm font-semibold" style="color:var(--ui-text)"></span>
                <span id="alvo-dados-tipo" class="text-sm font-semibold" style="color:var(--ui-text-soft)">PF</span>
            </span>
        </x-slot:chip>
        @unless($fluxoPorAlvo)
        <x-slot:subtitulo>
            Dados que estas consultas pedem · <span id="alvo-dados-progresso"></span>
        </x-slot:subtitulo>
        @endunless

        <x-slot:corpo>
            <div class="px-4 py-4 sm:px-5">
                {{-- Responde "por que estou preenchendo isto?" nomeando as consultas marcadas que
                     exigem o campo. Sem isto, a janela pede um dado sem dizer quem o pediu.
                     Escrito pelo `pintarChromeModalAlvo`; fica FORA de `#alvo-dados-corpo`, que é
                     limpo e repovoado a cada `renderSelecionados`. --}}
                <p id="alvo-dados-fontes" class="hidden mb-3 text-sm leading-relaxed text-gray-600"></p>
                <label class="parametros-editar-alvo" hidden>
                    <span>Editar dados de</span>
                    <select id="alvo-dados-selecionar" aria-label="Alvo para editar os parâmetros"></select>
                </label>

                {{-- 🔴 NÃO é um segundo formulário: `renderSelecionados` MOVE para cá o mesmo card da
                     lista (mesmos inputs, mesmo painel de municípios do ONR, mesma cotação de
                     emolumento) e o devolve ao fechar. Um formulário clonado duplicaria também o
                     gate do Executar, e as duas listas divergindo é o beco sem saída de sempre. --}}
                <div id="alvo-dados-corpo"></div>
                @if($fluxoPorAlvo)
                    <span id="alvo-dados-progresso" hidden></span>
                    <div id="cfa-finalidade-modal" class="mt-3"></div>
                @endif
            </div>
        </x-slot:corpo>

        <x-slot:rodape>
            {{-- Nomeia os campos que faltam, colado no botão que eles travam. --}}
            <p id="alvo-dados-motivo" class="hidden mb-3 rounded px-3 py-2.5 text-sm leading-relaxed"
               style="background-color:var(--ui-tint-amber-bg);color:var(--ui-tint-amber-text)"></p>
            <div class="modal-linha-acoes">
                {{-- Pular está SEMPRE disponível: no lote, prender o usuário na janela do alvo 1 de 30
                     é pior que o campo em branco, que a faixa amarela da lista continua cobrando. --}}
                <div class="modal-linha-botoes">
                    <button type="button" id="alvo-dados-pular"
                            class="shrink-0 inline-flex items-center justify-center rounded border border-gray-300 bg-white px-4 text-sm font-medium text-gray-600 hover:bg-gray-50"
                            style="min-height:2.75rem">{{ $fluxoPorAlvo ? 'Voltar às fontes' : 'Pular por enquanto' }}</button>
                    <button type="button" id="alvo-dados-proximo"
                            class="inline-flex items-center justify-center rounded px-5 text-sm font-semibold text-white transition-opacity hover:opacity-90"
                            style="min-height:2.75rem">Concluir</button>
                </div>
            </div>
        </x-slot:rodape>
    </x-modal-painel>

    {{-- ===== Confirmação de exclusão de plano (sobre o modal de consultas, z maior) ===== --}}
    <div id="modal-excluir-plano" class="fixed inset-0 z-[60] hidden">
        <div class="absolute inset-0 bg-black/50" id="modal-excluir-backdrop"></div>
        <div class="absolute inset-0 flex items-center justify-center p-4">
            <div class="relative w-full bg-white mc-caixa mc-caixa--centro shadow-2xl">
                {{-- O X aciona o "Cancelar" existente: um handler só para desistir. --}}
                <x-modal-cabecalho titulo="Excluir plano?" :alca="false"
                                   fechar="document.getElementById('excluir-plano-cancelar').click()" />
                <div class="p-5">
                    <p class="text-sm text-gray-600">O plano <strong id="excluir-plano-nome" class="text-gray-800">-</strong> será removido dos seus planos salvos. As consultas continuam disponíveis avulsas.</p>
                </div>
                <div class="flex justify-end gap-2 px-5 py-3 border-t border-gray-200 bg-gray-50">
                    <button type="button" id="excluir-plano-cancelar" class="rounded border border-gray-300 bg-white px-4 py-2 text-sm font-semibold text-gray-700 transition hover:bg-gray-100">Cancelar</button>
                    <button type="button" id="excluir-plano-confirmar" class="rounded px-4 py-2 text-sm font-semibold text-white transition hover:opacity-90" style="background-color:#dc2626">Excluir plano</button>
                </div>
            </div>
        </div>
    </div>

    {{-- ===== Aviso/erro do fluxo de consulta (substitui window.alert) =====
         O alert() nativo abre uma caixa do BROWSER: fonte do sistema, título com o domínio e
         nenhuma relação visual com a tela. Fica acima de tudo (z-[70]) porque a falha mais comum
         — campos faltando — acontece com o modal de consultas aberto. --}}
    {{-- ====== MODAL: consulta marcada que não roda em nenhum alvo escolhido ======

         Antes isto era mudo: a consulta saía da seleção sozinha e a barra passava de "2
         consultas" para "1 consulta" sem ninguém entender (medido com uma fonte só-CPF e outra
         só-CNPJ marcadas juntas, bastava escolher o primeiro CNPJ). O sumiço tinha razão de ser
         — consulta sem alvo compatível não tem o que executar —, mas a decisão é do usuário, e
         ela tem TRÊS saídas legítimas, não uma.

         O desenho é DIDÁTICO por necessidade: "tipo de documento aceito pela fonte" é jargão de
         quem construiu o catálogo, não conhecimento de quem compra uma certidão. Por isso o
         modal mostra o confronto (o que você escolheu × o que esta consulta pede) antes de
         pedir uma decisão, e cada saída diz o que vai acontecer se for clicada — três botões
         lado a lado com verbos soltos ("Manter", "Remover") obrigam a adivinhar.
         Texto e ações em `public/js/consulta-fontes.js` (`abrirModalSemAlvo`). --}}
    <div id="modal-sem-alvo" class="fixed inset-0 z-[70] hidden">
        <div class="absolute inset-0 bg-black/50" id="modal-sem-alvo-backdrop"></div>
        <div class="absolute inset-0 overflow-y-auto">
            <div class="flex min-h-full items-center justify-center p-4">
                <div class="relative w-full mc-caixa mc-caixa--centro bg-white shadow-2xl">
                    {{-- Título preenchido pelo JS (`#modal-sem-alvo-titulo`); o X aciona o fundo. --}}
                    <x-modal-cabecalho titulo="Falta um CPF" titulo-id="modal-sem-alvo-titulo" :alca="false"
                                       fechar="document.getElementById('modal-sem-alvo-backdrop').click()" />
                    <div class="px-5 pt-4">
                        <p class="text-sm leading-snug text-gray-600" id="modal-sem-alvo-texto">-</p>
                    </div>

                    {{-- O confronto, em duas linhas. É a parte que ensina: de um lado o que a
                         pessoa escolheu, do outro o que a consulta pede. Sem isto, "não tem onde
                         rodar" é uma afirmação que ela tem de aceitar sem conferir. --}}
                    <div class="mx-5 mt-3 overflow-hidden rounded border border-gray-200">
                        <div class="flex items-center justify-between gap-3 border-b border-gray-200 bg-gray-50 px-3 py-2">
                            <span class="text-sm font-semibold text-gray-500">Você escolheu</span>
                            <span class="text-sm font-medium text-gray-900" id="modal-sem-alvo-tem">-</span>
                        </div>
                        <div class="flex items-center justify-between gap-3 px-3 py-2">
                            <span class="text-sm font-semibold" style="color:var(--ui-tint-amber-text)">Esta consulta pede</span>
                            <span class="text-sm font-medium" style="color:var(--ui-tint-amber-text)" id="modal-sem-alvo-precisa">-</span>
                        </div>
                        <ul class="hidden divide-y divide-gray-100 border-t border-gray-200" id="modal-sem-alvo-lista"></ul>
                    </div>

                    {{-- Saídas como opções de LISTA, não como barra de botões: cada uma diz o que
                         faz. A primeira é a que o desenho recomenda para quem marcou consulta de
                         CPF e de CNPJ de propósito — quer os dois, só falta escolher o segundo. --}}
                    <div class="space-y-2 px-5 py-4">
                        <button type="button" id="modal-sem-alvo-manter"
                                class="flex w-full items-start gap-3 rounded border p-3 text-left transition hover:bg-gray-50"
                                style="border-color:var(--ui-action);background-color:var(--ui-tint-action-bg)">
                            <span class="mt-0.5 flex h-6 w-6 flex-shrink-0 items-center justify-center rounded-full" style="background-color:var(--ui-action)">
                                <svg class="h-3.5 w-3.5 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"></path></svg>
                            </span>
                            <span class="min-w-0">
                                <span class="block text-sm font-semibold" style="color:var(--ui-action)" id="modal-sem-alvo-manter-titulo">Escolher um CPF agora</span>
                                <span class="mt-0.5 block text-sm leading-snug text-gray-600" id="modal-sem-alvo-manter-ajuda">Abro a lista já filtrada. Todas as consultas continuam escolhidas.</span>
                            </span>
                        </button>

                        <button type="button" id="modal-sem-alvo-remover"
                                class="flex w-full items-start gap-3 rounded border border-gray-300 p-3 text-left transition hover:bg-gray-50">
                            <span class="mt-0.5 flex h-6 w-6 flex-shrink-0 items-center justify-center rounded-full bg-gray-200">
                                <svg class="h-3.5 w-3.5 text-gray-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M6 18L18 6M6 6l12 12"></path></svg>
                            </span>
                            <span class="min-w-0">
                                <span class="block text-sm font-semibold text-gray-900" id="modal-sem-alvo-remover-titulo">Tirar essa consulta</span>
                                <span class="mt-0.5 block text-sm leading-snug text-gray-600" id="modal-sem-alvo-remover-ajuda">Sigo só com o que roda nos alvos que você já escolheu.</span>
                            </span>
                        </button>

                        <button type="button" id="modal-sem-alvo-desfazer"
                                class="flex w-full items-start gap-3 rounded border border-gray-300 p-3 text-left transition hover:bg-gray-50">
                            <span class="mt-0.5 flex h-6 w-6 flex-shrink-0 items-center justify-center rounded-full bg-gray-200">
                                <svg class="h-3.5 w-3.5 text-gray-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M3 10h11a4 4 0 010 8h-1M3 10l4-4M3 10l4 4"></path></svg>
                            </span>
                            <span class="min-w-0">
                                <span class="block text-sm font-semibold text-gray-900">Desfazer o último alvo</span>
                                <span class="mt-0.5 block text-sm leading-snug text-gray-600" id="modal-sem-alvo-desfazer-ajuda">Volto para antes desta escolha.</span>
                            </span>
                        </button>
                    </div>

                    {{-- O que a pessoa teme aqui é pagar por nada. A resposta fecha o modal. --}}
                    <p class="rounded-b-lg border-t border-gray-200 bg-gray-50 px-5 py-2.5 text-sm leading-snug text-gray-500">
                        Você nunca paga por uma consulta que não roda: a cobrança é por consulta executada em cada alvo.
                    </p>
                </div>
            </div>
        </div>
    </div>

    <div id="modal-aviso" class="fixed inset-0 z-[70] hidden">
        <div class="absolute inset-0 bg-black/50" id="modal-aviso-backdrop"></div>
        <div class="absolute inset-0 flex items-center justify-center p-4">
            <div class="relative w-full bg-white mc-caixa mc-caixa--centro shadow-2xl">
                {{-- Título preenchido pelo JS (`#modal-aviso-titulo`). O ícone de TOM (alerta/sucesso)
                     fica no corpo: é ele que diferencia "travou" de "pronto". --}}
                <x-modal-cabecalho titulo="Não foi possível continuar" titulo-id="modal-aviso-titulo" :alca="false"
                                   fechar="document.getElementById('modal-aviso-ok').click()" />
                <div class="p-5">
                    <div class="flex items-start gap-3">
                        <span class="flex h-10 w-10 flex-shrink-0 items-center justify-center rounded-full" id="modal-aviso-icone" style="background-color:var(--ui-tint-amber-bg)">
                            <svg class="h-5 w-5" id="modal-aviso-svg" style="color:var(--ui-tint-amber-text)" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path id="modal-aviso-path" stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M12 9v4m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"></path></svg>
                        </span>
                        <div class="min-w-0">
                            <p class="text-sm text-gray-600 mt-2" id="modal-aviso-texto">-</p>
                            {{-- Lista dos campos faltantes, um por linha: em linha corrida, quatro
                                 rótulos separados por vírgula viram um parágrafo que ninguém lê. --}}
                            <ul class="mt-2 hidden space-y-1" id="modal-aviso-lista"></ul>
                        </div>
                    </div>
                </div>
                <div class="flex justify-end gap-2 px-5 py-3 border-t border-gray-200 bg-gray-50">
                    <button type="button" id="modal-aviso-ok" class="rounded px-4 py-2 text-sm font-semibold text-white transition hover:opacity-90" style="background-color:#111827">Entendi</button>
                </div>
            </div>
        </div>
    </div>
</div>

<style>
    /* Foco vermelho da declaração LGPD: `focus:border-red-400`/`focus:ring-red-300` não existem no
       CSS buildado (classe nova só nasce em `npm run build`) — a regra vive aqui. */
    .fontes-textarea-lgpd:focus { outline: none; border-color: var(--ui-border); box-shadow: 0 0 0 3px rgba(252, 165, 165, 0.45); }
    /* Caixa de uma linha: a finalidade é uma frase. `min-height` amarra o campo mesmo quando a
       regra de celular (5.5rem, boa para os campos do imóvel) alcança este textarea. */
    .fontes-textarea-lgpd { min-height: 2.25rem; resize: vertical; }
    #catalogo-categorias { scrollbar-width: none; }
    #catalogo-categorias::-webkit-scrollbar { display: none; }
    #catalogo-esferas { scrollbar-width: none; }
    #catalogo-esferas::-webkit-scrollbar { display: none; }

    /* Os filtros são duas decisões diferentes, mas agora têm a mesma qualidade de controle:
       painel próprio, alvo confortável e contagem tratada como parte do botão. */
    .catalogo-eixo {
        box-shadow: 0 1px 2px rgba(15, 23, 42, 0.04);
    }
    .catalogo-chip {
        min-height: 40px;
        white-space: nowrap;
        scroll-snap-align: start;
        box-shadow: 0 1px 1px rgba(15, 23, 42, 0.04);
        transition: transform 150ms ease, box-shadow 150ms ease, filter 150ms ease, opacity 150ms ease;
    }
    .catalogo-chip-scroll { scroll-snap-type: x proximity; }
    .catalogo-chip .cat-chip-contagem,
    .catalogo-chip .esfera-chip-contagem {
        display: inline-flex;
        min-width: 1.5rem;
        height: 1.5rem;
        align-items: center;
        justify-content: center;
        border-radius: 9999px;
        padding: 0 0.35rem;
        background-color: rgba(148, 163, 184, 0.16);
    }

    /* Card com profundidade sem perder a sobriedade DANFE. A linha superior usa a cor da
       categoria e cresce no hover; o selo continua sendo o sinal principal de seleção. */
    #etapa-catalogo .fonte-opt {
        isolation: isolate;
        box-shadow: 0 1px 3px rgba(15, 23, 42, 0.08);
        transition: transform 180ms cubic-bezier(.2,.8,.2,1),
                    box-shadow 180ms ease,
                    border-color 180ms ease,
                    background-color 180ms ease;
    }
    #etapa-catalogo .fonte-opt--selecionavel { background-color: var(--ui-surface); }
    #etapa-catalogo .fonte-opt::before {
        content: '';
        position: absolute;
        z-index: 1;
        top: 0;
        left: 0;
        width: 100%;
        height: 3px;
        background-color: var(--fonte-cor, var(--ui-action));
        opacity: 0.55;
        transform: scaleX(0.32);
        transform-origin: left center;
        transition: transform 180ms cubic-bezier(.2,.8,.2,1), opacity 180ms ease;
    }
    #etapa-catalogo .fonte-opt-logo,
    #etapa-catalogo .fonte-opt-nome,
    #etapa-catalogo .fonte-opt-rodape {
        transition: transform 180ms ease, box-shadow 180ms ease, color 180ms ease, border-color 180ms ease;
    }
    #etapa-catalogo .fonte-opt[data-selecionada="1"] {
        box-shadow: 0 0 0 1px rgba(30, 70, 121, 0.14), 0 6px 16px rgba(30, 70, 121, 0.10);
    }
    #etapa-catalogo .fonte-opt[data-selecionada="1"]::before {
        opacity: 1;
        transform: scaleX(1);
    }
    #etapa-catalogo .fonte-opt--selecionavel:focus-within {
        outline: none;
        border-color: var(--ui-action) !important;
        box-shadow: 0 0 0 3px rgba(30, 70, 121, 0.16);
    }
    /* Travado pelo TIPO de documento da seleção (marcou só-CPF ⇒ os só-CNPJ apagam).
       Apagado e sem clique, mas NÃO escondido: o card continua legível e a faixa acima do
       catálogo diz por quê e como destravar. Esconder faria a consulta sumir da vitrine sem
       explicação — foi o que o `every` de antes de 2026-08-17 fazia, e ninguém entendia. */
    #etapa-catalogo .catalogo-travada-tipo {
        opacity: 0.42;
        cursor: not-allowed;
        box-shadow: none;
    }
    #etapa-catalogo .catalogo-travada-tipo::before { opacity: 0.2; transform: scaleX(0.32); }
    /* O hover e o foco não podem acender um card que não aceita clique: sem isto ele levantava,
       ganhava borda navy e prometia uma seleção que o `disabled` recusa em silêncio. */
    #etapa-catalogo .catalogo-travada-tipo:hover,
    #etapa-catalogo .catalogo-travada-tipo:focus-within {
        transform: none;
        border-color: var(--ui-border-soft) !important;
        box-shadow: none;
    }
    #etapa-catalogo .catalogo-travada-tipo .fonte-opt-nome { color: inherit !important; }
    /* Vale para o card de consulta E para o card de kit — o critério é o mesmo (o card inteiro é
       do outro documento), então a classe é do CATÁLOGO, não da peça `.fonte-opt`. */
    #etapa-catalogo .catalogo-travada-tipo .preset-aplicar { cursor: not-allowed; }
    @media (hover: hover) and (pointer: fine) {
        .catalogo-chip:not(:disabled):hover {
            filter: brightness(0.985);
            transform: translateY(-1px);
            box-shadow: 0 4px 10px rgba(15, 23, 42, 0.10);
        }
        #etapa-catalogo .fonte-opt--selecionavel:hover {
            z-index: 2;
            border-color: var(--ui-border);
            transform: translateY(-4px);
            box-shadow: 0 14px 30px rgba(15, 23, 42, 0.14), 0 4px 10px rgba(30, 70, 121, 0.08);
        }
        #etapa-catalogo .fonte-opt--selecionavel:hover::before {
            opacity: 0.95;
            transform: scaleX(1);
        }
        #etapa-catalogo .fonte-opt--selecionavel:hover .fonte-opt-logo {
            transform: translateY(-1px) scale(1.055);
            box-shadow: 0 5px 12px rgba(15, 23, 42, 0.12);
        }
        #etapa-catalogo .fonte-opt--selecionavel:hover .fonte-opt-nome { color: var(--ui-action); }
        #etapa-catalogo .fonte-opt--selecionavel:hover .fonte-opt-rodape { border-color: var(--ui-border-soft); }
    }
    /* Chip da faixa de escolhidas: o nome da consulta é um nome próprio ("Certidão de Óbito
       (cartório de registro civil)") e não pode quebrar palavra a palavra — em 390px cada chip
       virava uma coluna de cinco linhas e a faixa comia a tela inteira. */
    #consultas-selecao-chips > span { white-space: nowrap; }

    /* ======================= LISTA DE ALVOS (etapa 2) =======================
       A lista é o único lugar da etapa onde se decide algo, e a leitura dela é por VARREDURA:
       cem razões sociais parecidas, procurando uma. Por isso a linha é sóbria e o que se move é
       o estado — hover, seleção e foco. */
    #fontes-resultados-alvo .alvo-linha {
        transition: background-color 120ms ease, box-shadow 120ms ease;
    }
    /* Faixa de seleção por `inset` (não `border-left`): borda real empurraria o conteúdo 3px
       para a direita a cada clique e a lista inteira dançaria. */
    #fontes-resultados-alvo .alvo-linha[data-sel="1"] {
        background-color: var(--ui-tint-action-bg);
        box-shadow: inset 3px 0 0 var(--ui-action);
    }
    /* Alvo trazido por uma diligência: filete navy à esquerda mesmo sem estar selecionado. Ele
       não chegou sozinho como as outras linhas (nota fiscal, SPED) — o usuário foi atrás dele, e
       na varredura de cem fornecedores é isso que o faz encontrável. Selecionado, a faixa de
       seleção (mesma cor, mais grossa) simplesmente vence. */
    #fontes-resultados-alvo .alvo-linha[data-investigacao="1"] {
        box-shadow: inset 2px 0 0 rgba(30, 70, 121, 0.35);
    }
    #fontes-resultados-alvo .alvo-linha[data-investigacao="1"][data-sel="1"] {
        box-shadow: inset 3px 0 0 var(--ui-action);
    }

    /* Alvo que NENHUMA consulta marcada alcança: apagado e sem clique. A régua é cobertura
       ZERO — cobertura parcial continua clicável, porque ali a consulta que não serve apenas
       não roda nem cobra naquele documento. */
    #fontes-resultados-alvo .alvo-linha[data-inapto="1"] { opacity: 0.45; }
    #fontes-resultados-alvo .alvo-linha[data-inapto="1"]:hover { background-color: transparent; }

    #fontes-resultados-alvo .alvo-linha:focus-within {
        background-color: var(--ui-surface-muted);
        box-shadow: inset 3px 0 0 var(--ui-action);
    }
    #fontes-resultados-alvo .alvo-linha[data-sel="1"]:focus-within {
        box-shadow: inset 3px 0 0 var(--ui-action);
    }
    @media (hover: hover) and (pointer: fine) {
        #fontes-resultados-alvo .alvo-linha:hover { background-color: var(--ui-surface-muted); }
        #fontes-resultados-alvo .alvo-linha[data-sel="1"]:hover { background-color: var(--ui-surface-muted); }
        /* As ações da linha ("Tornar cliente", "Ver detalhes") descansam apagadas e acendem no
           hover: repetidas em cem linhas em tinta cheia, elas pesavam mais que os nomes. Apagadas
           e não ESCONDIDAS de propósito — some-las até o mouse chegar tira a descoberta de quem
           nunca as viu. Em toque (`hover: none`) a regra não vale e elas ficam em tinta cheia. */
        #fontes-resultados-alvo .alvo-linha .alvo-tornar-cliente,
        #fontes-resultados-alvo .alvo-linha .alvo-exp {
            opacity: 0.45;
            transition: opacity 120ms ease;
        }
        #fontes-resultados-alvo .alvo-linha:hover .alvo-tornar-cliente,
        #fontes-resultados-alvo .alvo-linha:hover .alvo-exp,
        #fontes-resultados-alvo .alvo-linha:focus-within .alvo-tornar-cliente,
        #fontes-resultados-alvo .alvo-linha:focus-within .alvo-exp { opacity: 1; }
    }

    #consulta-fontes-container { scroll-padding-bottom: 7rem; }
    #etapas-barra { padding-bottom: env(safe-area-inset-bottom); }
    #etapas-barra[hidden] { display: none; }
    #etapas-barra > div:nth-of-type(2) { padding-top: 1rem; padding-bottom: 1rem; }
    #etapas-barra-info { font-size: 16px; line-height: 1.5; font-weight: 500; color: var(--ui-text); white-space: normal; }
    #etapa-continuar, #btn-salvar-plano { min-height: 50px; padding: 0.75rem 1.25rem; font-size: 16px; line-height: 1.5; }
    #etapa-continuar-motivo { font-size: 16px; line-height: 1.5; }
    @media (max-width: 640px) {
        .catalogo-busca { min-height: 44px; font-size: 16px; }
        .catalogo-eixo { border-color: var(--ui-border-soft); }
        .catalogo-eixo-titulo { padding-left: 0.125rem; }
        .catalogo-chip { min-height: 44px; font-size: 14px; }
        #etapa-catalogo .fonte-opt::before { opacity: 0.48; transform: scaleX(1); }
        /* Em uma coluna não há vizinho para alinhar: altura natural preserva descrição e rodapé,
           inclusive nos nomes que realmente ocupam duas linhas. */
        #etapa-catalogo .fonte-opt { height: auto !important; min-height: 178px; }
        /* No celular o nome da fonte segue sendo o CONTEÚDO do card: 16px, como no desktop. */
        #etapa-catalogo .fonte-opt-nome { font-size: 16px; }
        #catalogo-paginacao-botoes > button { min-height: 40px; }
        #etapas-barra { margin-left: -1px; margin-right: -1px; }
        /* ===================== ETAPA 2 NO CELULAR =====================
           A etapa 2 é a única da trilha que é FORMULÁRIO: matrícula, cartório, nome, nascimento,
           finalidade LGPD. Os tamanhos vinham do desktop (12px, 32px de altura) e no vidro isso
           custa duas coisas — zoom e mira. Aqui os dois são corrigidos por CSS, não por classe
           utilitária: classe inédita no Tailwind v4 só existe depois de `npm run build`. */

        /* 🔴 O Safari do iPhone DÁ ZOOM ao focar campo com fonte < 16px: a página salta de escala,
           a barra `#etapas-barra` sai da vista e a rolagem fica presa fora do card. 16px é o
           limiar do browser, não preferência de tipografia — não baixar. */
        #etapa-alvos input,
        #etapa-alvos select,
        #etapa-alvos textarea { font-size: 16px; }

        /* Alvo de toque: os campos do alvo mediam 32px de altura (padrão de mouse). */
        #etapa-alvos input:not([type="checkbox"]):not([type="radio"]),
        #etapa-alvos select {
            min-height: 44px;
            padding-top: 0.5rem;
            padding-bottom: 0.5rem;
        }
        #etapa-alvos textarea { padding: 0.5rem; min-height: 5.5rem; }
        /* Exceção: a finalidade LGPD continua de uma linha (com os 16px que o Safari exige). */
        #etapa-alvos textarea.fontes-textarea-lgpd { min-height: 2.75rem; }

        /* ---- Faixa "escolhidas" em 390px ----
           Em uma linha só ela não cabe: o rótulo com a contagem, os chips e o Editar disputam
           390px e o flex esmaga os chips numa coluna estreita. Aqui a faixa vira DUAS linhas —
           contagem + Editar em cima, chips embaixo numa tira que rola na horizontal (o `order`
           é o que traz o Editar para a primeira linha, já que no DOM ele vem depois dos chips). */
        #faixa-escolhidas > div:first-child { flex: 1 1 auto; }
        #faixa-escolhidas .ir-etapa { order: 1; }
        #consultas-selecao-chips,
        #consultas-selecao-vazia {
            order: 2;
            flex-basis: 100%;
        }
        #consultas-selecao-chips {
            flex-wrap: nowrap;
            overflow-x: auto;
            scrollbar-width: none;
            -webkit-overflow-scrolling: touch;
        }
        #consultas-selecao-chips::-webkit-scrollbar { display: none; }

        /* Rótulo do campo (10px) some no vidro — e é ele que diz que o município é o do CARTÓRIO. */
        #fontes-selecionados label > span:first-child { font-size: 14px; }

        /* "Dados enviados nas consultas": em 390px as 2 colunas davam ~140px por célula e tanto o
           rótulo quanto o nome da fonte que pede o campo saíam truncados. Uma coluna por celular. */
        #fontes-selecionados dl { grid-template-columns: minmax(0, 1fr); }
        #fontes-selecionados dl dt { font-size: 14px; }

        /* Botões de ícone/texto curto dentro dos cards: 15px de altura não se acerta com o dedo. */
        #etapa-alvos .alvo-remover,
        #etapa-alvos .chip-remover,
        #consultas-selecao-chips .chip-remover {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-width: 32px;
            min-height: 32px;
            margin: -6px -6px -6px 0;
            font-size: 16px;
            line-height: 1;
        }
        #etapa-alvos .alvo-toggle { min-height: 40px; font-size: 14px; }
        /* Exemplo de finalidade: no celular cada chip cresce para preencher a linha (nada de
           sobra ragged à direita) e ganha alvo de dedo de 40px. */
        #fontes-sensivel-exemplos { gap: 0.5rem; }
        #fontes-sensivel-exemplos button {
            flex: 1 1 auto;
            justify-content: center;
            min-height: 40px;
            font-size: 14px;
        }
        #fontes-resultados-alvo .alvo-tornar-cliente,
        #fontes-resultados-alvo .alvo-exp { min-height: 36px; }

        /* Ações da linha SEM rótulo: sobram dois ícones de 32px e o nome fica com o resto da
           largura, numa linha só. A versão anterior descia as ações para uma terceira linha
           (dois botões escritos por extenso não cabiam ao lado do nome), e cada alvo ocupava
           ~150px de altura — cinco pessoas por tela numa lista de cem. */
        #fontes-resultados-alvo .alvo-tc-label,
        #fontes-resultados-alvo .alvo-exp-label { display: none; }
        #fontes-resultados-alvo .alvo-tornar-cliente,
        #fontes-resultados-alvo .alvo-exp {
            min-width: 32px;
            justify-content: center;
        }

        /* Lista de alvos: 32rem fixos comem a tela inteira (a barra da trilha fica por cima). */
        #fontes-resultados-alvo { max-height: 60vh; }

        /* A linha de apoio (documento · registro · vínculo · movimento) cabe numa linha só em
           1440px; em 390px o `truncate` cortaria no meio do primeiro fato. Aqui ela quebra, com
           teto de duas linhas — mais que isso e a lista volta a ser um parágrafo por pessoa. */
        #fontes-resultados-alvo .alvo-meta {
            white-space: normal;
            overflow: hidden;
            display: -webkit-box;
            -webkit-box-orient: vertical;
            -webkit-line-clamp: 2;
            line-height: 1.35;
        }

        /* Opção do autocomplete de município: errar aqui protocola no cartório errado, e o
           emolumento do cartório errado não estorna. */
        .municipio-painel > div { padding: 0.625rem 0.625rem; font-size: 14px; }
    }
    @media (prefers-reduced-motion: reduce) {
        .catalogo-chip,
        #etapa-catalogo .fonte-opt,
        #etapa-catalogo .fonte-opt::before,
        #etapa-catalogo .fonte-opt-logo,
        #etapa-catalogo .fonte-opt-nome,
        #etapa-catalogo .fonte-opt-rodape { transition: none !important; }
    }
</style>
{{-- Painéis de cobertura dos chips do catálogo (CND Municipal, TRF, CEAT, ONR). Partial porque a
     tela de monitoramento mostra os mesmos chips e precisa dos mesmos handlers. --}}
<div id="consulta-coberturas" data-url="{{ url('/app/consultas/cobertura') }}">
    <p role="status" hidden class="px-4 py-2 text-sm text-gray-700"></p>
</div>
<script src="/js/consulta-coberturas.js?v={{ filemtime(public_path('js/consulta-coberturas.js')) }}" data-spa-init="initConsultaCoberturas"></script>

@php
    // Escopo geográfico declarado no config → JS, para o aviso de "alvo de outra UF" que aparece
    // ANTES do pagamento. Só as fontes que declaram `uf_escopo` entram; o resto do catálogo não
    // depende da UF do alvo (uma empresa de MS pode ter processo no TRF5 ou dívida inscrita em SP).
    $escopoUfPorFonte = collect((array) config('advocacia.catalogo_fontes'))
        ->filter(fn ($meta) => ! empty($meta['uf_escopo']))
        ->map(fn ($meta, $chave) => [
            'ufs' => array_values((array) $meta['uf_escopo']),
            // `bloqueia` = a fonte RECUSA na execução (aplicavelPara), sem cobrar. Muda o verbo do
            // aviso: "pode não encontrar" × "não roda".
            'bloqueia' => (bool) ($meta['uf_escopo_bloqueia'] ?? false),
            // Frase específica da fonte, quando a genérica não serve. A certidão florestal do IEF
            // é o caso: o escopo dela é a ATIVIDADE no estado, não a sede do alvo, e "pode não
            // haver o que encontrar" descreveria mal um requerimento pago de 30 dias.
            'aviso' => (string) ($meta['uf_escopo_aviso'] ?? ''),
            'nome' => (string) config("consultas.fonte_nome.{$chave}", $chave),
        ])
        ->all();
@endphp
<script type="application/json" id="fontes-escopo-uf">@json($escopoUfPorFonte)</script>

@php
    // Opções dos campos de escopo que são LISTA fechada, por chave de campo. Hoje só a comarca do
    // TJMG: são 298, o `<select>` da origem tem exatamente essas, e digitar à mão o nome de um
    // município que não é sede de comarca deixava a fonte indisponível depois de o usuário já ter
    // montado a consulta inteira.
    //
    // Só sai no HTML quando alguma fonte de fato usa o campo (`advocacia.fontes_por_comarca`) —
    // são ~12 KB que não têm por que viajar para quem não vai vê-los.
    $opcoesEscopo = filled(config('advocacia.fontes_por_comarca'))
        ? [\App\Support\EscopoConsulta::CAMPO_COMARCA => array_map(
            fn (array $c) => ['valor' => $c['slug'], 'label' => $c['nome']],
            \App\Support\ComarcaTjmg::opcoes(),
        )]
        : [];
    // Certidão de IPTU do imóvel: a cidade é escolhida numa lista com só as abertas, e o valor é a
    // chave do mapa (`mg:belo-horizonte`). Cidade fora da lista não chega a ser cobrada.
    if ((new \App\Services\Consultas\Fontes\Advocacia\CndImovelMunicipalFonte)->pronta()) {
        // União das cidades da certidão de IPTU e da situação fiscal do imóvel (07/12/2026).
        $opcoesEscopo['imovel_prefeitura'] = \App\Support\Consultas\CidadesImovel::opcoes();
    }

    // Município → comarca competente, para o campo já nascer preenchido também quando a cidade do
    // alvo NÃO é sede de comarca. O servidor sempre soube disso (`ComarcaTjmg::resolver` lê os 853
    // municípios); a tela só sabia casar nome de cidade com nome de comarca, então quem morava em
    // Acaiaca via um campo obrigatório em branco e uma lista de 298 nomes para adivinhar — sendo
    // que a resposta (Ponte Nova) estava no config o tempo todo.
    //
    // Só as 556 cidades que NÃO são sede viajam: para as outras a sugestão por nome já acerta, e
    // mandar as 853 seria 8 KB a mais para repetir o que a lista de opções já diz.
    $comarcaPorMunicipio = filled(config('advocacia.fontes_por_comarca'))
        ? array_filter(
            (array) config('comarcas_tjmg.municipios', []),
            fn ($comarca, $municipio) => $comarca !== $municipio,
            ARRAY_FILTER_USE_BOTH,
        )
        : [];
@endphp
<script type="application/json" id="fontes-opcoes-escopo">@json($opcoesEscopo)</script>
<script type="application/json" id="fontes-comarca-por-municipio">@json($comarcaPorMunicipio)</script>

@php $consultaFontesJsVersion = @filemtime(public_path('js/consulta-fontes.js')) ?: time(); @endphp
{{-- Carga nova: o próprio arquivo se auto-inicializa no fim. Re-navegação SPA (script já
     deduplicado): `_spaScriptInitializers` em resources/js/spa.js religa via initConsultaFontes.
     Não voltar com a chamada inline aqui — ela roda ANTES do <script src> async terminar de
     carregar, então só funcionava por acidente na 2ª visita. --}}
<script src="{{ asset('js/consulta-barra.js') }}?v={{ filemtime(public_path('js/consulta-barra.js')) }}" data-spa-init="initConsultaBarra"></script>
<script src="{{ asset('js/pix-primeira-consulta.js') }}?v={{ filemtime(public_path('js/pix-primeira-consulta.js')) }}"></script>
<script src="/js/consulta-fontes.js?v={{ $consultaFontesJsVersion }}"></script>
