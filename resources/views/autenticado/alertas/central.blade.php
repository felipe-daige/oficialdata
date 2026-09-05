{{-- Central de Alertas --}}
<div class="min-h-screen bg-gray-100" id="alertas-central-container">
    {{-- Largura TOTAL do shell: com a sidebar retrátil, o espaço que ela devolve ao recolher
         tem que virar conteúdo, não margem morta. O respiro fica no padding. --}}
    <div class="alertas-shell w-full px-4 sm:px-6 lg:px-8 py-4 sm:py-8">

        <style>
            .alerta-skeleton {
                background: linear-gradient(90deg, var(--ui-canvas) 25%, var(--ui-surface-strong) 50%, var(--ui-canvas) 75%);
                background-size: 200% 100%;
                animation: alerta-shimmer 1.5s infinite;
                border-radius: 0.25rem;
            }
            @keyframes alerta-shimmer {
                0% { background-position: 200% 0; }
                100% { background-position: -200% 0; }
            }

            .alertas-filtros-toggle {
                display: none;
            }

            .alertas-filtros-conteudo {
                display: contents;
            }

            @media (max-width: 639px) {
                #alertas-central-container {
                    overflow-x: clip;
                }

                .alertas-shell {
                    padding-inline: 0.75rem;
                }

                .alertas-header-actions {
                    display: grid !important;
                    grid-template-columns: repeat(3, minmax(0, 1fr));
                    gap: 0.5rem !important;
                }

                .alertas-header-actions #alerta-ultima-atualizacao:not(.hidden) {
                    display: block !important;
                    grid-column: 1 / -1;
                    margin-bottom: -0.125rem;
                    line-height: 1.35;
                }

                .alertas-header-action {
                    width: 100%;
                    min-width: 0;
                    min-height: 44px;
                    padding: 0.625rem 0.375rem !important;
                    gap: 0.375rem !important;
                    font-size: 0.75rem !important;
                    white-space: nowrap;
                }

                .alertas-header-action svg {
                    width: 0.875rem;
                    height: 0.875rem;
                }

                .alertas-kpi-card {
                    min-width: 0;
                    padding: 0.875rem !important;
                }

                .alertas-kpi-card > p:last-child {
                    font-size: 0.625rem;
                    line-height: 1.45;
                }

                #alertas-evolucao-chart {
                    height: 200px !important;
                }

                .alertas-tabs-shell {
                    position: relative;
                }

                .alertas-tabs-shell::after {
                    content: '';
                    position: absolute;
                    z-index: 2;
                    top: 0;
                    right: 0;
                    width: 2.25rem;
                    height: 46px;
                    pointer-events: none;
                    background: linear-gradient(90deg, rgba(243, 244, 246, 0), var(--ui-canvas) 85%);
                }

                #alertas-tabs-nav {
                    padding-right: 2rem;
                    scroll-snap-type: x proximity;
                    overscroll-behavior-inline: contain;
                    -webkit-overflow-scrolling: touch;
                }

                #alertas-tabs-nav .alerta-tab {
                    min-height: 44px;
                    scroll-snap-align: start;
                }

                .alertas-filtros-toggle {
                    display: flex;
                    width: 100%;
                    min-height: 48px;
                    align-items: center;
                    justify-content: space-between;
                    gap: 0.75rem;
                    padding: 0.75rem 1rem;
                    border: 0;
                    background-color: var(--ui-surface-muted);
                    color: var(--ui-text-soft);
                    font-size: 0.875rem;
                    font-weight: 600;
                    text-align: left;
                }

                .alertas-filtros-toggle svg {
                    width: 1rem;
                    height: 1rem;
                    flex: 0 0 auto;
                    transition: transform 150ms ease;
                }

                .alertas-filtros-conteudo {
                    display: none;
                }

                #alertas-filtros.alertas-filtros-abertos .alertas-filtros-conteudo {
                    display: block;
                }

                #alertas-filtros.alertas-filtros-abertos .alertas-filtros-toggle {
                    border-bottom: 1px solid var(--ui-border-soft);
                }

                #alertas-filtros.alertas-filtros-abertos .alertas-filtros-toggle svg {
                    transform: rotate(180deg);
                }

                .alertas-filtros-cabecalho {
                    display: none;
                }

                .alertas-grupo-linha {
                    align-items: flex-start !important;
                    gap: 0.5rem;
                }

                .alertas-grupo-meta {
                    gap: 0.375rem !important;
                }

                .alertas-card-actions {
                    display: grid !important;
                    grid-template-columns: repeat(2, minmax(0, 1fr));
                    width: 100%;
                    gap: 0.5rem !important;
                }

                .alertas-card-actions > * {
                    width: 100%;
                    min-width: 0;
                    min-height: 42px;
                    justify-content: center;
                }

                .alertas-card-actions .alerta-cta-principal {
                    grid-column: 1 / -1;
                }

                .alertas-card-actions .alerta-action-label {
                    display: inline !important;
                }

                .alertas-card-actions .alerta-whatsapp-disabled {
                    display: none;
                }

                .alertas-detalhe-cabecalho {
                    flex-direction: column;
                    align-items: stretch !important;
                }

                .alertas-detalhe-cabecalho > a,
                .alertas-detalhe-cabecalho > div:last-child:not(:first-child) {
                    align-self: stretch;
                    justify-content: center;
                }

                .alertas-exposicao-grid {
                    grid-template-columns: 1fr !important;
                }

                .alertas-exposicao-card {
                    display: grid;
                    grid-template-columns: minmax(0, 1fr) auto;
                    align-items: center;
                    column-gap: 0.75rem;
                    text-align: left;
                }

                .alertas-exposicao-card > p:nth-child(2) {
                    grid-column: 2;
                    grid-row: 1 / span 2;
                    text-align: right;
                }

                .alertas-mini-grid > div {
                    min-width: 0;
                }

                #alertas-paginacao {
                    padding-inline: 0;
                }

                #alertas-paginacao .alerta-page-btn,
                #alertas-paginacao button[disabled] {
                    min-width: 42px;
                    min-height: 42px;
                }

                #alertas-bulk-bar {
                    padding: 0.75rem;
                    padding-bottom: max(0.75rem, env(safe-area-inset-bottom));
                }

                .alertas-bulk-inner {
                    gap: 0.5rem !important;
                }

                .alertas-bulk-actions {
                    display: grid !important;
                    grid-template-columns: repeat(2, minmax(0, 1fr));
                    width: 100%;
                    gap: 0.5rem !important;
                }

                .alertas-bulk-actions > * {
                    min-width: 0;
                    min-height: 42px;
                    justify-content: center;
                }

                #alertas-central-container.alertas-com-bulk {
                    padding-bottom: 10rem;
                }
            }

            @media (max-width: 359px) {
                .alertas-header-action {
                    font-size: 0.6875rem !important;
                }

                .alertas-grupo-afetados,
                .alertas-grupo-severidade {
                    display: none;
                }

                .alertas-mini-grid {
                    grid-template-columns: 1fr !important;
                }
            }
        </style>

        {{-- Page Header --}}
        <div class="mb-4 sm:mb-8">
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 sm:gap-4">
                <div>
                    <h1 class="text-lg sm:text-xl font-bold text-gray-900 uppercase tracking-wide">Central de Alertas</h1>
                    <p class="mt-1 text-xs text-gray-500">Monitoramento fiscal e cadastral consolidado por cliente e participante.</p>
                </div>
                <div class="alertas-header-actions flex flex-col sm:flex-row items-stretch sm:items-center gap-2 sm:gap-3">
                    <span id="alerta-ultima-atualizacao" class="text-[10px] text-gray-500 uppercase tracking-wide hidden sm:inline"></span>
                    <a href="/app/alertas/historico" data-link class="alertas-header-action auth-control inline-flex items-center justify-center gap-2 bg-white text-gray-800 border border-gray-300 hover:bg-gray-50 rounded transition-colors">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/>
                        </svg>
                        Histórico
                    </a>
                    {{-- Botão único Exportar → modal de formato → overlay. Respeita o filtro de
                         cliente da página (clienteSelect=alerta-filtro-cliente). --}}
                    <x-export-menu id="modal-exportar-alertas" titulo="Exportar alertas" class="alertas-header-action"
                                   descricao="O arquivo cobre os alertas ativos do cliente filtrado."
                                   overlay="download-overlay-alertas">
                        <x-export-grupo label="Documento" />
                        <x-export-option format="pdf" modal-id="modal-exportar-alertas" overlay="download-overlay-alertas"
                                         path="/app/alertas/exportar-pdf" cliente-select="alerta-filtro-cliente" senha
                                         descricao="Materialidade (valor em risco) por classe e por alerta." />
                        <x-export-grupo label="Planilhas" />
                        <x-export-option format="xlsx" modal-id="modal-exportar-alertas" overlay="download-overlay-alertas"
                                         path="/app/alertas/exportar-xlsx" cliente-select="alerta-filtro-cliente"
                                         descricao="Duas abas: Resumo por classe e um alerta por linha." />
                        <x-export-option format="csv" modal-id="modal-exportar-alertas" overlay="download-overlay-alertas"
                                         path="/app/alertas/exportar-csv" cliente-select="alerta-filtro-cliente"
                                         descricao="Um alerta por linha (sem a aba de resumo)." />
                    </x-export-menu>
                    <button id="btn-recalcular" class="alertas-header-action inline-flex items-center justify-center gap-2 px-4 py-2 bg-gray-800 text-white hover:bg-gray-700 rounded text-sm font-medium transition-colors">
                        <svg id="recalcular-icon" class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/>
                        </svg>
                        <svg id="recalcular-spinner" class="hidden animate-spin w-4 h-4" fill="none" viewBox="0 0 24 24">
                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path>
                        </svg>
                        <span class="hidden sm:inline">Recalcular</span>
                        <span class="sm:hidden">Atualizar</span>
                    </button>
                </div>
            </div>
        </div>

        {{-- KPI Cards --}}
        <div class="bg-white rounded border border-gray-300 overflow-hidden mb-6 sm:mb-8">
            <div class="bg-gray-50 px-4 py-2 border-b border-gray-200">
                <div class="flex items-center justify-between gap-3">
                    <span class="text-[10px] font-semibold text-gray-500 uppercase tracking-widest">Resumo de Alertas</span>
                    <span id="kpi-novos-hoje" class="whitespace-nowrap hidden px-2 py-0.5 rounded text-[10px] font-bold uppercase tracking-wide text-white" style="background-color: #374151"></span>
                </div>
            </div>
            {{-- Materialidade: valor fiscal em risco (o número que o contador leva ao cliente) --}}
            <div id="kpi-valor-risco-wrapper" class="hidden px-4 sm:px-6 py-3 border-b border-gray-200 flex items-center gap-3" style="background-color:var(--ui-tint-red-bg)">
                <svg class="w-5 h-5 flex-shrink-0" style="color:var(--ui-tint-red-text)" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                <div class="min-w-0">
                    <p class="text-[10px] font-semibold uppercase tracking-wide" style="color:var(--ui-tint-red-text)">Valor fiscal em risco</p>
                    <p class="text-xl sm:text-2xl font-bold" style="color:var(--ui-tint-red-text)" id="kpi-valor-risco">R$ 0,00</p>
                </div>
                <p class="text-[11px] text-gray-500 ml-auto hidden sm:block max-w-[280px] text-right">Soma da exposição a glosa de crédito (fornecedores irregulares + certidões positivas), na janela de decadência.</p>
            </div>
            <div class="grid grid-cols-2 lg:grid-cols-4 divide-x divide-y lg:divide-y-0 divide-gray-200">
                <div id="kpi-total" class="alertas-kpi-card p-4 sm:p-6 cursor-pointer hover:bg-gray-50/50 transition-colors" data-filtro-severidade="">
                    <p class="text-[10px] font-semibold text-gray-400 uppercase tracking-wide mb-1 sm:mb-2">Total de Alertas</p>
                    <p class="text-lg sm:text-xl font-bold text-gray-900" id="kpi-total-valor">
                        <span class="alerta-skeleton inline-block w-12 h-7 sm:h-9">&nbsp;</span>
                    </p>
                    <p class="text-[11px] text-gray-500 mt-1">Todos os alertas ativos no monitoramento.</p>
                </div>
                <div id="kpi-alta" class="alertas-kpi-card p-4 sm:p-6 cursor-pointer hover:bg-gray-50/50 transition-colors" data-filtro-severidade="alta">
                    <div class="flex items-center gap-2 mb-1 sm:mb-2">
                        <span class="w-2 h-2 rounded-full" style="background-color: #dc2626"></span>
                        <p class="text-[10px] font-semibold text-gray-400 uppercase tracking-wide">Alta Severidade</p>
                    </div>
                    <p class="text-lg sm:text-xl font-bold text-gray-900" id="kpi-alta-valor">
                        <span class="alerta-skeleton inline-block w-12 h-7 sm:h-9">&nbsp;</span>
                    </p>
                    <p class="text-[11px] text-gray-500 mt-1">Pendências com maior risco operacional.</p>
                </div>
                <div id="kpi-media" class="alertas-kpi-card p-4 sm:p-6 cursor-pointer hover:bg-gray-50/50 transition-colors" data-filtro-severidade="media">
                    <div class="flex items-center gap-2 mb-1 sm:mb-2">
                        <span class="w-2 h-2 rounded-full" style="background-color: #b45309"></span>
                        <p class="text-[10px] font-semibold text-gray-400 uppercase tracking-wide">Média Severidade</p>
                    </div>
                    <p class="text-lg sm:text-xl font-bold text-gray-900" id="kpi-media-valor">
                        <span class="alerta-skeleton inline-block w-12 h-7 sm:h-9">&nbsp;</span>
                    </p>
                    <p class="text-[11px] text-gray-500 mt-1">Exigem revisão e acompanhamento fiscal.</p>
                </div>
                <div id="kpi-baixa" class="alertas-kpi-card p-4 sm:p-6 cursor-pointer hover:bg-gray-50/50 transition-colors" data-filtro-severidade="baixa">
                    <div class="flex items-center gap-2 mb-1 sm:mb-2">
                        <span class="w-2 h-2 rounded-full" style="background-color: #9ca3af"></span>
                        <p class="text-[10px] font-semibold text-gray-400 uppercase tracking-wide">Baixa Severidade</p>
                    </div>
                    <p class="text-lg sm:text-xl font-bold text-gray-900" id="kpi-baixa-valor">
                        <span class="alerta-skeleton inline-block w-12 h-7 sm:h-9">&nbsp;</span>
                    </p>
                    <p class="text-[11px] text-gray-500 mt-1">Ocorrências informativas ou preventivas.</p>
                </div>
            </div>
        </div>

        {{-- Evolution Chart --}}
        <div id="alertas-evolucao-wrapper" class="bg-white rounded border border-gray-300 overflow-hidden mb-6 sm:mb-8">
            <div class="bg-gray-50 px-4 py-2 border-b border-gray-200">
                <h3 class="text-[10px] font-semibold text-gray-500 uppercase tracking-widest">Evolução de Alertas</h3>
                <p class="text-[11px] text-gray-400 mt-1">Últimas 12 semanas</p>
            </div>
            <div class="p-4 sm:p-5">
                {{-- Spinner + "Carregando..." saíram: o esqueleto gerado pelo `data-esqueleto-grafico`
                     ocupa a caixa exata do gráfico e diz mais do que um disco girando no vazio —
                     mostra a FORMA do que vem. Dois vocabulários de carregamento na mesma tela
                     (spinner aqui, esqueleto no resto) leem como bug. --}}
                <div id="alertas-evolucao-chart" class="h-64" data-esqueleto-grafico></div>
            </div>
        </div>

        {{-- Recorte por VERTICAL. Abre em "Todas" de propósito: a Central é o lugar onde nada pode
             se perder, e uma pré-seleção esconderia silenciosamente o alerta da outra ponta do
             negócio. Escolher uma vertical filtra a lista E reduz a fila de abas às classes que
             ela tem — abas vazias competindo por espaço são o que fazia essa faixa transbordar no
             celular. As chaves são as de User::VISOES: a divisão do produto é a mesma da
             navegação (App\Support\Alertas\CatalogoAlertas). --}}
        <div class="mb-3 sm:mb-4 flex flex-wrap items-center gap-2">
            <span class="text-[10px] font-semibold text-gray-400 uppercase tracking-wide">Área</span>
            <div class="inline-flex items-stretch gap-1 p-1 bg-white border border-gray-300 rounded" role="group" aria-label="Área do negócio" id="alertas-verticais">
                <button type="button" data-alerta-vertical="todas" class="visao-chip visao-chip--ativa" aria-pressed="true">Todas</button>
                @foreach(\App\Support\Alertas\CatalogoAlertas::verticais() as $__v => $__vLabel)
                    <button type="button" data-alerta-vertical="{{ $__v }}" class="visao-chip" aria-pressed="false">{{ $__vLabel }}</button>
                @endforeach
            </div>
        </div>

        {{-- Category Tabs — geradas do catálogo. Antes eram seis <button> escritos à mão, e a
             lista de tipos de cada uma vivia num literal no JS: era essa cópia que deixava a
             família `processo_*` inteira sem aba. --}}
        <div class="alertas-tabs-shell mb-4 sm:mb-6">
            <div class="border-b border-gray-200">
                <nav class="-mb-px flex space-x-4 sm:space-x-8 overflow-x-auto scrollbar-hide" aria-label="Categorias de Alertas" id="alertas-tabs-nav">
                    <button data-alerta-tab="todos" class="alerta-tab active border-gray-800 text-gray-900 whitespace-nowrap py-3 sm:py-4 px-1 border-b-2 font-medium text-sm flex items-center gap-2">
                        Todos
                        <span id="tab-badge-todos" class="hidden inline-flex items-center justify-center min-w-[20px] h-5 px-1.5 rounded text-[10px] font-bold uppercase tracking-wide text-white" style="background-color: #374151"></span>
                    </button>
                    @foreach(\App\Support\Alertas\CatalogoAlertas::CLASSES as $__classe => $__meta)
                        <button data-alerta-tab="{{ $__classe }}" class="alerta-tab border-transparent text-gray-500 hover:text-gray-700 hover:border-gray-300 whitespace-nowrap py-3 sm:py-4 px-1 border-b-2 font-medium text-sm flex items-center gap-2">
                            {{ $__meta['label'] }}
                            <span id="tab-badge-{{ $__classe }}" class="hidden inline-flex items-center justify-center min-w-[20px] h-5 px-1.5 rounded text-[10px] font-bold uppercase tracking-wide text-white"></span>
                        </button>
                    @endforeach
                </nav>
            </div>
            <p class="mt-1.5 pr-1 text-right text-[10px] font-medium uppercase tracking-wide text-gray-400 sm:hidden">Deslize para ver mais categorias →</p>
        </div>

        {{-- Taxonomia para o JS. Vem do catálogo em vez de um literal duplicado aqui. --}}
        <script type="application/json" id="alertas-taxonomia">{!! json_encode([
            'classes' => \App\Support\Alertas\CatalogoAlertas::mapaClasseTipos(),
            'verticais' => \App\Support\Alertas\CatalogoAlertas::mapaVerticalTipos(),
            'classesPorVertical' => collect(\App\Models\User::VISOES)
                ->mapWithKeys(fn ($v) => [$v => array_keys(\App\Support\Alertas\CatalogoAlertas::classesDaVertical($v))])
                ->all(),
        ]) !!}</script>

        {{-- Filters (simplified) --}}
        <div id="alertas-filtros" class="bg-white rounded border border-gray-300 overflow-hidden mb-6 sm:mb-8" data-mobile-filters data-mobile-filters-native>
            <button type="button" id="alertas-filtros-toggle" class="alertas-filtros-toggle" aria-expanded="false" aria-controls="alertas-filtros-conteudo">
                <span class="inline-flex items-center gap-2">
                    Filtros
                    <span id="alertas-filtros-count" class="hidden min-w-5 h-5 items-center justify-center rounded px-1.5 text-[10px] font-bold text-white" style="background-color:#374151"></span>
                </span>
                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="m6 9 6 6 6-6"/></svg>
            </button>
            <div id="alertas-filtros-conteudo" class="alertas-filtros-conteudo">
            <div class="alertas-filtros-cabecalho bg-gray-50 px-4 py-2 border-b border-gray-200">
                <span class="text-[10px] font-semibold text-gray-500 uppercase tracking-widest">Filtros</span>
            </div>
            <div class="p-4 sm:p-5">
            <div class="flex flex-col sm:flex-row flex-wrap items-stretch sm:items-end gap-3">
                {{-- Busca textual (CNPJ, razão social, cliente, título) --}}
                <div class="flex-1 min-w-[200px] basis-full sm:basis-auto">
                    <label for="alerta-filtro-busca" class="block text-[10px] font-semibold text-gray-400 uppercase tracking-wide mb-1">Buscar</label>
                    <div class="relative">
                        <svg class="w-4 h-4 text-gray-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                        <input id="alerta-filtro-busca" type="text" placeholder="CNPJ, razão social, cliente…" class="w-full pl-9 pr-3 py-2 rounded border border-gray-300 bg-white text-gray-700 text-sm focus:outline-none focus:ring-1 focus:ring-gray-400 focus:border-gray-400">
                    </div>
                </div>

                {{-- Ordenação --}}
                <div class="flex-1 min-w-[130px]">
                    <label for="alerta-filtro-ordem" class="block text-[10px] font-semibold text-gray-400 uppercase tracking-wide mb-1">Ordenar por</label>
                    <select id="alerta-filtro-ordem" class="w-full px-3 py-2 rounded border border-gray-300 bg-white text-gray-700 text-sm focus:outline-none focus:ring-1 focus:ring-gray-400 focus:border-gray-400">
                        <option value="">Severidade</option>
                        <option value="risco">Valor em risco (R$)</option>
                        <option value="prazo">Prazo (vencimento)</option>
                    </select>
                </div>

                {{-- Severidade --}}
                <div class="flex-1 min-w-[120px]">
                    <label for="alerta-filtro-severidade" class="block text-[10px] font-semibold text-gray-400 uppercase tracking-wide mb-1">Severidade</label>
                    <select id="alerta-filtro-severidade" class="w-full px-3 py-2 rounded border border-gray-300 bg-white text-gray-700 text-sm focus:outline-none focus:ring-1 focus:ring-gray-400 focus:border-gray-400">
                        <option value="">Todas</option>
                        <option value="alta">Alta</option>
                        <option value="media">Média</option>
                        <option value="baixa">Baixa</option>
                    </select>
                </div>

                {{-- Cliente --}}
                <div class="flex-1 min-w-[160px]">
                    <label for="alerta-filtro-cliente" class="block text-[10px] font-semibold text-gray-400 uppercase tracking-wide mb-1">Cliente</label>
                    <select id="alerta-filtro-cliente" class="w-full px-3 py-2 rounded border border-gray-300 bg-white text-gray-700 text-sm focus:outline-none focus:ring-1 focus:ring-gray-400 focus:border-gray-400">
                        <option value="">Todos os Clientes</option>
                        @foreach($clientes ?? [] as $cliente)
                            <option value="{{ $cliente->id }}">{{ $cliente->razao_social }}</option>
                        @endforeach
                    </select>
                </div>

                {{-- Status --}}
                <div class="flex-1 min-w-[120px]">
                    <label for="alerta-filtro-status" class="block text-[10px] font-semibold text-gray-400 uppercase tracking-wide mb-1">Status</label>
                    <select id="alerta-filtro-status" class="w-full px-3 py-2 rounded border border-gray-300 bg-white text-gray-700 text-sm focus:outline-none focus:ring-1 focus:ring-gray-400 focus:border-gray-400">
                        <option value="ativo">Ativos</option>
                        <option value="visto">Vistos</option>
                        <option value="resolvido">Resolvidos</option>
                        <option value="ignorado">Ignorados</option>
                        <option value="">Todos</option>
                    </select>
                </div>

                {{-- Botao Filtrar --}}
                <div class="flex-shrink-0">
                    <button id="btn-filtrar-alertas" class="filtro-acao w-full sm:w-auto px-5 py-2 bg-gray-800 text-white text-sm font-medium rounded hover:bg-gray-700 transition-colors">
                        Filtrar
                    </button>
                </div>
            </div>
            </div>
            </div>
        </div>

        {{-- Barra de ações em lote (aparece quando há seleção) --}}
        <div id="alertas-bulk-bar" class="hidden fixed bottom-0 left-0 right-0 z-40 bg-white border-t border-gray-300 shadow-lg px-4 py-3">
            {{-- Centrada de propósito: a barra é `position: fixed`, logo relativa à VIEWPORT e não
                 ao shell — em `w-full` o contador de selecionados cairia debaixo do rail de 64px. --}}
            <div class="alertas-bulk-inner max-w-5xl mx-auto flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                <span class="text-sm text-gray-700"><span id="alertas-bulk-count" class="font-semibold">0</span> <span id="alertas-bulk-label">selecionados</span></span>
                <div class="alertas-bulk-actions flex items-center gap-2">
                    <button data-bulk="resolvido" class="alerta-bulk-action inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold text-white rounded" style="background-color:#047857" title="Marcar como resolvido. Se o problema ainda aparecer nos próximos dados, o alerta reaparece.">Resolver</button>
                    <button data-bulk="visto" class="alerta-bulk-action inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold text-white bg-gray-800 rounded hover:bg-gray-700" title="Marcar como visto (sem resolver).">Marcar visto</button>
                    <button data-bulk="ignorado" class="alerta-bulk-action inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold text-gray-700 bg-white border border-gray-300 rounded hover:bg-gray-50" title="Dispensar permanentemente. Não reaparece mesmo que o problema persista.">Ignorar</button>
                    <button id="alertas-bulk-clear" class="px-3 py-1.5 text-xs font-medium text-gray-500 hover:text-gray-800">Limpar</button>
                </div>
            </div>
        </div>

        {{-- Alert List --}}
        <div id="alertas-lista" class="">
            {{-- Skeleton loading --}}
            <div class="space-y-2" id="alertas-skeleton">
                @for($i = 0; $i < 5; $i++)
                <div class="bg-white rounded border border-gray-300 px-4 py-3">
                    <div class="flex items-center gap-2">
                        <div class="alerta-skeleton w-2.5 h-2.5 rounded-full">&nbsp;</div>
                        <div class="alerta-skeleton h-4 w-48">&nbsp;</div>
                        <div class="ml-auto alerta-skeleton h-4 w-20">&nbsp;</div>
                    </div>
                </div>
                @endfor
            </div>
        </div>

        {{-- Pagination --}}
        <div id="alertas-paginacao" class="mt-4 sm:mt-6 hidden border-t border-gray-300 px-4 py-3"></div>

    </div>
</div>

{{-- Overlay "baixando documento" dos exports inline (PDF · XLSX · CSV no header) --}}
<x-download-overlay id="download-overlay-alertas" texto="Gerando relatório…" />

<script src="/js/apexcharts.min.js"></script>
<script>
(function() {
    'use strict';

    // ─── State ────────────────────────────────────────────────
    var resumoData = @json($resumo ?? []);
    var alertasData = null;
    var evolucaoChart = null;
    var filtros = { severidade: '', cliente_id: '', status: 'ativo', busca: '', ordem: '' };
    var tabAtual = 'todos';
    var verticalAtual = 'todas';
    var paginaAtual = 1;
    var isRecalculando = false;
    var expandedAlerts = {};

    // Taxonomia vinda do CATÁLOGO (App\Support\Alertas\CatalogoAlertas), não de um literal aqui.
    // O literal antigo era a terceira cópia da classificação: listava cinco tipos que nenhum
    // gerador emite e omitia dezoito que emite — entre eles todos os `processo_*`, que por isso
    // não tinham aba e só apareciam em "Todos".
    var taxonomia = (function () {
        try {
            var el = document.getElementById('alertas-taxonomia');
            return el ? JSON.parse(el.textContent || '{}') : {};
        } catch (_) {
            return {};
        }
    })();

    var tabTipos = Object.assign({ todos: null }, taxonomia.classes || {});
    var verticalTipos = taxonomia.verticais || {};
    var classesPorVertical = taxonomia.classesPorVertical || {};

    // ─── Helpers ──────────────────────────────────────────────

    function escapeHtml(str) {
        if (str === null || str === undefined) return '';
        var s = String(str);
        var map = { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' };
        return s.replace(/[&<>"']/g, function(m) { return map[m]; });
    }

    function formatarMoeda(val) {
        if (val === null || val === undefined) return 'R$ 0,00';
        return new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL' }).format(val);
    }

    function formatarData(dateStr) {
        if (!dateStr) return '-';
        var d = new Date(dateStr);
        if (isNaN(d.getTime())) return escapeHtml(dateStr);
        return d.toLocaleDateString('pt-BR', { day: '2-digit', month: '2-digit', year: 'numeric' });
    }

    function formatCnpj(cnpj) {
        if (!cnpj) return '-';
        var c = String(cnpj).replace(/\D/g, '');
        if (c.length === 14) {
            return c.replace(/(\d{2})(\d{3})(\d{3})(\d{4})(\d{2})/, '$1.$2.$3/$4-$5');
        }
        if (c.length === 11) {
            return c.replace(/(\d{3})(\d{3})(\d{3})(\d{2})/, '$1.$2.$3-$4');
        }
        return escapeHtml(cnpj);
    }

    function profileLink(type, id, label) {
        if (!id) return escapeHtml(label || '-');
        var url = type === 'cliente' ? '/app/cliente/' + id : '/app/participante/' + id;
        return '<a href="' + url + '" data-link class="text-gray-900 hover:text-gray-600 hover:underline font-medium">' + escapeHtml(label || 'Ver perfil') + '</a>';
    }

    function formatarDataHora(dateStr) {
        if (!dateStr) return '-';
        var d = new Date(dateStr);
        if (isNaN(d.getTime())) return escapeHtml(dateStr);
        return d.toLocaleDateString('pt-BR', { day: '2-digit', month: '2-digit', year: 'numeric' }) + ' ' + d.toLocaleTimeString('pt-BR', { hour: '2-digit', minute: '2-digit' });
    }

    function severidadeBadge(sev) {
        var colors = {
            alta: '#dc2626',
            media: '#b45309',
            baixa: '#9ca3af'
        };
        var label = { alta: 'Alta', media: 'Média', baixa: 'Baixa' };
        var color = colors[sev] || '#9ca3af';
        var lbl = label[sev] || escapeHtml(sev);
        return '<span class="whitespace-nowrap px-2 py-0.5 rounded text-[10px] font-bold uppercase tracking-wide text-white" style="background-color: ' + color + '">' + escapeHtml(lbl) + '</span>';
    }

    function severidadeDot(sev) {
        var colors = { alta: '#dc2626', media: '#b45309', baixa: '#9ca3af' };
        var color = colors[sev] || '#9ca3af';
        return '<span class="w-2.5 h-2.5 rounded-full flex-shrink-0" style="background-color: ' + color + '"></span>';
    }

    /**
     * Badge da classe do alerta, resolvida pelo TIPO no catálogo.
     *
     * Antes lia a coluna `categoria` do registro contra um mapa de três rótulos: alerta de
     * processo caía fora do mapa e o badge mostrava a chave crua ("monitoramento") para o
     * usuário, e `fornecedor_irregular` (gravado como `compliance`) contradizia a aba em que
     * estava. Uma fonte só, pela mesma chave que decide a aba.
     */
    function classeBadge(tipo) {
        var classe = 'conta';
        Object.keys(taxonomia.classes || {}).forEach(function (c) {
            if ((taxonomia.classes[c] || []).indexOf(tipo) !== -1) classe = c;
        });

        var botao = document.querySelector('.alerta-tab[data-alerta-tab="' + classe + '"]');
        var label = botao ? botao.textContent.trim().replace(/\s*\d+$/, '') : classe;
        var cores = @json(collect(\App\Support\Alertas\CatalogoAlertas::CLASSES)->map(fn ($m) => $m['cor'])->all());

        return '<span class="whitespace-nowrap px-2 py-0.5 rounded text-[10px] font-bold uppercase tracking-wide text-white" style="background-color: ' + (cores[classe] || '#374151') + '">' + escapeHtml(label) + '</span>';
    }

    async function fetchJson(url, options) {
        options = options || {};
        var headers = Object.assign({
            'X-Requested-With': 'XMLHttpRequest',
            'Accept': 'application/json'
        }, options.headers || {});
        var r = await fetch(url, Object.assign({}, options, { headers: headers }));
        if (!r.ok) throw new Error('Erro na requisição: ' + r.status);
        return r.json();
    }

    async function postJson(url, body) {
        return fetchJson(url, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
            },
            body: JSON.stringify(body)
        });
    }

    // ─── Render KPIs ──────────────────────────────────────────

    /**
     * Reprojeta o resumo sobre a vertical escolhida.
     *
     * `obterResumo()` conta o acervo INTEIRO — e tem de continuar contando, porque é ele que
     * alimenta o sino da sidebar e o KPI do dashboard. Mas deixar os tiles em 34 enquanto a aba
     * diz 1 é a mesma mentira que o badge de aba cometia antes: o número anunciado não é o que a
     * tela entrega.
     *
     * Recontado no cliente porque a lista completa já veio nesta requisição — pedir um segundo
     * resumo ao servidor a cada clique num filtro de recorte seria round-trip por nada.
     *
     * `novos_hoje` e `ultima_atualizacao` NÃO são reprojetados: falam do acervo, não do recorte.
     */
    function resumoDaVertical(resumo) {
        if (!resumo || verticalAtual === 'todas' || !alertasData || !alertasData.data) return resumo;

        var doRecorte = filterByVertical(alertasData.data);
        var porSeveridade = { alta: 0, media: 0, baixa: 0 };
        var risco = 0;

        doRecorte.forEach(function (a) {
            if (porSeveridade[a.severidade] !== undefined) porSeveridade[a.severidade]++;
            risco += Number(a.valor_risco || 0);
        });

        return Object.assign({}, resumo, {
            total_ativos: doRecorte.length,
            por_severidade: porSeveridade,
            valor_risco_total: risco
        });
    }

    function renderKpis(resumo) {
        if (!resumo) return;
        resumo = resumoDaVertical(resumo);

        var totalEl = document.getElementById('kpi-total-valor');
        var altaEl = document.getElementById('kpi-alta-valor');
        var mediaEl = document.getElementById('kpi-media-valor');
        var baixaEl = document.getElementById('kpi-baixa-valor');
        var novosEl = document.getElementById('kpi-novos-hoje');
        var atualizacaoEl = document.getElementById('alerta-ultima-atualizacao');

        if (totalEl) totalEl.textContent = resumo.total_ativos || 0;
        if (altaEl) altaEl.textContent = (resumo.por_severidade && resumo.por_severidade.alta) || 0;
        if (mediaEl) mediaEl.textContent = (resumo.por_severidade && resumo.por_severidade.media) || 0;
        if (baixaEl) baixaEl.textContent = (resumo.por_severidade && resumo.por_severidade.baixa) || 0;

        if (novosEl) {
            var novos = resumo.novos_hoje || 0;
            if (novos > 0) {
                novosEl.textContent = '+' + novos + ' novos hoje';
                novosEl.classList.remove('hidden');
            } else {
                novosEl.classList.add('hidden');
            }
        }

        if (atualizacaoEl && resumo.ultima_atualizacao) {
            atualizacaoEl.textContent = 'Última atualização ' + formatarDataHora(resumo.ultima_atualizacao);
            atualizacaoEl.classList.remove('hidden');
        }

        // Materialidade: só exibe a faixa quando há valor em risco (> 0).
        var riscoWrap = document.getElementById('kpi-valor-risco-wrapper');
        var riscoEl = document.getElementById('kpi-valor-risco');
        var valorRisco = Number(resumo.valor_risco_total || 0);
        if (riscoWrap && riscoEl) {
            if (valorRisco > 0) {
                riscoEl.textContent = formatarMoeda(valorRisco);
                riscoWrap.classList.remove('hidden');
            } else {
                riscoWrap.classList.add('hidden');
            }
        }
    }

    // ─── Evolution Chart ──────────────────────────────────────

    async function loadEvolucao() {
        var container = document.getElementById('alertas-evolucao-chart');
        if (!container) return;

        // Aguardar a animação do wrapper terminar antes de renderizar
        var wrapper = document.getElementById('alertas-evolucao-wrapper');
        if (wrapper) {
            await new Promise(function(resolve) {
                // Se a animação já terminou (elemento visível e sem animação pendente), seguir
                var animations = wrapper.getAnimations ? wrapper.getAnimations() : [];
                if (animations.length === 0) {
                    resolve();
                } else {
                    Promise.all(animations.map(function(a) { return a.finished; })).then(resolve).catch(resolve);
                }
            });
        }

        // Aguardar ApexCharts carregar (SPA carrega scripts externos de forma assíncrona)
        var tentativas = 0;
        while (typeof ApexCharts === 'undefined' && tentativas < 50) {
            await new Promise(function(r) { setTimeout(r, 100); });
            tentativas++;
        }
        if (typeof ApexCharts === 'undefined') {
            container.innerHTML = '<div class="flex items-center justify-center h-full text-gray-500 text-sm">Erro ao carregar gráfico</div>';
            return;
        }

        try {
            var data = await fetchJson('/app/alertas/evolucao');
            if (!data || !data.categorias || !data.series || data.categorias.length === 0) {
                container.innerHTML = '<div class="flex items-center justify-center h-full text-gray-400 text-sm">Sem dados para exibir</div>';
                return;
            }

            // Verificar se todas as séries têm apenas zeros
            var temDados = data.series.some(function(s) {
                return s.data.some(function(v) { return v > 0; });
            });
            if (!temDados) {
                container.innerHTML = '<div class="flex items-center justify-center h-full text-gray-400 text-sm">Sem alertas nas últimas 12 semanas</div>';
                return;
            }

            if (evolucaoChart) {
                evolucaoChart.destroy();
                evolucaoChart = null;
            }

            var options = {
                chart: {
                    type: 'bar',
                    height: 256,
                    stacked: true,
                    toolbar: { show: false },
                    fontFamily: 'inherit',
                    animations: { enabled: true, easing: 'easeinout', speed: 600 }
                },
                plotOptions: {
                    bar: { horizontal: false, columnWidth: '55%', borderRadius: 4 }
                },
                dataLabels: { enabled: false },
                stroke: { show: true, width: 2, colors: ['transparent'] },
                xaxis: {
                    categories: data.categorias,
                    labels: { style: { fontSize: '11px', colors: '#6b7280' } }
                },
                yaxis: {
                    labels: { style: { fontSize: '11px', colors: '#6b7280' } }
                },
                fill: { opacity: 1 },
                tooltip: {
                    y: { formatter: function(val) { return val + ' alertas'; } }
                },
                colors: data.series.map(function(s) { return s.color || '#374151'; }),
                series: data.series.map(function(s) {
                    return { name: s.name, data: s.data };
                }),
                legend: {
                    position: 'top',
                    horizontalAlign: 'right',
                    fontSize: '12px',
                    labels: { colors: '#6b7280' },
                    offsetY: -4,
                    itemMargin: { horizontal: 12, vertical: 8 }
                },
                grid: {
                    borderColor: '#e5e7eb',
                    strokeDashArray: 4
                },
                responsive: [{
                    breakpoint: 640,
                    options: {
                        chart: { height: 200 },
                        plotOptions: { bar: { columnWidth: '70%' } },
                        legend: { position: 'bottom', horizontalAlign: 'center' }
                    }
                }]
            };

            evolucaoChart = new ApexCharts(container, options);
            evolucaoChart.render().then(function() {
                // Forçar recalculo de dimensões após render completo
                requestAnimationFrame(function() {
                    window.dispatchEvent(new Event('resize'));
                });
            });
        } catch (e) {
            container.innerHTML = '<div class="flex items-center justify-center h-full text-gray-500 text-sm">Erro ao carregar gráfico</div>';
        }
    }

    // ─── Load Alertas ─────────────────────────────────────────

    async function loadAlertas(page) {
        page = page || 1;
        paginaAtual = page;
        var listaEl = document.getElementById('alertas-lista');
        if (!listaEl) return;

        limparSelecaoLote(); // reset seleção a cada carga (ids podem sair da lista)
        listaEl.innerHTML = renderSkeleton();

        var params = new URLSearchParams();
        if (filtros.severidade) params.append('severidade', filtros.severidade);
        if (filtros.cliente_id) params.append('cliente_id', filtros.cliente_id);
        if (filtros.status) params.append('status', filtros.status);
        if (filtros.busca) params.append('busca', filtros.busca);
        if (filtros.ordem) params.append('ordem', filtros.ordem);
        params.append('page', page);

        try {
            var data = await fetchJson('/app/alertas/dados?' + params.toString());
            alertasData = data;

            if (!data || !data.data || data.data.length === 0) {
                listaEl.innerHTML = renderEmptyState();
                var pagEl = document.getElementById('alertas-paginacao');
                if (pagEl) { pagEl.innerHTML = ''; pagEl.classList.add('hidden'); }
                updateTabBadges([]);
                return;
            }

            expandedAlerts = {};

            // Atualizar badges das tabs com contagem
            updateTabBadges(data.data);
            aplicarVerticalNasAbas();

            // Filtrar por vertical e depois por tab ativa
            var filtered = filterByTab(filterByVertical(data.data));

            if (filtered.length === 0) {
                listaEl.innerHTML = renderEmptyStateTab();
            } else {
                listaEl.innerHTML = renderAlertasList(filtered);
            }

            renderPaginacao(data);
            setupAlertaActions();
            setupExpandToggle();
            setupBulkSelection();
        } catch (e) {
            listaEl.innerHTML = '<div class="bg-white rounded border border-gray-300 p-6 text-center text-sm text-gray-500">Erro ao carregar alertas. Tente novamente.</div>';
        }
    }

    // ─── Tab Helpers ───────────────────────────────────────────

    /**
     * Recorte por vertical. Aplicado ANTES da aba e antes das contagens: o badge de cada aba tem
     * de refletir o que a vertical escolhida mostra, senão a aba anuncia 12 e entrega 3.
     */
    function filterByVertical(alertas) {
        if (verticalAtual === 'todas' || !verticalTipos[verticalAtual]) return alertas;
        var tipos = verticalTipos[verticalAtual];
        return alertas.filter(function(a) {
            return tipos.indexOf(a.tipo) !== -1;
        });
    }

    function filterByTab(alertas) {
        if (tabAtual === 'todos' || !tabTipos[tabAtual]) return alertas;
        var tipos = tabTipos[tabAtual];
        return alertas.filter(function(a) {
            return tipos.indexOf(a.tipo) !== -1;
        });
    }

    /**
     * Esconde as abas que a vertical não tem e, se a aba ativa for uma delas, volta para "Todos" —
     * ficar numa aba invisível deixaria a tela vazia sem dizer por quê.
     */
    function aplicarVerticalNasAbas() {
        var permitidas = verticalAtual === 'todas' ? null : (classesPorVertical[verticalAtual] || []);

        document.querySelectorAll('.alerta-tab').forEach(function (btn) {
            var tab = btn.getAttribute('data-alerta-tab');
            var visivel = tab === 'todos' || !permitidas || permitidas.indexOf(tab) !== -1;
            btn.classList.toggle('hidden', !visivel);
        });

        if (permitidas && tabAtual !== 'todos' && permitidas.indexOf(tabAtual) === -1) {
            selecionarTab('todos');
        }
    }

    function selecionarTab(tab) {
        tabAtual = tab;
        document.querySelectorAll('.alerta-tab').forEach(function (btn) {
            var ativa = btn.getAttribute('data-alerta-tab') === tab;
            btn.classList.toggle('active', ativa);
            btn.classList.toggle('border-gray-800', ativa);
            btn.classList.toggle('text-gray-900', ativa);
            btn.classList.toggle('border-transparent', !ativa);
            btn.classList.toggle('text-gray-500', !ativa);
        });
    }

    function updateTabBadges(alertas) {
        var counts = {};
        alertas = filterByVertical(alertas);
        var totalCount = alertas.length;

        Object.keys(tabTipos).forEach(function(tab) {
            if (tab === 'todos') {
                counts[tab] = totalCount;
            } else {
                var tipos = tabTipos[tab];
                counts[tab] = alertas.filter(function(a) {
                    return tipos.indexOf(a.tipo) !== -1;
                }).length;
            }
        });

        Object.keys(counts).forEach(function(tab) {
            var badge = document.getElementById('tab-badge-' + tab);
            if (!badge) return;

            var count = counts[tab];
            if (count > 0) {
                badge.textContent = count;
                badge.classList.remove('hidden');
                // Cor do badge baseada na tab
                badge.className = 'inline-flex items-center justify-center min-w-[20px] h-5 px-1.5 rounded text-[10px] font-bold uppercase tracking-wide text-white';
                if (tab === 'todos') {
                    badge.style.backgroundColor = '#374151';
                } else if (count > 0) {
                    // Verificar severidade máxima dos alertas desta tab
                    var tabAlertas = tab === 'todos' ? alertas : alertas.filter(function(a) { return tabTipos[tab].indexOf(a.tipo) !== -1; });
                    var temAlta = tabAlertas.some(function(a) { return a.severidade === 'alta'; });
                    var temMedia = tabAlertas.some(function(a) { return a.severidade === 'media'; });
                    if (temAlta) {
                        badge.style.backgroundColor = '#dc2626';
                    } else if (temMedia) {
                        badge.style.backgroundColor = '#b45309';
                    } else {
                        badge.style.backgroundColor = '#9ca3af';
                    }
                }
            } else {
                badge.classList.add('hidden');
            }
        });
    }

    function renderAlertasList(alertas) {
        // Agrupar alertas pelo tipo
        var grouped = {};
        var groupOrder = [];
        alertas.forEach(function(a) {
            var tipo = a.tipo || 'outros';
            if (!grouped[tipo]) {
                grouped[tipo] = [];
                groupOrder.push(tipo);
            }
            grouped[tipo].push(a);
        });

        var html = '<div class="bg-white rounded border border-gray-300 overflow-hidden">';
        groupOrder.forEach(function(tipo) {
            var items = grouped[tipo];
            var primeiro = items[0];
            var maxSev = getMaxSeveridade(items);
            var totalAfetados = items.reduce(function(sum, a) { return sum + (a.total_afetados || 0); }, 0);

            html += '<div class="border-b border-gray-100 last:border-b-0">';
            html += '<div class="px-4 py-3 cursor-pointer hover:bg-gray-50/50 transition-colors alerta-grupo-header" data-tipo="' + escapeHtml(tipo) + '">';
            html += '<div class="alertas-grupo-linha flex items-center justify-between">';
            html += '<div class="flex items-center gap-2 min-w-0">';
            html += severidadeDot(maxSev);
            html += '<h3 class="text-sm font-medium text-gray-900 truncate">' + escapeHtml(formatTipoLabel(tipo)) + '</h3>';
            html += '<span class="hidden sm:inline-flex">' + classeBadge(primeiro.tipo) + '</span>';
            var clienteGrupo = clienteComumDoGrupo(items);
            if (clienteGrupo) {
                html += '<span class="hidden sm:inline text-xs text-gray-400 truncate">— ' + escapeHtml(clienteGrupo) + '</span>';
            }
            html += '</div>';
            html += '<div class="alertas-grupo-meta flex items-center gap-2 flex-shrink-0">';
            if (items.length > 1) {
                html += '<span class="whitespace-nowrap px-2 py-0.5 rounded text-[10px] font-bold uppercase tracking-wide text-white" style="background-color: #374151">' + items.length + '</span>';
            }
            if (totalAfetados) {
                html += '<span class="alertas-grupo-afetados text-xs text-gray-500">' + totalAfetados + ' afetados</span>';
            }
            html += '<span class="alertas-grupo-severidade">' + severidadeBadge(maxSev) + '</span>';
            html += '<svg class="w-4 h-4 text-gray-400 transition-transform alerta-chevron" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>';
            html += '</div>';
            html += '</div>';
            html += '</div>';

            html += '<div class="alerta-grupo-conteudo hidden border-t border-gray-100">';
            items.forEach(function(a) {
                html += renderAlertaCard(a);
            });
            html += '</div>';
            html += '</div>';
        });
        html += '</div>';
        return html;
    }

    function renderEmptyStateTab() {
        // O rótulo da aba sai do DOM (que o catálogo gerou), não de um mapa paralelo aqui — o mapa
        // antigo já não conhecia as abas novas e mostraria a chave crua "processos" ao usuário.
        var botao = document.querySelector('.alerta-tab[data-alerta-tab="' + tabAtual + '"]');
        var label = tabAtual === 'todos'
            ? 'nenhuma categoria'
            : (botao ? botao.textContent.trim().replace(/\s*\d+$/, '') : tabAtual);

        var chipVertical = document.querySelector('#alertas-verticais [data-alerta-vertical="' + verticalAtual + '"]');
        var recorte = verticalAtual !== 'todas' && chipVertical
            ? ' na área ' + chipVertical.textContent.trim()
            : '';

        var html = '<div class="bg-white rounded border border-gray-300">';
        html += '<div class="flex flex-col items-center justify-center py-16 text-gray-400">';
        html += '<div class="w-12 h-12 bg-gray-100 rounded flex items-center justify-center mb-3">';
        html += '<svg class="w-6 h-6 text-gray-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>';
        html += '</div>';
        html += '<p class="text-sm font-medium text-gray-500 mb-1">Nenhum alerta em ' + escapeHtml(label) + escapeHtml(recorte) + '</p>';
        // Diz que o vazio pode ser do RECORTE, não do acervo: sem isso, filtrar por uma área sem
        // alerta parece "não tenho nada", quando há alertas logo ao lado.
        html += '<p class="text-xs text-gray-400">' + (recorte ? 'Pode haver alertas em outras áreas.' : 'Tudo certo nesta categoria.') + '</p>';
        html += '</div></div>';
        return html;
    }

    // A renderização "por tipo" foi removida em 2026-08-12: estava marcada como legada, não
    // tinha chamador nenhum e carregava uma QUARTA cópia da taxonomia (cinco categorias fixas
    // escritas à mão). Código morto que precisa ser atualizado junto do catálogo é passivo.

    // ─── Render: Por Cliente ──────────────────────────────────

    function renderAlertasPorCliente(alertas) {
        var grouped = {};
        alertas.forEach(function(a) {
            var key = a.cliente_id ? String(a.cliente_id) : 'sem_cliente';
            if (!grouped[key]) {
                grouped[key] = {
                    nome: (a.cliente && a.cliente.razao_social) || 'Sem cliente',
                    cnpj: (a.cliente && a.cliente.cnpj) || '',
                    alertas: []
                };
            }
            grouped[key].alertas.push(a);
        });

        var html = '<div class="space-y-2">';
        Object.keys(grouped).forEach(function(key) {
            var grupo = grouped[key];
            var items = grupo.alertas;
            var contagem = contarSeveridades(items);

            html += '<div class="bg-white rounded border border-gray-300 overflow-hidden">';
            html += '<div class="px-4 py-3 cursor-pointer hover:bg-gray-50 transition-colors alerta-grupo-header" data-cliente="' + escapeHtml(key) + '">';
            html += '<div class="flex items-center justify-between gap-2">';
            html += '<div class="flex items-center gap-2 min-w-0">';
            html += '<h3 class="text-sm font-medium text-gray-900 truncate">' + escapeHtml(grupo.nome) + '</h3>';
            if (grupo.cnpj) {
                html += '<span class="text-xs text-gray-400 hidden sm:inline">' + escapeHtml(grupo.cnpj) + '</span>';
            }
            html += '</div>';
            html += '<div class="flex items-center gap-2 flex-shrink-0">';
            if (contagem.alta > 0) {
                html += '<span class="flex items-center gap-1 text-xs"><span class="w-2 h-2 bg-red-500 rounded-full"></span>' + contagem.alta + '</span>';
            }
            if (contagem.media > 0) {
                html += '<span class="flex items-center gap-1 text-xs"><span class="w-2 h-2 bg-yellow-500 rounded-full"></span>' + contagem.media + '</span>';
            }
            if (contagem.baixa > 0) {
                html += '<span class="flex items-center gap-1 text-xs"><span class="w-2 h-2 bg-gray-400 rounded-full"></span>' + contagem.baixa + '</span>';
            }
            html += '<svg class="w-4 h-4 text-gray-400 transition-transform alerta-chevron" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>';
            html += '</div>';
            html += '</div>';
            html += '</div>';

            html += '<div class="alerta-grupo-conteudo hidden border-t border-gray-100">';
            items.forEach(function(a) {
                html += '<div class="flex items-center justify-between px-4 py-2.5 border-b border-gray-50 last:border-b-0 hover:bg-gray-50 cursor-pointer alerta-item-expand" data-alerta-id="' + a.id + '">';
                html += '<div class="flex items-center gap-2 min-w-0">';
                html += severidadeDot(a.severidade);
                html += '<span class="text-sm text-gray-900 truncate">' + escapeHtml(formatTipoLabel(a.tipo)) + '</span>';
                if (a.total_afetados) {
                    html += '<span class="text-xs text-gray-400">(' + a.total_afetados + ')</span>';
                }
                html += '</div>';
                html += '<div class="flex items-center gap-2 flex-shrink-0">';
                html += severidadeBadge(a.severidade);
                html += '</div>';
                html += '</div>';
                html += '<div class="alerta-detalhe-inline hidden" id="alerta-detalhe-' + a.id + '">';
                html += renderAlertaCard(a);
                html += '</div>';
            });
            html += '</div>';
            html += '</div>';
        });
        html += '</div>';
        return html;
    }

    // ─── Render: Alert Card ───────────────────────────────────

    // Razão social do cliente COMUM a todos os alertas do grupo (ou null se divergem/ausente).
    // Usado no cabeçalho dos grupos: "Situação Cadastral Irregular · Compliance — HIDRATOP".
    function clienteComumDoGrupo(items) {
        if (!items || !items.length) return null;
        var idRef = null;
        var nomeRef = null;
        for (var i = 0; i < items.length; i++) {
            var a = items[i];
            var nome = (a.cliente && a.cliente.razao_social) || null;
            if (!a.cliente_id || !nome) return null; // algum sem cliente → não é grupo de 1 cliente
            if (idRef === null) { idRef = a.cliente_id; nomeRef = nome; }
            else if (a.cliente_id !== idRef) return null; // clientes diferentes
        }
        return nomeRef;
    }

    // Chip do cliente ao qual o alerta se refere (só quando há cliente vinculado).
    // Alertas agregados por usuário (notas/importação/nunca_consultado) não têm cliente único.
    function clienteChip(alerta) {
        var nome = (alerta.cliente && alerta.cliente.razao_social) || null;
        if (!alerta.cliente_id || !nome) return '';
        var icone = '<svg class="w-3 h-3 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"/></svg>';
        return '<a href="/app/cliente/' + alerta.cliente_id + '" data-link onclick="event.stopPropagation()" ' +
            'class="inline-flex items-center gap-1 max-w-[220px] px-2 py-0.5 rounded text-[11px] font-medium text-gray-600 bg-gray-100 border border-gray-200 hover:bg-gray-200 transition-colors" ' +
            'title="Cliente: ' + escapeHtml(nome) + '">' +
            icone + '<span class="truncate">' + escapeHtml(nome) + '</span></a>';
    }

    // Chip de prazo/vencimento (só quando o alerta tem vence_em). Vermelho se vencido/≤7 dias.
    function prazoChip(alerta) {
        if (!alerta.vence_em) return '';
        var venc = new Date(alerta.vence_em + 'T00:00:00');
        if (isNaN(venc.getTime())) return '';
        var hoje = new Date(); hoje.setHours(0, 0, 0, 0);
        var dias = Math.round((venc - hoje) / 86400000);
        var texto, cor;
        if (dias < 0) { texto = 'Venceu em ' + venc.toLocaleDateString('pt-BR'); cor = '#b91c1c'; }
        else if (dias === 0) { texto = 'Vence hoje'; cor = '#b91c1c'; }
        else if (dias === 1) { texto = 'Vence em 1 dia'; cor = '#dc2626'; }
        else if (dias <= 7) { texto = 'Vence em ' + dias + ' dias'; cor = '#dc2626'; }
        else { texto = 'Vence em ' + dias + ' dias'; cor = '#b45309'; }
        var icone = '<svg class="w-3 h-3 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>';
        return '<span class="inline-flex items-center gap-1 px-2 py-0.5 rounded text-[11px] font-bold uppercase tracking-wide text-white" style="background-color:' + cor + '" title="' + texto + ' (' + venc.toLocaleDateString('pt-BR') + ')">' + icone + texto + '</span>';
    }

    function renderAlertaCard(alerta) {
        var html = '<div class="px-4 sm:px-5 py-4 border-b border-gray-100 last:border-b-0">';
        html += '<div class="flex flex-col sm:flex-row sm:items-start sm:justify-between gap-2 mb-3">';
        html += '<div class="min-w-0">';
        html += '<div class="flex flex-wrap items-center gap-2 mb-1">';
        html += '<input type="checkbox" class="alerta-bulk-check w-4 h-4 flex-shrink-0 accent-gray-700 cursor-pointer" data-id="' + alerta.id + '" onclick="event.stopPropagation()" title="Selecionar">';
        html += severidadeDot(alerta.severidade);
        html += '<span class="text-sm font-medium text-gray-900">' + escapeHtml(formatTipoLabel(alerta.tipo)) + '</span>';
        html += severidadeBadge(alerta.severidade);
        html += prazoChip(alerta);
        html += clienteChip(alerta);
        html += '</div>';
        html += '<p class="text-sm text-gray-600">' + escapeHtml(alerta.descricao || '') + '</p>';

        // Links para perfil (o cliente já aparece como chip no cabeçalho; aqui só o participante)
        var links = [];
        if (alerta.participante_id) {
            var pNome = (alerta.participante && alerta.participante.razao_social) || (alerta.detalhes && alerta.detalhes.razao_social) || 'Ver participante';
            links.push('<span class="inline-flex items-center gap-1"><svg class="w-3 h-3 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/></svg>' + profileLink('participante', alerta.participante_id, pNome) + '</span>');
        }
        var notaId = (alerta.detalhes && alerta.detalhes.nota_id) || alerta.nota_id || null;
        if (notaId) {
            links.push('<span class="inline-flex items-center gap-1"><svg class="w-3 h-3 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg><a href="' + getNotaUrl(notaId) + '" data-link class="text-gray-600 hover:text-gray-900 hover:underline">Abrir nota</a></span>');
        }
        if (links.length > 0) {
            html += '<div class="flex flex-wrap items-center gap-3 mt-1.5 text-xs text-gray-500">' + links.join('') + '</div>';
        }

        html += '</div>';
        html += '<div class="alertas-card-actions flex items-center gap-1 flex-shrink-0">';
        html += renderActionButtons(alerta);
        html += '</div>';
        html += '</div>';

        // Detail section
        html += renderDetalhes(alerta);

        html += '</div>';
        return html;
    }

    // ─── Render: Action Buttons ───────────────────────────────

    function renderActionButtons(alerta) {
        // Alerta já resolvido ou ignorado: sem ações de resolver/ignorar — só o estado + Reabrir.
        if (alerta.status === 'resolvido' || alerta.status === 'ignorado') {
            var resolvido = alerta.status === 'resolvido';
            var cor = resolvido ? '#047857' : '#9ca3af';
            var rotulo = resolvido ? 'Resolvido' : 'Ignorado';
            var icone = resolvido
                ? '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/>'
                : '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>';
            var out = '';
            out += '<span class="inline-flex items-center gap-1.5 px-2.5 py-1.5 text-xs font-semibold text-white rounded" style="background-color:' + cor + '">';
            out += '<svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">' + icone + '</svg>' + rotulo;
            out += '</span>';
            // Reabrir: volta o alerta para "ativo" (registra "reaberto" na auditoria).
            out += '<button class="alerta-action-btn inline-flex items-center gap-1 px-2.5 py-1.5 text-xs font-medium text-gray-600 bg-white border border-gray-300 rounded hover:bg-gray-50 transition-colors" data-alerta-id="' + alerta.id + '" data-action="ativo" title="Reabrir alerta (volta para ativo)">';
            out += '<svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>';
            out += '<span class="alerta-action-label hidden sm:inline">Reabrir</span>';
            out += '</button>';
            return out;
        }

        var html = '';
        // CTA inline (fonte: GuiaAlertaService.resumo, anexado em obterAlertas)
        if (alerta.guia && alerta.guia.cta_url && alerta.guia.cta_text) {
            html += '<a href="' + alerta.guia.cta_url + '" data-link class="alerta-cta-principal inline-flex items-center gap-1 px-3 py-1.5 text-xs font-semibold text-white bg-gray-800 rounded hover:bg-gray-700 transition-colors" title="' + escapeHtml(alerta.guia.cta_text) + '">';
            html += '<span>' + escapeHtml(alerta.guia.cta_text) + '</span>';
            html += '<svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M14 5l7 7m0 0l-7 7m7-7H3"/></svg>';
            html += '</a>';
        }
        html += '<a href="/app/alertas/' + alerta.id + '" data-link class="inline-flex items-center gap-1 px-3 py-1.5 text-xs font-medium text-gray-700 bg-white border border-gray-300 rounded hover:bg-gray-50 transition-colors" title="Ver detalhes e resolver">';
        html += '<span class="alerta-action-label hidden sm:inline">Saiba mais</span>';
        html += '<svg class="w-3.5 h-3.5 ml-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/></svg>';
        html += '</a>';
        html += '<button class="alerta-action-btn inline-flex items-center gap-1 px-2.5 py-1.5 text-xs font-medium text-gray-600 bg-white border border-gray-300 rounded hover:bg-gray-50 transition-colors" data-alerta-id="' + alerta.id + '" data-action="ignorado" title="Dispensar permanentemente (não reaparece mesmo que o problema persista)">';
        html += '<svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>';
        html += '<span class="alerta-action-label hidden sm:inline">Ignorar</span>';
        html += '</button>';
        html += '<button class="alerta-whatsapp-disabled inline-flex items-center gap-1 px-2.5 py-1.5 text-xs font-medium text-gray-400 bg-gray-100 rounded cursor-not-allowed opacity-60" disabled title="Em breve — integração WhatsApp">';
        html += '<svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"/></svg>';
        html += '<svg class="w-3 h-3 -ml-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/></svg>';
        html += '</button>';
        return html;
    }

    function getNotaUrl(notaId) {
        if (!notaId) return null;
        return '/app/notas/efd/' + notaId;
    }

    function renderNotaAction(notaId, label, compact) {
        var url = getNotaUrl(notaId);
        if (!url) return '';

        if (compact) {
            return '<a href="' + url + '" data-link class="inline-flex items-center gap-1 text-xs text-gray-700 hover:text-gray-900 hover:underline font-medium">' +
                '<svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>' +
                escapeHtml(label || 'Abrir Nota') +
                '</a>';
        }

        return '<a href="' + url + '" data-link class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-medium text-gray-700 bg-white border border-gray-300 rounded hover:bg-gray-50 transition-colors flex-shrink-0">' +
            '<svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>' +
            escapeHtml(label || 'Abrir Nota') +
            '</a>';
    }

    // ─── Render: Detail Tables ────────────────────────────────

    function renderDetalhes(alerta) {
        var detalhes = alerta.detalhes;
        if (!detalhes) return '';

        var tipo = alerta.tipo || '';
        var html = '<div class="mt-3">';

        if (tipo === 'notas_duplicadas' || tipo === 'notas_sem_participante' || tipo === 'notas_valor_zerado' || tipo === 'notas_sem_itens' || tipo === 'notas_data_futura') {
            html += renderTabelaNotas(detalhes);
        } else if (tipo === 'participante_inativo' || tipo === 'participante_sem_ie' || tipo === 'cnpj_situacao_irregular' || tipo === 'situacao_irregular' || tipo === 'consulta_vencida' || tipo === 'nunca_consultado') {
            html += renderTabelaCompliance(detalhes);
        } else if (tipo === 'certidao_positiva') {
            html += renderCertidaoPositiva(detalhes);
        } else if (tipo === 'certidao_vencendo') {
            html += renderCertidaoVencendo(detalhes, alerta);
        } else if (tipo === 'fornecedor_irregular') {
            html += renderFornecedorIrregular(detalhes);
        } else if (tipo === 'gap_importacao') {
            html += renderGapTemporal(detalhes);
        } else if (tipo === 'gap_temporal') {
            html += renderGapTemporal(detalhes);
        } else if (tipo === 'pis_cofins_incompleto') {
            html += renderPisCofins(detalhes);
        } else {
            html += renderDetalhesGenerico(detalhes);
        }

        html += '</div>';
        return html;
    }

    function renderTabelaNotas(detalhes) {
        var itens = detalhes.itens || detalhes.notas || [];
        if (!Array.isArray(itens) || itens.length === 0) {
            return renderDetalhesGenerico(detalhes);
        }

        var html = '<div class="overflow-x-auto border border-gray-200">';
        html += '<table class="min-w-full tabela-cards">';
        html += '<thead><tr class="border-b border-gray-300">';
        html += '<th class="px-3 py-2.5 text-left text-[10px] font-semibold text-gray-400 uppercase tracking-wide bg-gray-50">Número</th>';
        html += '<th class="px-3 py-2.5 text-left text-[10px] font-semibold text-gray-400 uppercase tracking-wide bg-gray-50">Série</th>';
        html += '<th class="px-3 py-2.5 text-left text-[10px] font-semibold text-gray-400 uppercase tracking-wide bg-gray-50">Modelo</th>';
        html += '<th class="px-3 py-2.5 text-left text-[10px] font-semibold text-gray-400 uppercase tracking-wide bg-gray-50">Participante</th>';
        html += '<th class="px-3 py-2.5 text-left text-[10px] font-semibold text-gray-400 uppercase tracking-wide bg-gray-50">Data</th>';
        html += '<th class="px-3 py-2.5 text-right text-[10px] font-semibold text-gray-400 uppercase tracking-wide bg-gray-50">Valor</th>';
        html += '<th class="px-3 py-2.5 text-center text-[10px] font-semibold text-gray-400 uppercase tracking-wide bg-gray-50">Ações</th>';
        html += '</tr></thead><tbody>';

        itens.forEach(function(item) {
            var pId = item.participante_id || item.cod_part;
            html += '<tr class="hover:bg-gray-50/50 transition-colors">';
            html += '<td class="px-3 py-3 text-sm text-gray-700">' + escapeHtml(item.numero || item.num_doc || '-') + '</td>';
            html += '<td class="px-3 py-3 text-sm text-gray-700" data-label="Série">' + escapeHtml(item.serie || '-') + '</td>';
            html += '<td class="px-3 py-3" data-label="Modelo"><span class="whitespace-nowrap px-2 py-0.5 rounded text-[10px] font-bold uppercase tracking-wide text-white" style="background-color: #374151">' + escapeHtml(item.modelo || item.cod_mod || '-') + '</span></td>';
            html += '<td class="px-3 py-3 text-sm text-gray-700 max-w-[150px] truncate" data-label="Participante">' + escapeHtml(item.participante || item.participante_nome || '-') + '</td>';
            html += '<td class="px-3 py-3 text-sm text-gray-700" data-label="Data">' + formatarData(item.data || item.dt_doc) + '</td>';
            html += '<td class="px-3 py-3 text-sm font-semibold text-gray-900 text-right font-mono" data-label="Valor">' + formatarMoeda(item.valor || item.vl_doc) + '</td>';
            html += '<td class="px-3 py-3 text-center">';
            html += '<div class="flex items-center justify-center gap-3">';
            if (item.nota_id) {
                html += renderNotaAction(item.nota_id, 'Abrir Nota', true);
            }
            if (pId) {
                html += '<a href="/app/participante/' + pId + '" data-link class="inline-flex items-center gap-1 text-xs text-gray-700 hover:text-gray-900 hover:underline font-medium">';
                html += '<svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"/></svg>';
                html += 'Ver Participante</a>';
            }
            if (!item.nota_id && !pId) {
                html += '-';
            }
            html += '</div>';
            html += '</td>';
            html += '</tr>';
        });

        html += '</tbody></table></div>';
        return html;
    }

    function renderTabelaCompliance(detalhes) {
        var itens = detalhes.itens || detalhes.participantes || [];
        if (!Array.isArray(itens) || itens.length === 0) {
            // Single participante in detalhes (not array)
            if (detalhes.participante_id || detalhes.cnpj || detalhes.razao_social) {
                return renderParticipanteCard(detalhes);
            }
            return renderDetalhesGenerico(detalhes);
        }

        var html = '<div class="overflow-x-auto border border-gray-200">';
        html += '<table class="min-w-full tabela-cards">';
        html += '<thead><tr class="border-b border-gray-300">';
        html += '<th class="px-3 py-2.5 text-left text-[10px] font-semibold text-gray-400 uppercase tracking-wide bg-gray-50">Participante</th>';
        html += '<th class="px-3 py-2.5 text-left text-[10px] font-semibold text-gray-400 uppercase tracking-wide bg-gray-50">CNPJ</th>';
        html += '<th class="px-3 py-2.5 text-left text-[10px] font-semibold text-gray-400 uppercase tracking-wide bg-gray-50">Status / Info</th>';
        html += '<th class="px-3 py-2.5 text-center text-[10px] font-semibold text-gray-400 uppercase tracking-wide bg-gray-50">Perfil</th>';
        html += '</tr></thead><tbody>';

        itens.forEach(function(item) {
            var pId = item.participante_id || item.id;
            html += '<tr class="hover:bg-gray-50/50 transition-colors">';
            html += '<td class="px-3 py-3 text-sm text-gray-700 max-w-[200px] truncate">' + escapeHtml(item.razao_social || item.nome || item.participante || '-') + '</td>';
            html += '<td class="px-3 py-3 text-sm text-gray-700 font-mono" data-label="CNPJ">' + formatCnpj(item.cnpj) + '</td>';
            html += '<td class="px-3 py-3 text-sm text-gray-700" data-label="Status / Info">' + escapeHtml(item.status || item.situacao || item.info || '-') + '</td>';
            html += '<td class="px-3 py-3 text-center">';
            if (pId) {
                html += '<a href="/app/participante/' + pId + '" data-link class="inline-flex items-center gap-1 text-xs text-gray-700 hover:text-gray-900 hover:underline font-medium">';
                html += '<svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"/></svg>';
                html += 'Ver</a>';
            } else {
                html += '-';
            }
            html += '</td>';
            html += '</tr>';
        });

        html += '</tbody></table></div>';
        return html;
    }

    function renderParticipanteCard(detalhes) {
        var pId = detalhes.participante_id || detalhes.id;
        var html = '<div class="bg-white rounded border border-gray-300 p-4">';
        html += '<div class="alertas-detalhe-cabecalho flex items-start justify-between gap-3">';
        html += '<div class="min-w-0">';
        if (detalhes.razao_social) {
            html += '<p class="text-sm font-medium text-gray-900">' + escapeHtml(detalhes.razao_social) + '</p>';
        }
        if (detalhes.cnpj) {
            html += '<p class="text-xs text-gray-500 mt-0.5">CNPJ: ' + formatCnpj(detalhes.cnpj) + '</p>';
        }
        if (detalhes.situacao_cadastral) {
            var sitStyle = detalhes.situacao_cadastral === 'ATIVA' ? '#047857' : '#dc2626';
            html += '<p class="mt-1.5"><span class="whitespace-nowrap px-2 py-0.5 rounded text-[10px] font-bold uppercase tracking-wide text-white" style="background-color: ' + sitStyle + '">' + escapeHtml(detalhes.situacao_cadastral) + '</span></p>';
        }
        if (detalhes.ultima_consulta_em) {
            html += '<p class="text-xs text-gray-400 mt-1">Última consulta: ' + formatarData(detalhes.ultima_consulta_em) + '</p>';
        }
        html += '</div>';
        html += '<div class="flex items-center gap-2 flex-shrink-0">';
        if (detalhes.nota_id) {
            html += renderNotaAction(detalhes.nota_id, 'Abrir Nota');
        }
        if (pId) {
            html += '<a href="/app/participante/' + pId + '" data-link class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-medium text-gray-700 bg-white border border-gray-300 rounded hover:bg-gray-50 transition-colors flex-shrink-0">';
            html += '<svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"/></svg>';
            html += 'Ver Participante</a>';
        }
        html += '</div>';
        html += '</div>';
        html += '</div>';
        return html;
    }

    function renderGapTemporal(detalhes) {
        var meses = detalhes.meses_faltantes || detalhes.meses || [];
        if (!Array.isArray(meses) || meses.length === 0) {
            return renderDetalhesGenerico(detalhes);
        }

        var html = '<div class="flex flex-wrap gap-2">';
        meses.forEach(function(mes) {
            html += '<span class="whitespace-nowrap px-2 py-0.5 rounded text-[10px] font-bold uppercase tracking-wide text-white" style="background-color: #374151">' + escapeHtml(mes) + '</span>';
        });
        html += '</div>';
        if (detalhes.mensagem) {
            html += '<p class="text-xs text-gray-500 mt-2">' + escapeHtml(detalhes.mensagem) + '</p>';
        }
        return html;
    }

    function renderPisCofins(detalhes) {
        var stats = detalhes.stats || detalhes;
        var html = '<div class="alertas-mini-grid grid grid-cols-3 gap-3">';

        var items = [
            { label: 'Total de Notas', value: stats.total_notas || stats.total || 0 },
            { label: 'Com PIS/COFINS', value: stats.com_pis_cofins || stats.completas || 0 },
            { label: 'Sem PIS/COFINS', value: stats.sem_pis_cofins || stats.incompletas || 0 }
        ];

        items.forEach(function(item) {
            html += '<div class="bg-white rounded border border-gray-300 p-3 text-center">';
            html += '<p class="text-lg font-semibold text-gray-900">' + escapeHtml(String(item.value)) + '</p>';
            html += '<p class="text-xs text-gray-500">' + escapeHtml(item.label) + '</p>';
            html += '</div>';
        });

        html += '</div>';
        if (detalhes.mensagem) {
            html += '<p class="text-xs text-gray-500 mt-2">' + escapeHtml(detalhes.mensagem) + '</p>';
        }
        return html;
    }

    // Card retrátil DS — MESMO markup do componente Blade `x-card-retratil` (padrão canônico
    // de exibição de certidão): status à vista no header, corpo colapsado, toggle onclick inline.
    var cardRetratilSeq = 0;
    function cardRetratilHtml(tituloHtml, badgeHtml, bodyHtml, cor) {
        var id = 'alerta-cert-' + (++cardRetratilSeq) + '-' + Math.random().toString(16).slice(2, 8);
        var html = '<div class="min-w-0 rounded border border-gray-300 bg-white overflow-hidden" style="border-left: 3px solid ' + cor + '">';
        html += '<button type="button" aria-expanded="false" aria-controls="' + id + '"';
        html += ' onclick="(function(b){var t=document.getElementById(\'' + id + '\');if(!t)return;var h=t.classList.toggle(\'hidden\');b.setAttribute(\'aria-expanded\',h?\'false\':\'true\');var c=b.querySelector(\'.detalhe-chevron\');if(c)c.style.transform=h?\'\':\'rotate(90deg)\';var l=b.querySelector(\'[data-toggle-ver]\');if(l)l.textContent=h?\'Ver tudo\':\'Ocultar\'})(this)"';
        html += ' class="w-full flex items-start justify-between gap-2 px-3 py-2 bg-gray-50 hover:bg-gray-100 text-left transition-colors">';
        html += '<span class="min-w-0 flex-1"><span class="text-[11px] font-semibold text-gray-600 uppercase tracking-wide">' + tituloHtml + '</span></span>';
        html += '<span class="flex items-center gap-2 shrink-0 pt-0.5">' + (badgeHtml || '');
        html += '<span class="flex items-center gap-1 text-gray-400"><span data-toggle-ver class="text-[10px] uppercase tracking-wide hidden sm:inline">Ver tudo</span>';
        html += '<svg class="detalhe-chevron w-3.5 h-3.5 transition-transform" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"></path></svg></span></span>';
        html += '</button>';
        html += '<div id="' + id + '" class="hidden px-3 py-2.5 space-y-2.5 border-t border-gray-200">' + bodyHtml + '</div>';
        html += '</div>';
        return html;
    }

    function renderCertidaoPositiva(detalhes) {
        var sevCor = { alta: '#dc2626', media: '#b45309', baixa: '#9ca3af' };
        var alvoId = detalhes.participante_id || detalhes.cliente_id;
        var alvoUrl = detalhes.participante_id ? ('/app/participante/' + detalhes.participante_id)
            : (detalhes.cliente_id ? ('/app/cliente/' + detalhes.cliente_id) : null);

        var html = '<div class="bg-white rounded border border-gray-300 p-4">';

        // Cabeçalho: alvo + link
        html += '<div class="alertas-detalhe-cabecalho flex items-start justify-between gap-3 mb-3">';
        html += '<div class="min-w-0">';
        if (detalhes.razao_social) {
            html += '<p class="text-sm font-medium text-gray-900">' + escapeHtml(detalhes.razao_social) + '</p>';
        }
        if (detalhes.documento) {
            html += '<p class="text-xs text-gray-500 mt-0.5">CNPJ: ' + formatCnpj(detalhes.documento) + '</p>';
        }
        html += '</div>';
        if (alvoUrl) {
            html += '<a href="' + alvoUrl + '" data-link class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-medium text-gray-700 bg-white border border-gray-300 rounded hover:bg-gray-50 transition-colors flex-shrink-0">';
            html += '<svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"/></svg>';
            html += 'Ver perfil</a>';
        }
        html += '</div>';

        // Certidões positivas
        var certidoes = Array.isArray(detalhes.certidoes) ? detalhes.certidoes : [];
        html += '<p class="text-[10px] font-semibold text-gray-400 uppercase tracking-wide mb-1.5">Certidões positivas</p>';
        html += '<div class="space-y-1.5 mb-3">';
        certidoes.forEach(function(c) {
            var cor = sevCor[c.severidade] || '#9ca3af';
            var badge = '<span class="whitespace-nowrap px-1.5 py-0.5 rounded text-[9px] font-bold uppercase tracking-wide text-white shrink-0" style="background-color:' + cor + '">' + escapeHtml(c.status || 'Positiva') + '</span>';
            var body = '<p class="text-[12px] text-gray-700">Status informado pela fonte: <span class="font-medium">' + escapeHtml(c.status || 'Positiva') + '</span></p>';
            if (c.severidade) {
                body += '<p class="text-[11px] text-gray-500">Severidade do apontamento: ' + escapeHtml(c.severidade) + '</p>';
            }
            html += cardRetratilHtml(escapeHtml(c.label || '—'), badge, body, cor);
        });
        html += '</div>';

        // Exposição de compras (só quando é fornecedor com notas)
        if (Number(detalhes.valor_total) > 0) {
            html += '<p class="text-[10px] font-semibold text-gray-400 uppercase tracking-wide mb-1.5">Exposição de compras</p>';
            html += '<div class="alertas-exposicao-grid grid grid-cols-3 gap-3">';
            var cards = [
                { label: '12 meses', value: formatarMoeda(detalhes.valor_12m), sub: 'risco corrente', cls: 'text-gray-900' },
                { label: '5 anos', value: formatarMoeda(detalhes.valor_5anos), sub: 'sujeito a glosa', cls: 'text-amber-700' },
                { label: 'Total', value: formatarMoeda(detalhes.valor_total), sub: (detalhes.qtd_notas || 0) + ' nota(s)', cls: 'text-gray-900' }
            ];
            cards.forEach(function(c) {
                html += '<div class="alertas-exposicao-card bg-gray-50 rounded border border-gray-200 p-2.5">';
                html += '<p class="text-[10px] text-gray-400 uppercase tracking-wide">' + c.label + '</p>';
                html += '<p class="text-sm font-bold ' + c.cls + '">' + c.value + '</p>';
                html += '<p class="text-[10px] text-gray-400">' + escapeHtml(c.sub) + '</p>';
                html += '</div>';
            });
            html += '</div>';
        }

        html += '</div>';
        return html;
    }

    function renderCertidaoVencendo(detalhes, alerta) {
        var certidoes = Array.isArray(detalhes.certidoes) ? detalhes.certidoes : [];
        if (certidoes.length === 0) {
            return renderDetalhesGenerico(detalhes);
        }

        var tipoAlvo = detalhes.tipo_alvo === 'cliente' ? 'cliente' : 'participante';
        var alvoId = tipoAlvo === 'cliente' ? alerta.cliente_id : alerta.participante_id;
        var alvoUrl = alvoId ? '/app/' + tipoAlvo + '/' + alvoId : null;
        var alvoLabel = tipoAlvo === 'cliente' ? 'Ver cliente' : 'Ver participante';
        var html = '<div class="bg-white rounded border border-gray-300 p-4">';

        html += '<div class="alertas-detalhe-cabecalho flex items-start justify-between gap-3 mb-3">';
        html += '<div class="min-w-0">';
        if (detalhes.razao_social) {
            html += '<p class="text-sm font-medium text-gray-900">' + escapeHtml(detalhes.razao_social) + '</p>';
        }
        if (detalhes.documento) {
            html += '<p class="text-xs text-gray-500 mt-0.5">CNPJ: ' + formatCnpj(detalhes.documento) + '</p>';
        }
        html += '</div>';
        var acoesAlvo = '';
        if (detalhes.reemitir_url) {
            // Re-emissão em 1 clique (registro de certidões): abre a Consulta por Fontes com
            // fonte + CNPJ pré-marcados.
            acoesAlvo += '<a href="' + detalhes.reemitir_url + '" data-link class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold text-white bg-gray-800 rounded hover:bg-gray-700 transition-colors flex-shrink-0">Re-emitir certidão</a>';
        }
        if (alvoUrl) {
            acoesAlvo += '<a href="' + alvoUrl + '" data-link class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-medium text-gray-700 bg-white border border-gray-300 rounded hover:bg-gray-50 transition-colors flex-shrink-0">';
            acoesAlvo += '<svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"/></svg>';
            acoesAlvo += alvoLabel + '</a>';
        }
        if (acoesAlvo) {
            html += '<div class="flex items-center gap-2 flex-shrink-0">' + acoesAlvo + '</div>';
        }
        html += '</div>';

        html += '<p class="text-[10px] font-semibold text-gray-400 uppercase tracking-wide mb-1.5">Prazos das certidões</p>';
        html += '<div class="space-y-1.5">';
        certidoes.forEach(function(certidao) {
            var dias = Number(certidao.dias);
            var diasValidos = Number.isFinite(dias);
            var vencida = certidao.vencida === true || certidao.vencida === 1 || certidao.vencida === '1';
            var prazo;

            if (vencida) {
                var diasVencida = diasValidos ? Math.abs(dias) : null;
                prazo = diasVencida === 1 ? 'Vencida há 1 dia'
                    : (diasVencida !== null ? 'Vencida há ' + diasVencida + ' dias' : 'Vencida');
            } else if (diasValidos && dias === 0) {
                prazo = 'Vence hoje';
            } else if (diasValidos && dias === 1) {
                prazo = 'Vence em 1 dia';
            } else if (diasValidos) {
                prazo = 'Vence em ' + dias + ' dias';
            } else {
                prazo = 'Próxima do vencimento';
            }

            var cor = vencida || (diasValidos && dias <= 7) ? '#dc2626' : '#b45309';
            var badge = '<span class="whitespace-nowrap px-1.5 py-0.5 rounded text-[9px] font-bold uppercase tracking-wide text-white shrink-0" style="background-color:' + cor + '">' + escapeHtml(prazo) + '</span>';
            var body = '<p class="text-[12px] text-gray-700">Validade: <span class="font-medium">' + escapeHtml(certidao.validade || 'não informada') + '</span></p>';
            body += '<p class="text-[11px] text-gray-500">' + escapeHtml(prazo) + '</p>';
            html += cardRetratilHtml(escapeHtml(certidao.label || 'Certidão'), badge, body, cor);
        });
        html += '</div>';
        html += '</div>';

        return html;
    }

    function renderFornecedorIrregular(detalhes) {
        var pId = detalhes.participante_id;
        var html = '<div class="bg-white rounded border border-gray-300 p-4">';
        html += '<div class="alertas-detalhe-cabecalho flex items-start justify-between gap-3 mb-3">';
        html += '<div class="min-w-0">';
        if (detalhes.razao_social) {
            html += '<p class="text-sm font-medium text-gray-900">' + escapeHtml(detalhes.razao_social) + '</p>';
        }
        if (detalhes.cnpj) {
            html += '<p class="text-xs text-gray-500 mt-0.5">CNPJ: ' + formatCnpj(detalhes.cnpj) + '</p>';
        }
        html += '</div>';
        html += '<div class="flex items-center gap-2 flex-shrink-0">';
        if (detalhes.nota_id) {
            html += renderNotaAction(detalhes.nota_id, 'Abrir Nota');
        }
        if (pId) {
            html += '<a href="/app/participante/' + pId + '" data-link class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-medium text-gray-700 bg-white border border-gray-300 rounded hover:bg-gray-50 transition-colors flex-shrink-0">';
            html += '<svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"/></svg>';
            html += 'Ver Participante</a>';
        }
        html += '</div>';
        html += '</div>';

        html += '<div class="alertas-mini-grid grid grid-cols-2 sm:grid-cols-3 gap-3">';
        var sitClass = (detalhes.situacao_cadastral && detalhes.situacao_cadastral !== 'ATIVA') ? 'text-red-600' : 'text-gray-900';
        var items = [
            { label: 'Situação', value: detalhes.situacao_cadastral || '-', cls: sitClass },
            { label: 'Notas vinculadas', value: detalhes.total_notas || 0, cls: 'text-gray-900' },
            { label: 'Valor em risco', value: formatarMoeda(detalhes.valor_em_risco), cls: 'text-red-600' }
        ];
        items.forEach(function(item) {
            html += '<div class="bg-gray-50 rounded border border-gray-200 p-3 text-center">';
            html += '<p class="text-sm font-semibold ' + item.cls + '">' + escapeHtml(String(item.value)) + '</p>';
            html += '<p class="text-xs text-gray-500 mt-0.5">' + escapeHtml(item.label) + '</p>';
            html += '</div>';
        });
        html += '</div>';

        html += '</div>';
        return html;
    }

    function renderDetalhesGenerico(detalhes) {
        if (typeof detalhes === 'string') {
            return '<p class="text-sm text-gray-600">' + escapeHtml(detalhes) + '</p>';
        }

        // Campos a ocultar (IDs internos)
        var hiddenKeys = ['participante_id', 'id', 'cliente_id', 'hash'];
        // Labels legíveis
        var keyLabels = {
            razao_social: 'Razão Social',
            cnpj: 'CNPJ',
            situacao_cadastral: 'Situação Cadastral',
            ultima_consulta_em: 'Última Consulta',
            total_notas: 'Total de Notas',
            valor_em_risco: 'Valor em Risco',
            total_meses: 'Total de Meses',
            meses_faltantes: 'Meses Faltantes',
            certidoes: 'Certidões',
            mensagem: 'Observação'
        };

        var entries = [];
        Object.keys(detalhes).forEach(function(key) {
            if (hiddenKeys.indexOf(key) !== -1) return;
            var val = detalhes[key];
            if (typeof val === 'object' && val !== null && !Array.isArray(val)) return;

            var label = keyLabels[key] || key.replace(/_/g, ' ').replace(/\b\w/g, function(l) { return l.toUpperCase(); });
            var displayVal;
            if (key === 'cnpj') {
                displayVal = formatCnpj(val);
            } else if (key === 'ultima_consulta_em') {
                displayVal = formatarData(val);
            } else if (key === 'valor_em_risco') {
                displayVal = formatarMoeda(val);
            } else if (Array.isArray(val)) {
                var valoresEscalares = val.filter(function(item) {
                    return item === null || typeof item !== 'object';
                });
                if (valoresEscalares.length === 0) return;
                displayVal = valoresEscalares.map(function(item) {
                    return escapeHtml(String(item));
                }).join(', ');
            } else {
                displayVal = escapeHtml(String(val));
            }
            entries.push({ label: label, value: displayVal });
        });

        if (entries.length === 0) return '';

        var html = '<div class="bg-white rounded border border-gray-300 overflow-hidden">';
        html += '<table class="min-w-full text-xs">';
        entries.forEach(function(entry, i) {
            var bgClass = i % 2 === 0 ? 'bg-gray-50/50' : 'bg-white';
            html += '<tr class="' + bgClass + '">';
            html += '<td class="py-2 px-3 font-medium text-gray-500 whitespace-nowrap w-1/3">' + escapeHtml(entry.label) + '</td>';
            html += '<td class="py-2 px-3 text-gray-900">' + entry.value + '</td>';
            html += '</tr>';
        });
        html += '</table>';

        // Link para participante se disponível
        if (detalhes.participante_id) {
            html += '<div class="px-3 py-2 border-t border-gray-100 bg-gray-50/50">';
            if (detalhes.nota_id) {
                html += renderNotaAction(detalhes.nota_id, 'Abrir Nota', true);
                html += '<span class="mx-2 text-gray-300">|</span>';
            }
            html += '<a href="/app/participante/' + detalhes.participante_id + '" data-link class="inline-flex items-center gap-1.5 text-xs font-medium text-gray-700 hover:text-gray-900 hover:underline">';
            html += '<svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"/></svg>';
            html += 'Ver perfil do participante</a>';
            html += '</div>';
        } else if (detalhes.nota_id) {
            html += '<div class="px-3 py-2 border-t border-gray-100 bg-gray-50/50">';
            html += renderNotaAction(detalhes.nota_id, 'Abrir Nota', true);
            html += '</div>';
        }

        html += '</div>';
        return html;
    }

    // ─── Render: Empty State ──────────────────────────────────

    function renderEmptyState() {
        var html = '<div class="bg-white rounded border border-gray-300">';
        html += '<div class="flex flex-col items-center justify-center py-20 sm:py-28 text-gray-400">';
        html += '<div class="w-16 h-16 bg-gray-100 rounded flex items-center justify-center mb-4">';
        html += '<svg class="w-8 h-8 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>';
        html += '</div>';
        html += '<p class="text-base font-medium text-gray-500 mb-1">Nenhum alerta encontrado</p>';
        html += '<p class="text-sm text-gray-400">Ajuste os filtros ou aguarde o próximo cálculo de alertas.</p>';
        html += '</div></div>';
        return html;
    }

    // ─── Render: Skeleton ─────────────────────────────────────

    function renderSkeleton() {
        var html = '<div class="space-y-2">';
        for (var i = 0; i < 5; i++) {
            html += '<div class="bg-white rounded border border-gray-300 px-4 py-3">';
            html += '<div class="flex items-center gap-2">';
            html += '<div class="alerta-skeleton w-2.5 h-2.5 rounded-full">&nbsp;</div>';
            html += '<div class="alerta-skeleton h-4 w-48">&nbsp;</div>';
            html += '<div class="ml-auto alerta-skeleton h-4 w-20">&nbsp;</div>';
            html += '</div>';
            html += '</div>';
        }
        html += '</div>';
        return html;
    }

    // ─── Render: Pagination ───────────────────────────────────

    function renderPaginacao(data) {
        var pagEl = document.getElementById('alertas-paginacao');
        if (!pagEl) return;

        var lastPage = data.last_page || 1;
        var currentPage = data.current_page || 1;

        if (lastPage <= 1) {
            pagEl.innerHTML = '';
            pagEl.classList.add('hidden');
            return;
        }

        pagEl.classList.remove('hidden');
        var html = '<div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">';
        html += '<span class="text-[10px] text-gray-500 uppercase tracking-wide">Página ' + currentPage + ' de ' + lastPage + '</span>';
        html += '<div class="flex items-center justify-center gap-1">';

        // Previous
        html += '<button class="alerta-page-btn px-3 py-1.5 text-[10px] border rounded ' + (currentPage <= 1 ? 'border-gray-200 text-gray-300 cursor-not-allowed' : 'border-gray-300 text-gray-700 hover:bg-gray-50') + '" data-page="' + (currentPage - 1) + '" ' + (currentPage <= 1 ? 'disabled' : '') + '>';
        html += '<svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/></svg>';
        html += '</button>';

        // Page numbers
        var start = Math.max(1, currentPage - 2);
        var end = Math.min(lastPage, currentPage + 2);

        if (start > 1) {
            html += '<button class="alerta-page-btn px-3 py-1.5 text-[10px] border border-gray-300 text-gray-700 rounded hover:bg-gray-50" data-page="1">1</button>';
            if (start > 2) {
                html += '<span class="px-2 text-gray-400">...</span>';
            }
        }

        for (var p = start; p <= end; p++) {
            if (p === currentPage) {
                html += '<button class="px-3 py-1.5 text-[10px] font-bold text-white rounded" style="background-color: #1f2937" disabled>' + p + '</button>';
            } else {
                html += '<button class="alerta-page-btn px-3 py-1.5 text-[10px] border border-gray-300 text-gray-700 rounded hover:bg-gray-50" data-page="' + p + '">' + p + '</button>';
            }
        }

        if (end < lastPage) {
            if (end < lastPage - 1) {
                html += '<span class="px-2 text-gray-400">...</span>';
            }
            html += '<button class="alerta-page-btn px-3 py-1.5 text-[10px] border border-gray-300 text-gray-700 rounded hover:bg-gray-50" data-page="' + lastPage + '">' + lastPage + '</button>';
        }

        // Next
        html += '<button class="alerta-page-btn px-3 py-1.5 text-[10px] border rounded ' + (currentPage >= lastPage ? 'border-gray-200 text-gray-300 cursor-not-allowed' : 'border-gray-300 text-gray-700 hover:bg-gray-50') + '" data-page="' + (currentPage + 1) + '" ' + (currentPage >= lastPage ? 'disabled' : '') + '>';
        html += '<svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/></svg>';
        html += '</button>';

        html += '</div>';
        html += '</div>';
        pagEl.innerHTML = html;

        // Bind page buttons
        pagEl.querySelectorAll('.alerta-page-btn').forEach(function(btn) {
            btn.addEventListener('click', function() {
                var page = parseInt(this.getAttribute('data-page'));
                if (!isNaN(page) && page >= 1) {
                    loadAlertas(page);
                    var container = document.getElementById('alertas-central-container');
                    if (container) container.scrollIntoView({ behavior: 'smooth', block: 'start' });
                }
            });
        });
    }

    // ─── Helpers: Grouping ────────────────────────────────────

    function getMaxSeveridade(items) {
        var order = { alta: 3, media: 2, baixa: 1 };
        var max = 0;
        var maxSev = 'baixa';
        items.forEach(function(a) {
            var val = order[a.severidade] || 0;
            if (val > max) { max = val; maxSev = a.severidade; }
        });
        return maxSev;
    }

    function contarSeveridades(items) {
        var r = { alta: 0, media: 0, baixa: 0 };
        items.forEach(function(a) {
            if (r.hasOwnProperty(a.severidade)) r[a.severidade]++;
        });
        return r;
    }

    // Rótulo do tipo vem do CATÁLOGO, como a taxonomia das abas e das verticais. O mapa literal
    // que vivia aqui era a última cópia paralela: parou nos tipos fiscais e deixava os 20 tipos
    // de processo e de monitoramento caírem no fallback, que mostra a CHAVE ao usuário
    // ("Monitoramento Fonte Piorou", sem acento, no lugar de "Consulta mudou para pior").
    var tipoLabels = @json(\App\Support\Alertas\CatalogoAlertas::mapaTipoLabel());

    // Aliases legados: `GuiaAlertaService` ainda nomeia estes tipos no guia, mas nenhum gerador
    // os emite (tiposForaDoCatalogo() = []). Ficam fora do catálogo de propósito — registrá-los
    // lá os faria aparecer como aba/filtro de algo que não existe.
    var tipoLabelsLegado = {
        notas_sem_participante: 'Notas sem Participante',
        notas_data_futura: 'Notas com Data Futura',
        participante_inativo: 'Participante Inativo',
        participante_sem_ie: 'Participante sem IE',
        cnpj_situacao_irregular: 'CNPJ com Situação Irregular'
    };

    function formatTipoLabel(tipo) {
        return tipoLabels[tipo] || tipoLabelsLegado[tipo]
            || tipo.replace(/_/g, ' ').replace(/\b\w/g, function(l) { return l.toUpperCase(); });
    }

    // ─── Actions ──────────────────────────────────────────────

    async function marcarStatus(id, status, btn, notas) {
        if (!id || !status) return;

        var originalHtml = btn.innerHTML;
        btn.disabled = true;
        btn.innerHTML = '<svg class="animate-spin w-3.5 h-3.5" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path></svg>';

        try {
            var payload = { status: status };
            if (notas) payload.notas = notas;
            await postJson('/app/alertas/' + id + '/status', payload);

            // Refresh KPIs and list
            try {
                var novoResumo = await fetchJson('/app/alertas/resumo');
                resumoData = novoResumo;
                renderKpis(resumoData);
            } catch (e) { /* ignore KPI refresh error */ }

            loadAlertas(paginaAtual);
        } catch (e) {
            btn.disabled = false;
            btn.innerHTML = originalHtml;
            alert('Erro ao atualizar status do alerta. Tente novamente.');
        }
    }

    async function recalcularAlertas() {
        if (isRecalculando) return;
        isRecalculando = true;

        var btnIcon = document.getElementById('recalcular-icon');
        var btnSpinner = document.getElementById('recalcular-spinner');
        var btn = document.getElementById('btn-recalcular');

        if (btnIcon) btnIcon.classList.add('hidden');
        if (btnSpinner) btnSpinner.classList.remove('hidden');
        if (btn) btn.disabled = true;

        try {
            var result = await postJson('/app/alertas/recalcular', {});

            if (result.resumo) {
                resumoData = result.resumo;
                renderKpis(resumoData);
            }

            loadAlertas(1);
            loadEvolucao();
        } catch (e) {
            alert('Erro ao recalcular alertas. Tente novamente.');
        } finally {
            isRecalculando = false;
            if (btnIcon) btnIcon.classList.remove('hidden');
            if (btnSpinner) btnSpinner.classList.add('hidden');
            if (btn) btn.disabled = false;
        }
    }

    // ─── Setup: Event Listeners ───────────────────────────────

    function setupAlertaActions() {
        document.querySelectorAll('.alerta-action-btn').forEach(function(btn) {
            btn.addEventListener('click', function(e) {
                e.stopPropagation();
                var id = this.getAttribute('data-alerta-id');
                var action = this.getAttribute('data-action');
                var notas = null;
                if (action === 'ignorado') {
                    var motivo = window.prompt('Motivo para ignorar (opcional). Cancele para não ignorar:');
                    if (motivo === null) return; // cancelou — não ignora
                    notas = motivo.trim() || null;
                }
                marcarStatus(id, action, this, notas);
            });
        });
    }

    function setupExpandToggle() {
        document.querySelectorAll('.alerta-grupo-header').forEach(function(header) {
            header.addEventListener('click', function() {
                var conteudo = this.nextElementSibling;
                var chevron = this.querySelector('.alerta-chevron');
                if (conteudo && conteudo.classList.contains('alerta-grupo-conteudo')) {
                    conteudo.classList.toggle('hidden');
                    if (chevron) {
                        chevron.style.transform = conteudo.classList.contains('hidden') ? '' : 'rotate(180deg)';
                    }
                }
            });
        });

        document.querySelectorAll('.alerta-item-expand').forEach(function(item) {
            item.addEventListener('click', function() {
                var id = this.getAttribute('data-alerta-id');
                var detalhe = document.getElementById('alerta-detalhe-' + id);
                if (detalhe) {
                    detalhe.classList.toggle('hidden');
                }
            });
        });
    }

    // ─── Bulk selection (ações em lote) ───────────────────────
    var selectedAlertaIds = {};

    function limparSelecaoLote() {
        selectedAlertaIds = {};
        var bar = document.getElementById('alertas-bulk-bar');
        if (bar) bar.classList.add('hidden');
        var container = document.getElementById('alertas-central-container');
        if (container) container.classList.remove('alertas-com-bulk');
    }

    function atualizarBarraLote() {
        var ids = Object.keys(selectedAlertaIds);
        var countEl = document.getElementById('alertas-bulk-count');
        var labelEl = document.getElementById('alertas-bulk-label');
        var bar = document.getElementById('alertas-bulk-bar');
        var container = document.getElementById('alertas-central-container');
        if (countEl) countEl.textContent = ids.length;
        if (labelEl) labelEl.textContent = ids.length === 1 ? 'selecionado' : 'selecionados';
        if (bar) bar.classList.toggle('hidden', ids.length === 0);
        if (container) container.classList.toggle('alertas-com-bulk', ids.length > 0);
    }

    function setupBulkSelection() {
        document.querySelectorAll('.alerta-bulk-check').forEach(function(cb) {
            cb.checked = !!selectedAlertaIds[cb.getAttribute('data-id')];
            cb.addEventListener('change', function() {
                var id = this.getAttribute('data-id');
                if (this.checked) selectedAlertaIds[id] = true;
                else delete selectedAlertaIds[id];
                atualizarBarraLote();
            });
        });
        atualizarBarraLote();
    }

    async function aplicarStatusLote(status) {
        var ids = Object.keys(selectedAlertaIds).map(Number);
        if (ids.length === 0) return;
        var notas = null;
        if (status === 'ignorado') {
            var motivo = window.prompt('Motivo para ignorar ' + ids.length + ' alerta(s) (opcional). Cancele para abortar:');
            if (motivo === null) return;
            notas = motivo.trim() || null;
        }
        var payload = { ids: ids, status: status };
        if (notas) payload.notas = notas;
        try {
            var res = await postJson('/app/alertas/status-lote', payload);
            if (res && res.resumo) { resumoData = res.resumo; renderKpis(resumoData); }
            limparSelecaoLote();
            loadAlertas(paginaAtual);
        } catch (e) {
            alert('Erro ao aplicar ação em lote. Tente novamente.');
        }
    }

    function setupBulkBarButtons() {
        document.querySelectorAll('.alerta-bulk-action').forEach(function(btn) {
            btn.addEventListener('click', function() {
                aplicarStatusLote(this.getAttribute('data-bulk'));
            });
        });
        var clearBtn = document.getElementById('alertas-bulk-clear');
        if (clearBtn) {
            clearBtn.addEventListener('click', function() {
                document.querySelectorAll('.alerta-bulk-check').forEach(function(cb){ cb.checked = false; });
                limparSelecaoLote();
            });
        }
    }

    function atualizarContadorFiltros() {
        var ativos = 0;
        var buscaEl = document.getElementById('alerta-filtro-busca');
        var ordemEl = document.getElementById('alerta-filtro-ordem');
        var severidadeEl = document.getElementById('alerta-filtro-severidade');
        var clienteEl = document.getElementById('alerta-filtro-cliente');
        var statusEl = document.getElementById('alerta-filtro-status');

        if (buscaEl && buscaEl.value.trim() !== '') ativos++;
        if (ordemEl && ordemEl.value !== '') ativos++;
        if (severidadeEl && severidadeEl.value !== '') ativos++;
        if (clienteEl && clienteEl.value !== '') ativos++;
        if (statusEl && statusEl.value !== 'ativo') ativos++;

        var countEl = document.getElementById('alertas-filtros-count');
        if (!countEl) return;
        countEl.textContent = ativos;
        countEl.classList.toggle('hidden', ativos === 0);
        countEl.classList.toggle('inline-flex', ativos > 0);
    }

    function fecharFiltrosMobile() {
        if (!window.matchMedia('(max-width: 639px)').matches) return;
        var container = document.getElementById('alertas-filtros');
        var toggle = document.getElementById('alertas-filtros-toggle');
        if (container) container.classList.remove('alertas-filtros-abertos');
        if (toggle) toggle.setAttribute('aria-expanded', 'false');
    }

    function setupFiltrosMobile() {
        var container = document.getElementById('alertas-filtros');
        var toggle = document.getElementById('alertas-filtros-toggle');
        if (!container || !toggle) return;

        toggle.addEventListener('click', function() {
            var aberto = container.classList.toggle('alertas-filtros-abertos');
            toggle.setAttribute('aria-expanded', aberto ? 'true' : 'false');
        });
        atualizarContadorFiltros();
    }

    function setupFiltros() {
        function aplicarFiltros() {
            filtros.severidade = document.getElementById('alerta-filtro-severidade').value;
            filtros.cliente_id = document.getElementById('alerta-filtro-cliente').value;
            filtros.status = document.getElementById('alerta-filtro-status').value;
            var buscaEl = document.getElementById('alerta-filtro-busca');
            var ordemEl = document.getElementById('alerta-filtro-ordem');
            filtros.busca = buscaEl ? buscaEl.value.trim() : '';
            filtros.ordem = ordemEl ? ordemEl.value : '';
            atualizarContadorFiltros();
            fecharFiltrosMobile();
            loadAlertas(1);
        }

        var btnFiltrar = document.getElementById('btn-filtrar-alertas');
        if (btnFiltrar) btnFiltrar.addEventListener('click', aplicarFiltros);

        // Busca: Enter aplica na hora; ordenação reaplica ao trocar.
        var buscaEl = document.getElementById('alerta-filtro-busca');
        if (buscaEl) buscaEl.addEventListener('keydown', function(e) { if (e.key === 'Enter') aplicarFiltros(); });
        var ordemEl = document.getElementById('alerta-filtro-ordem');
        if (ordemEl) ordemEl.addEventListener('change', aplicarFiltros);
    }

    function setupTabs() {
        var tabs = document.querySelectorAll('.alerta-tab');
        tabs.forEach(function(tab) {
            tab.addEventListener('click', function() {
                var newTab = this.getAttribute('data-alerta-tab');
                if (newTab === tabAtual) return;
                selecionarTab(newTab);
                repintarLista();
            });
        });
    }

    /** Repinta a lista com os recortes atuais, sem ida ao servidor — vertical e aba são de cliente. */
    function repintarLista() {
        if (!alertasData || !alertasData.data) return;

        var listaEl = document.getElementById('alertas-lista');
        if (!listaEl) return;

        var filtered = filterByTab(filterByVertical(alertasData.data));
        listaEl.innerHTML = filtered.length === 0 ? renderEmptyStateTab() : renderAlertasList(filtered);
        setupAlertaActions();
        setupExpandToggle();
    }

    /**
     * Chips de vertical. O recorte é de CLIENTE porque a lista já veio inteira do servidor — o
     * mesmo caminho das abas. O parâmetro `vertical` existe no endpoint para deep link e export,
     * não para esta troca, que precisa ser instantânea.
     */
    function setupVerticalChips() {
        var grupo = document.getElementById('alertas-verticais');
        if (!grupo) return;

        grupo.addEventListener('click', function (e) {
            var botao = e.target.closest('[data-alerta-vertical]');
            if (!botao) return;

            var escolhida = botao.getAttribute('data-alerta-vertical');
            if (escolhida === verticalAtual) return;
            verticalAtual = escolhida;

            grupo.querySelectorAll('[data-alerta-vertical]').forEach(function (b) {
                var ativa = b === botao;
                b.classList.toggle('visao-chip--ativa', ativa);
                b.setAttribute('aria-pressed', ativa ? 'true' : 'false');
            });

            if (alertasData && alertasData.data) {
                updateTabBadges(alertasData.data);
                // KPIs seguem o recorte: tile em 34 com a aba em 1 é o mesmo erro que o badge
                // desalinhado cometia — anunciar um número e entregar outro.
                renderKpis(resumoData);
            }
            aplicarVerticalNasAbas();
            repintarLista();
        });
    }

    function setupKpiClicks() {
        var kpiCards = document.querySelectorAll('[data-filtro-severidade]');
        kpiCards.forEach(function(card) {
            card.addEventListener('click', function() {
                var sev = this.getAttribute('data-filtro-severidade');
                filtros.severidade = sev;
                var selectEl = document.getElementById('alerta-filtro-severidade');
                if (selectEl) selectEl.value = sev;
                atualizarContadorFiltros();

                // Visual feedback
                kpiCards.forEach(function(c) { c.classList.remove('ring-2', 'ring-gray-400'); });
                this.classList.add('ring-2', 'ring-gray-400');

                loadAlertas(1);
            });
        });
    }

    function setupRecalcular() {
        var btn = document.getElementById('btn-recalcular');
        if (btn) {
            btn.addEventListener('click', function() {
                recalcularAlertas();
            });
        }
    }

    // ─── Cleanup ──────────────────────────────────────────────

    function cleanup() {
        if (evolucaoChart) {
            evolucaoChart.destroy();
            evolucaoChart = null;
        }
        alertasData = null;
        resumoData = null;
        expandedAlerts = {};
    }

    // ─── Init ─────────────────────────────────────────────────

    renderKpis(resumoData);
    loadEvolucao();
    loadAlertas();
    setupFiltros();
    setupFiltrosMobile();
    setupTabs();
    setupVerticalChips();
    setupKpiClicks();
    setupRecalcular();
    setupBulkBarButtons();

    // Register cleanup for SPA navigation
    window._cleanupFunctions = window._cleanupFunctions || {};
    window._cleanupFunctions.alertasCentral = cleanup;
})();
</script>
