{{-- Clientes - Autenticado --}}
{{--
    🔴 ESTA TELA NÃO USA MAIS O COCKPIT (`x-cadastro-lista-layout`). O desenho canônico da lista é
    o do acervo de bens (`autenticado/bens/index.blade.php`): cabeçalho NU sobre o cinza da página
    e UMA caixa branca só, com faixa `bg-gray-50` carregando título, contagem e filtros.

    O cockpit empilhava quatro caixas brancas — identidade, filtros, ações em lote e lista —, todas
    com a mesma borda e a mesma margem: a tela virava uma pilha de retângulos em que nada dizia o
    que era moldura e o que era conteúdo, e o topo gastava uma caixa inteira para repetir o nome do
    menu. Com uma caixa só, a borda passa a significar "aqui está a lista", e título, contagem e
    filtros ficam na mesma linha do que governam.

    O componente segue vivo e intocado para `monitoramento/participantes-importados`.

    O que NÃO pode mudar de nome aqui, porque o `<script>` no fim do arquivo e o `mobile-filters.js`
    dependem: `#clientes-container` (raiz que o init procura), `#form-filtros-clientes` com
    `data-mobile-filters` + `data-mobile-filters-native`, `#filtros-clientes-toggle`/`-corpo`,
    `#acoes-lote` (a classe `hidden` é o toggle), `#clientes-list-view`, `#clientes-error-region`.
--}}
<div id="clientes-container" class="min-h-screen bg-gray-100">
<div class="w-full px-4 sm:px-6 lg:px-8 py-4 sm:py-6">

    <div class="flex flex-wrap items-start justify-between gap-4 mb-4">
        <div class="max-w-2xl">
            <p class="text-base font-semibold text-gray-900 mb-1">Cadastros</p>
            <h1 class="text-xl sm:text-2xl font-bold text-gray-900">Clientes</h1>
            <p class="text-sm text-gray-500 mt-1">
                Cadastros operacionais, vínculos com participantes e ações da base de clientes.
            </p>
        </div>

        <a href="/app/cliente/novo" data-link class="inline-flex min-h-[44px] min-w-0 items-center justify-center gap-1.5 rounded bg-gray-800 px-3 py-2 text-sm font-medium text-white transition hover:bg-gray-700 sm:gap-2 sm:px-4">
            <svg class="w-4 h-4 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"></path>
            </svg>
            <span class="truncate sm:hidden">Novo</span>
            <span class="hidden sm:inline">Novo Cliente</span>
        </a>
    </div>

            <div id="clientes-error-region" class="hidden"></div>

            <section class="overflow-hidden rounded border border-gray-300 bg-white" aria-labelledby="clientes-lista-titulo">

            {{-- `data-mobile-filters-native`: o colapso agora é NATIVO da tela e vale em qualquer
                 largura, então o `mobile-filters.js` não deve injetar o dele — sem o atributo o
                 celular ganhava dois botões "Filtros", um dentro do outro. --}}
            {{-- Sem `bg-white rounded border`: a moldura agora é do `<section>`. O form continua
                 envolvendo busca E painel para o Enter submeter com o painel fechado. --}}
            <form id="form-filtros-clientes" method="GET" action="/app/clientes" data-mobile-filters data-mobile-filters-native>
                @php
                    $avancadosCliKeys = ['tipo', 'uf', 'regime', 'status', 'importacao'];
                    $avancadosCliAtivos = collect($avancadosCliKeys)->filter(fn ($k) => ! empty($filtros[$k] ?? null))->count();
                    // Contagem do botão: TODO filtro que está segurando a lista, básico ou
                    // avançado. `ordem` fica de fora — ordenar não esconde linha nenhuma, e
                    // contá-la faria o botão acusar "1 filtro" numa tela sem filtro algum.
                    $filtrosCliKeys = ['busca', 'status_consulta', 'regularidade', 'situacao', ...$avancadosCliKeys];
                    $filtrosCliAtivos = collect($filtrosCliKeys)->filter(fn ($k) => ! empty($filtros[$k] ?? null))->count();
                @endphp

                {{-- Faixa de comando da caixa — o mesmo papel da faixa de `bens/index`: quem é a
                     lista, quantos são, e como estreitá-la, tudo na borda superior dela.
                     Busca sempre à vista e o expansível AO LADO — o arranjo de /app/consultas.
                     Enter na busca submete mesmo com o painel fechado: o input está no form. --}}
                <div class="flex flex-wrap items-center justify-between gap-3 border-b border-gray-200 bg-gray-50 px-4 py-4">
                    <div class="flex items-center gap-2">
                        <h2 id="clientes-lista-titulo" class="text-base font-semibold text-gray-900">Clientes</h2>
                        <span class="rounded px-2 py-1 text-sm font-semibold text-gray-600 tabular-nums" style="background-color: var(--ui-surface-strong)">
                            {{ number_format($clientes->total(), 0, ',', '.') }} {{ $clientes->total() === 1 ? 'cliente' : 'clientes' }}
                        </span>
                    </div>

                    <div class="flex w-full min-w-0 flex-wrap items-center gap-2 sm:w-auto">
                        {{-- `w-full sm:w-72` (e NÃO `flex-1`) pelo mesmo motivo do campo de bens:
                             com `flex-1` os três controles couberam na mesma linha em 390px e a
                             busca desceu para 110px — o placeholder saía cortado em "Nome, CN".
                             Largura cheia força a quebra: busca numa linha, botões na seguinte. --}}
                        <label class="relative block w-full min-w-0 sm:w-72">
                            <span class="sr-only">Buscar cliente</span>
                            <svg class="pointer-events-none absolute left-3 top-1/2 w-4 h-4 -translate-y-1/2 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"></path>
                            </svg>
                            <input
                                type="text"
                                name="busca"
                                id="busca-clientes"
                                value="{{ $filtros['busca'] ?? '' }}"
                                placeholder="Nome, CNPJ ou CPF..."
                                class="w-full border border-gray-300 rounded text-sm py-2.5 pl-10 pr-4 focus:ring-1 focus:ring-gray-400 focus:border-gray-400"
                            >
                        </label>
                        {{-- A contagem no botão conta TODO filtro que segura a lista (menos `ordem`,
                             que ordena sem esconder ninguém): recolhido é diferente de inexistente, e
                             filtro ligado atrás de um painel fechado é a lista curta sem explicação. --}}
                        <button type="button" id="filtros-clientes-toggle" aria-expanded="{{ $filtrosCliAtivos > 0 ? 'true' : 'false' }}" aria-controls="filtros-clientes-corpo"
                                onclick="var c=document.getElementById('filtros-clientes-corpo'); var aberto=c.hasAttribute('hidden'); c.toggleAttribute('hidden'); this.setAttribute('aria-expanded', aberto ? 'true' : 'false'); this.querySelector('[data-seta]').classList.toggle('rotate-180', aberto);"
                                class="inline-flex min-h-[44px] flex-shrink-0 items-center gap-1.5 rounded border border-gray-300 bg-white px-3 py-2.5 text-sm font-semibold text-gray-700 transition-colors hover:bg-gray-50">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M7 12h10M10 18h4"/></svg>
                            Filtros
                            @if($filtrosCliAtivos > 0)
                                <span class="rounded-full px-1.5 text-sm font-semibold text-white" style="background-color:#374151;">{{ $filtrosCliAtivos }}</span>
                            @endif
                            <svg data-seta class="w-3 h-3 flex-shrink-0 text-gray-400 transition-transform {{ $filtrosCliAtivos > 0 ? 'rotate-180' : '' }}" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M6 9l6 6 6-6"/>
                            </svg>
                        </button>
                        {{-- Vinha do `<nav>` de ações do cockpit, que morreu junto com ele. Fica aqui
                             porque age sobre a lista, e não sobre a página. --}}
                        <button type="button" id="btn-dossie-lote-header" class="inline-flex min-h-[44px] min-w-0 flex-shrink-0 items-center justify-center gap-1.5 rounded border border-gray-300 bg-white px-3 py-2.5 text-sm font-medium text-gray-700 transition hover:bg-gray-50 sm:gap-2 sm:px-4">
                            <svg class="w-4 h-4 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path>
                            </svg>
                            <span class="truncate sm:hidden">Dossiê</span>
                            <span class="hidden sm:inline">Dossiê PDF</span>
                        </button>
                    </div>
                </div>{{-- /faixa de comando --}}

                {{-- Painel recolhido é bloco interno da caixa, não card à parte: `px-4 py-4` e
                     `border-b` no lugar do antigo `mt-3` dentro do `p-4`. --}}
                <div id="filtros-clientes-corpo" class="border-b border-gray-200 px-4 py-4" @if($filtrosCliAtivos === 0) hidden @endif>

                    <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-4">
                        <div>
                            <label class="text-sm font-semibold text-gray-500 mb-1 block">Status da consulta</label>
                            <select name="status_consulta" class="w-full border border-gray-300 rounded text-sm py-2.5 px-3 focus:ring-1 focus:ring-gray-400 focus:border-gray-400">
                                <option value="">Qualquer status</option>
                                <option value="nunca" {{ ($filtros['status_consulta'] ?? '') === 'nunca' ? 'selected' : '' }}>Nunca consultado</option>
                                <option value="desatualizada" {{ ($filtros['status_consulta'] ?? '') === 'desatualizada' ? 'selected' : '' }}>Desatualizada (+30 dias)</option>
                                <option value="recente" {{ ($filtros['status_consulta'] ?? '') === 'recente' ? 'selected' : '' }}>Recente (até 30 dias)</option>
                            </select>
                        </div>
                        <div>
                            <label class="text-sm font-semibold text-gray-500 mb-1 block">Regularidade (CND)</label>
                            <select name="regularidade" class="w-full border border-gray-300 rounded text-sm py-2.5 px-3 focus:ring-1 focus:ring-gray-400 focus:border-gray-400">
                                <option value="">Todas</option>
                                <option value="regular" {{ ($filtros['regularidade'] ?? '') === 'regular' ? 'selected' : '' }}>Regular</option>
                                <option value="irregular" {{ ($filtros['regularidade'] ?? '') === 'irregular' ? 'selected' : '' }}>Irregular</option>
                                <option value="indeterminada" {{ ($filtros['regularidade'] ?? '') === 'indeterminada' ? 'selected' : '' }}>Indeterminada</option>
                                <option value="nao_consultado" {{ ($filtros['regularidade'] ?? '') === 'nao_consultado' ? 'selected' : '' }}>Não consultado</option>
                            </select>
                        </div>
                        <div>
                            <label class="text-sm font-semibold text-gray-500 mb-1 block">Situação cadastral</label>
                            <select name="situacao" class="w-full border border-gray-300 rounded text-sm py-2.5 px-3 focus:ring-1 focus:ring-gray-400 focus:border-gray-400">
                                <option value="">Todas</option>
                                <option value="ATIVA" {{ ($filtros['situacao'] ?? '') === 'ATIVA' ? 'selected' : '' }}>Ativa</option>
                                <option value="BAIXADA" {{ ($filtros['situacao'] ?? '') === 'BAIXADA' ? 'selected' : '' }}>Baixada</option>
                                <option value="SUSPENSA" {{ ($filtros['situacao'] ?? '') === 'SUSPENSA' ? 'selected' : '' }}>Suspensa</option>
                                <option value="INAPTA" {{ ($filtros['situacao'] ?? '') === 'INAPTA' ? 'selected' : '' }}>Inapta</option>
                            </select>
                        </div>
                        <div>
                            <label class="text-sm font-semibold text-gray-500 mb-1 block">Ordenar por</label>
                            <select name="ordem" class="w-full border border-gray-300 rounded text-sm py-2.5 px-3 focus:ring-1 focus:ring-gray-400 focus:border-gray-400">
                                <option value="movimentacao" {{ ($filtros['ordem'] ?? 'movimentacao') === 'movimentacao' ? 'selected' : '' }}>Maior movimentação</option>
                                <option value="recentes" {{ ($filtros['ordem'] ?? '') === 'recentes' ? 'selected' : '' }}>Mais recentes</option>
                                <option value="nome" {{ ($filtros['ordem'] ?? '') === 'nome' ? 'selected' : '' }}>Nome (A–Z)</option>
                            </select>
                        </div>
                    </div>

                    {{-- Toggle "Mais filtros" --}}
                    <div class="mt-3">
                        <button type="button" onclick="var a=document.getElementById('filtros-avancados-cli'); a.classList.toggle('hidden'); this.querySelector('svg').classList.toggle('rotate-180');"
                            class="inline-flex items-center gap-1.5 text-sm text-gray-600 hover:text-gray-900 font-medium">
                            <svg class="w-3.5 h-3.5 transition-transform {{ $avancadosCliAtivos > 0 ? 'rotate-180' : '' }}" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path></svg>
                            Mais filtros
                            @if($avancadosCliAtivos > 0)
                                <span class="text-sm text-white rounded-full px-1.5 py-0.5" style="background-color:#374151;">{{ $avancadosCliAtivos }}</span>
                            @endif
                        </button>
                    </div>

                    {{-- Filtros avançados (colapsável) --}}
                    <div id="filtros-avancados-cli" class="{{ $avancadosCliAtivos > 0 ? '' : 'hidden' }} grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-4 mt-3 pt-4 border-t border-gray-200">
                        <div>
                            <label class="text-sm font-semibold text-gray-500 mb-1 block">Tipo de pessoa</label>
                            <select name="tipo" class="w-full border border-gray-300 rounded text-sm py-2.5 px-3 focus:ring-1 focus:ring-gray-400 focus:border-gray-400">
                                <option value="">Todos</option>
                                <option value="PJ" {{ ($filtros['tipo'] ?? '') === 'PJ' ? 'selected' : '' }}>Pessoa Jurídica (CNPJ)</option>
                                <option value="PF" {{ ($filtros['tipo'] ?? '') === 'PF' ? 'selected' : '' }}>Pessoa Física (CPF)</option>
                            </select>
                        </div>
                        <div>
                            <label class="text-sm font-semibold text-gray-500 mb-1 block">UF</label>
                            <select name="uf" class="w-full border border-gray-300 rounded text-sm py-2.5 px-3 focus:ring-1 focus:ring-gray-400 focus:border-gray-400">
                                <option value="">Todas</option>
                                @foreach($ufs ?? [] as $uf)
                                    <option value="{{ $uf }}" {{ ($filtros['uf'] ?? '') === $uf ? 'selected' : '' }}>{{ $uf }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="text-sm font-semibold text-gray-500 mb-1 block">Regime</label>
                            <select name="regime" class="w-full border border-gray-300 rounded text-sm py-2.5 px-3 focus:ring-1 focus:ring-gray-400 focus:border-gray-400">
                                <option value="">Todos</option>
                                <option value="simples nacional" {{ ($filtros['regime'] ?? '') === 'simples nacional' ? 'selected' : '' }}>Simples Nacional</option>
                                <option value="lucro presumido" {{ ($filtros['regime'] ?? '') === 'lucro presumido' ? 'selected' : '' }}>Lucro Presumido</option>
                                <option value="lucro real" {{ ($filtros['regime'] ?? '') === 'lucro real' ? 'selected' : '' }}>Lucro Real</option>
                                <option value="mei" {{ ($filtros['regime'] ?? '') === 'mei' ? 'selected' : '' }}>MEI</option>
                            </select>
                        </div>
                        <div>
                            <label class="text-sm font-semibold text-gray-500 mb-1 block">Cadastro</label>
                            <select name="status" class="w-full border border-gray-300 rounded text-sm py-2.5 px-3 focus:ring-1 focus:ring-gray-400 focus:border-gray-400">
                                <option value="">Todos</option>
                                <option value="ativos" {{ ($filtros['status'] ?? '') === 'ativos' ? 'selected' : '' }}>Ativos</option>
                                <option value="inativos" {{ ($filtros['status'] ?? '') === 'inativos' ? 'selected' : '' }}>Inativos</option>
                            </select>
                        </div>
                        <div>
                            <label class="text-sm font-semibold text-gray-500 mb-1 block">Importação</label>
                            <select name="importacao" class="w-full border border-gray-300 rounded text-sm py-2.5 px-3 focus:ring-1 focus:ring-gray-400 focus:border-gray-400">
                                <option value="">Todas</option>
                                @foreach($importacoes ?? [] as $imp)
                                    <option value="{{ $imp->id }}" {{ (string)($filtros['importacao'] ?? '') === (string)$imp->id ? 'selected' : '' }}>{{ $imp->filename }} · {{ $imp->tipo_efd }} · {{ $imp->created_at?->format('d/m/Y') }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 mt-4 pt-4 border-t border-gray-200">
                        <div class="mobile-filter-actions flex items-center gap-2">
                            <button type="submit" class="bg-gray-800 text-white hover:bg-gray-700 rounded text-sm font-medium px-4 py-2">Filtrar</button>
                            <a href="/app/clientes" data-link class="bg-white border border-gray-300 text-gray-600 hover:bg-gray-50 rounded text-sm font-medium px-4 py-2">Limpar</a>
                        </div>
                    </div>
                </div>{{-- /filtros-clientes-corpo --}}
            </form>

            {{-- Faixa interna da caixa (era um bloco solto entre dois cards). Branca e não
                 `gray-50`: a faixa de comando logo acima já é cinza, e duas cinzas coladas
                 borravam a divisão entre "filtrar a lista" e "agir sobre o que está marcado". --}}
            <div class="flex flex-col gap-2 border-b border-gray-200 px-4 py-2.5 sm:flex-row sm:items-center sm:justify-between">
                <div class="flex flex-wrap items-center gap-x-4 gap-y-2 text-sm">
                    <button type="button" id="btn-selecionar-todos-clientes" class="text-gray-700 hover:text-gray-900 font-medium underline">
                        Selecionar todos (<span id="total-filtrado-clientes">{{ $clientes->total() }}</span>)
                    </button>
                    <button type="button" id="btn-limpar-selecao-clientes" class="text-gray-500 hover:text-gray-700 hidden">Limpar seleção</button>
                </div>
                <span id="total-selecionados-clientes-info" class="text-sm text-gray-500 hidden sm:text-right">
                    <span id="total-selecionados-clientes">0</span> selecionados (todas as páginas)
                </span>
            </div>

            {{-- `hidden` continua sendo o toggle do script — só a moldura mudou. --}}
            <div id="acoes-lote" class="hidden border-b border-gray-200 bg-gray-50 px-4 py-3">
                <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <div class="flex min-w-0 items-center gap-3">
                        <span class="inline-flex items-center justify-center w-8 h-8 rounded text-white text-sm font-bold" id="clientes-selecionados-count" style="background-color: #374151">0</span>
                        <span class="text-sm font-medium text-gray-900"><span id="clientes-selecionados-label">clientes selecionados</span></span>
                    </div>
                    <div class="grid grid-cols-2 gap-2 sm:flex">
                        {{-- Botão único Exportar → modal de formato → overlay. Escopo = clientes
                             SELECIONADOS (POST ids[] via window.exportClientesIds). --}}
                        <x-export-menu id="modal-exportar-clientes" titulo="Exportar clientes"
                                       descricao="O arquivo cobre os clientes selecionados na grade."
                                       overlay="download-overlay-clientes">
                            <x-export-grupo label="Documento" />
                            <x-export-option format="pdf" modal-id="modal-exportar-clientes"
                                             overlay="download-overlay-clientes"
                                             post-path="/app/clientes/exportar-pdf" ids-fn="exportClientesIds" senha
                                             vazio-msg="Selecione ao menos um cliente para exportar."
                                             descricao="Panorama da carteira em uma folha." />
                            <x-export-grupo label="Planilhas" />
                            <x-export-option format="xlsx" modal-id="modal-exportar-clientes"
                                             overlay="download-overlay-clientes"
                                             post-path="/app/clientes/exportar-xlsx" ids-fn="exportClientesIds"
                                             vazio-msg="Selecione ao menos um cliente para exportar."
                                             descricao="Uma linha por cliente: movimentado, regularidade e última consulta." />
                            <x-export-option format="csv" modal-id="modal-exportar-clientes"
                                             overlay="download-overlay-clientes"
                                             post-path="/app/clientes/exportar-csv" ids-fn="exportClientesIds"
                                             vazio-msg="Selecione ao menos um cliente para exportar."
                                             descricao="Mesmas colunas do XLSX, uma linha por cliente." />
                        </x-export-menu>
                        <button type="button" id="btn-dossie-lote" class="auth-control inline-flex items-center justify-center gap-2 rounded border border-gray-300 bg-white text-gray-700 transition hover:bg-gray-50">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path>
                            </svg>
                            Dossiê PDF
                        </button>
                        <button type="button" id="btn-consultar-selecionados" class="auth-control inline-flex items-center justify-center gap-2 rounded bg-gray-800 text-white transition hover:bg-gray-700">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"></path>
                            </svg>
                            Consultar
                        </button>
                        <button type="button" id="btn-bulk-delete" class="auth-control inline-flex items-center justify-center gap-2 rounded border text-white transition hover:opacity-90" style="background-color: #b91c1c; border-color: var(--ui-tint-red-border)">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"></path>
                            </svg>
                            Deletar
                        </button>
                        <button type="button" id="btn-limpar-selecao" class="px-3 py-2 rounded border border-gray-300 bg-white text-gray-700 text-sm font-medium transition hover:bg-gray-50 sm:px-4">Limpar</button>
                    </div>
                </div>
            </div>

            <div id="clientes-list-view">
                <div class="overflow-x-auto">
                        {{-- min-w: sem ele o table-fixed espreme a coluna de nome a ~0 no mobile em vez
                             de acionar o scroll horizontal do overflow-x-auto --}}
                        <table class="w-full min-w-[960px] table-fixed">
                            <thead>
                                <tr class="border-b border-gray-300">
                                    <th class="w-10 px-3 py-2.5 text-left bg-gray-50">
                                        <input type="checkbox" id="select-all-clientes" class="w-4 h-4 rounded border-gray-300 text-gray-700 focus:ring-1 focus:ring-gray-400 focus:border-gray-400">
                                    </th>
                                    <th class="px-4 py-3 text-left text-sm font-semibold text-gray-600 bg-gray-50">Cliente</th>
                                    <th class="w-[160px] px-4 py-3 text-right text-sm font-semibold text-gray-600 bg-gray-50">Movimentação</th>
                                    <th class="hidden lg:table-cell w-[140px] px-4 py-3 text-center text-sm font-semibold text-gray-600 bg-gray-50">Regime</th>
                                    <th class="w-[280px] px-4 py-3 text-center text-sm font-semibold text-gray-600 bg-gray-50">Situação / Certidões</th>
                                    <th class="w-[140px] px-4 py-3 text-center text-sm font-semibold text-gray-600 bg-gray-50">Participantes</th>
                                    <th class="w-20 px-4 py-3 text-right text-sm font-semibold text-gray-600 bg-gray-50">Ações</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100" id="clientes-tbody">
                                @forelse($clientes as $cliente)
                                    <tr class="hover:bg-gray-50/50 transition-colors cliente-row" data-cliente-id="{{ $cliente->id }}">
                                        <td class="px-3 py-3">
                                            @unless($cliente->is_empresa_propria)
                                                <input type="checkbox" class="cliente-checkbox w-4 h-4 rounded border-gray-300 text-gray-700 focus:ring-1 focus:ring-gray-400 focus:border-gray-400" data-id="{{ $cliente->id }}">
                                            @endunless
                                        </td>
                                        <td class="px-3 py-3">
                                            <div class="flex items-center gap-2 min-w-0">
                                                <a
                                                    href="/app/cliente/{{ $cliente->id }}"
                                                    data-link
                                                    class="text-base font-semibold text-gray-900 hover:text-gray-600 hover:underline truncate max-w-full"
                                                    title="{{ $cliente->razao_social ?? $cliente->nome ?? '-' }}"
                                                >
                                                    {{ $cliente->razao_social ?? $cliente->nome ?? '-' }}
                                                </a>
                                                <span class="whitespace-nowrap px-2 py-0.5 rounded text-sm font-semibold text-white flex-shrink-0" style="background-color: {{ $cliente->tipo_pessoa === 'PJ' ? '#374151' : '#9ca3af' }}">
                                                    {{ $cliente->tipo_pessoa }}
                                                </span>
                                                @if($cliente->is_empresa_propria)
                                                    <span class="whitespace-nowrap px-2 py-0.5 rounded text-sm font-semibold text-white flex-shrink-0" style="background-color: #047857">Empresa Própria</span>
                                                @endif
                                            </div>
                                            @if($cliente->nome_fantasia)
                                                <div class="text-sm text-gray-500 mt-1">
                                                    <a
                                                        href="/app/cliente/{{ $cliente->id }}"
                                                        data-link
                                                        class="text-gray-600 hover:text-gray-900 hover:underline"
                                                    >
                                                        {{ $cliente->nome_fantasia }}
                                                    </a>
                                                </div>
                                            @elseif($cliente->tipo_pessoa === 'PJ' && $cliente->nome)
                                                <div class="text-sm text-gray-500 mt-1">
                                                    <a
                                                        href="/app/cliente/{{ $cliente->id }}"
                                                        data-link
                                                        class="text-gray-600 hover:text-gray-900 hover:underline"
                                                    >
                                                        {{ $cliente->nome }}
                                                    </a>
                                                </div>
                                            @endif
                                            <div class="text-base font-mono text-gray-700 mt-1" title="{{ $cliente->documento_formatado }}">
                                                {{ $cliente->documento_formatado }}
                                            </div>
                                            <div class="mt-1 flex items-center gap-2 flex-wrap">
                                                <span class="inline-flex items-center whitespace-nowrap px-2 py-0.5 rounded text-sm font-semibold text-white" style="background-color: {{ $cliente->consulta_status_hex }}">
                                                    {{ $cliente->consulta_status_label }}
                                                </span>
                                            </div>
                                            <div class="text-sm text-gray-500 mt-1">
                                                {{ $cliente->consulta_status_meta }}
                                            </div>
                                        </td>
                                        <td class="px-3 py-3 text-right align-middle">
                                            @if(($cliente->mov_qtd ?? 0) > 0)
                                                <div class="text-sm font-semibold text-gray-900 whitespace-nowrap" title="Valor total movimentado nas notas desta empresa (EFD + XML, sem duplicar a mesma nota; entradas + saídas)">
                                                    R$&nbsp;{{ number_format($cliente->mov_valor, 2, ',', '.') }}
                                                </div>
                                                <div class="text-sm mt-0.5 whitespace-nowrap">
                                                    <span style="color:#2563eb" title="Entradas (compras)">↓ {{ number_format($cliente->mov_entradas, 0, ',', '.') }}</span>
                                                    <span class="text-gray-300 mx-0.5">·</span>
                                                    <span style="color:var(--ui-tint-green-text)" title="Saídas (vendas)">↑ {{ number_format($cliente->mov_saidas, 0, ',', '.') }}</span>
                                                </div>
                                                <div class="text-sm text-gray-500 mt-0.5 whitespace-nowrap">
                                                    {{ number_format($cliente->mov_qtd, 0, ',', '.') }} {{ $cliente->mov_qtd === 1 ? 'nota' : 'notas' }}@if($cliente->mov_ultima_nota) · até {{ $cliente->mov_ultima_nota }}@endif
                                                </div>
                                            @else
                                                <span class="text-sm text-gray-500">Sem notas fiscais</span>
                                            @endif
                                        </td>
                                        <td class="hidden lg:table-cell px-3 py-3 text-center text-sm text-gray-700">
                                            <x-regime-tributario :valor="$cliente->regime_tributario" :nota="$cliente->regime_tributario_nota" />
                                        </td>
                                        <td class="px-3 py-3 text-center">
                                            <div class="flex flex-col items-center gap-1" title="{{ $cliente->situacao_cadastral ?? '' }}">
                                                <div class="flex items-center justify-center gap-1.5 flex-wrap">
                                                    @if(($cliente->situacao_cadastral ?? '') === 'ATIVA')
                                                        <span class="whitespace-nowrap px-2 py-0.5 rounded text-sm font-semibold text-white whitespace-nowrap" style="background-color: #047857" title="Situação cadastral (Receita Federal)">Ativa</span>
                                                    @elseif($cliente->situacao_cadastral)
                                                        <span class="whitespace-nowrap px-2 py-0.5 rounded text-sm font-semibold text-white whitespace-nowrap" style="background-color: #b45309" title="Situação cadastral (Receita Federal)">{{ $cliente->situacao_cadastral }}</span>
                                                    @else
                                                        <span class="whitespace-nowrap px-2 py-0.5 rounded text-sm font-semibold text-white whitespace-nowrap" style="background-color: #9ca3af" title="Situação cadastral">{{ $cliente->ativo ? 'Ativo' : 'Inativo' }}</span>
                                                    @endif
                                                    @forelse($cliente->certidoes_badges ?? [] as $b)
                                                        <span class="whitespace-nowrap px-2 py-0.5 rounded text-sm font-semibold text-white whitespace-nowrap" style="background-color: {{ $b['hex'] }}" title="{{ $b['titulo'] }}: {{ $b['label'] }}">{{ $b['curto'] }}</span>
                                                    @empty
                                                        <span class="whitespace-nowrap px-2 py-0.5 rounded text-sm font-semibold text-white whitespace-nowrap" style="background-color: #9ca3af">Sem certidões consultadas</span>
                                                    @endforelse
                                                </div>
                                            </div>
                                        </td>
                                        <td class="px-3 py-3 text-center text-sm text-gray-700">
                                            {{ number_format($cliente->participantes_count ?? 0, 0, ',', '.') }}
                                        </td>
                                        <td class="px-3 py-3 text-right align-middle">
                                            <x-acoes-menu trigger="kebab">
                                                <x-acoes-item href="/app/cliente/{{ $cliente->id }}" data-link>Ver cadastro</x-acoes-item>
                                                <x-acoes-item href="/app/cliente/{{ $cliente->id }}/editar" data-link>Editar</x-acoes-item>
                                                @unless($cliente->is_empresa_propria)
                                                    <x-acoes-item variant="danger"
                                                        data-excluir-cliente="{{ $cliente->id }}"
                                                        data-nome="{{ $cliente->razao_social ?? $cliente->nome ?? '' }}"
                                                        data-documento="{{ $cliente->documento_formatado }}">Excluir</x-acoes-item>
                                                @endunless
                                            </x-acoes-menu>
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="7" class="px-6 py-12 text-center">
                                            <div class="flex flex-col items-center">
                                                <svg class="w-16 h-16 text-gray-300 mb-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z"></path>
                                                </svg>
                                                <h3 class="text-lg font-semibold text-gray-900 mb-2">Nenhum cliente encontrado</h3>
                                                <p class="text-sm text-gray-600 mb-4">Ajuste os filtros ou cadastre um novo cliente.</p>
                                                <a href="/app/cliente/novo" data-link class="inline-flex items-center gap-2 px-4 py-2 rounded bg-gray-800 text-white text-sm font-medium transition hover:bg-gray-700">
                                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"></path>
                                                    </svg>
                                                    Cadastrar Cliente
                                                </a>
                                            </div>
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                {{-- Estado vazio agora é renderizado pelo @forelse acima.
                    <div class="text-center py-12 px-6">
                        <svg class="w-16 h-16 text-gray-300 mx-auto mb-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0z"></path>
                        </svg>
                        <h3 class="text-lg font-semibold text-gray-900 mb-2">Nenhum cliente encontrado</h3>
                        <p class="text-sm text-gray-600 mb-4">Ajuste os filtros ou cadastre um novo cliente.</p>
                        <a href="/app/cliente/novo" data-link class="inline-flex items-center px-4 py-2 bg-gray-800 text-white rounded text-sm font-medium hover:bg-gray-700 transition-colors gap-2">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"></path>
                            </svg>
                            Cadastrar Cliente
                        </a>
                    </div>
                --}}
                @if($clientes->hasPages())
                    <div class="border-t border-gray-200 px-4 py-3">
                        <div class="flex items-center justify-between gap-3">
                            <p class="text-sm text-gray-500">
                                Mostrando {{ $clientes->firstItem() }}-{{ $clientes->lastItem() }} de {{ $clientes->total() }}
                            </p>
                            <div>
                                {{ $clientes->links() }}
                            </div>
                        </div>
                    </div>
                @endif
            </div>{{-- /clientes-list-view --}}
            </section>

</div>
</div>

{{-- Exclusão: o fundo não fecha e o peso visual fica no botão que PRESERVA — não há desfazer. --}}
<x-modal-painel id="modal-excluir" titulo="Excluir cliente?" largura="28rem" :fundo="false"
                fechar-id="btn-cancelar-exclusao">
    <div class="space-y-2">
        <p class="text-sm text-gray-700"><span class="font-medium" id="modal-excluir-documento"></span> — <span id="modal-excluir-nome"></span></p>
        <p class="text-sm text-gray-500 leading-relaxed">O cliente será removido permanentemente. Os participantes vinculados serão mantidos.</p>
        <p class="text-sm font-medium" style="color: var(--ui-tint-red-text)">Esta ação não pode ser desfeita.</p>
    </div>
    <x-slot:rodape>
        <div class="flex items-center gap-2">
            <x-botao-modal variante="perigo-saida" id="btn-confirmar-exclusao">Excluir</x-botao-modal>
            <x-botao-modal id="btn-cancelar-exclusao-rodape">Manter cliente</x-botao-modal>
        </div>
    </x-slot:rodape>
</x-modal-painel>

<x-modal-painel id="modal-bulk-delete" largura="28rem" :fundo="false" fechar-id="btn-cancelar-bulk-delete">
    <x-slot:titulo>Excluir <span id="modal-bulk-delete-count">0</span> <span id="modal-bulk-delete-label">clientes</span>?</x-slot:titulo>
    <div class="space-y-2">
        <p class="text-sm text-gray-500 leading-relaxed">Os clientes serão removidos permanentemente. Os participantes vinculados serão mantidos.</p>
        <p class="text-sm font-medium" style="color: var(--ui-tint-red-text)">Esta ação não pode ser desfeita.</p>
    </div>
    <x-slot:rodape>
        <div class="flex items-center gap-2">
            <x-botao-modal variante="perigo-saida" id="btn-confirmar-bulk-delete">Excluir</x-botao-modal>
            <x-botao-modal id="btn-cancelar-bulk-delete-rodape">Manter clientes</x-botao-modal>
        </div>
    </x-slot:rodape>
</x-modal-painel>

{{-- Overlay do download (spinner) — usado pelo modal Exportar (POST ids[] via iframe) --}}
<x-download-overlay id="download-overlay-clientes" texto="Gerando arquivo…" />

<x-modal-painel id="modal-dossie-lote" titulo="Gerar dossiê (PDF)" largura="28rem"
                subtitulo="Um PDF por cliente, com os participantes de maior volume EFD."
                fechar-id="btn-cancelar-dossie-lote">
    <label class="block text-sm text-gray-500 mb-1" for="dossie-lote-cliente">Cliente</label>
    <select id="dossie-lote-cliente" class="w-full text-sm py-2.5 px-3 border border-gray-300 rounded mb-4">
        <option value="selecionados" id="dossie-lote-opt-selecionados" class="hidden">Clientes selecionados</option>
        <option value="">Todos os clientes (carteira)</option>
        @foreach($clientesDossie ?? [] as $cli)
            @if($cli->is_empresa_propria)
                <option value="{{ $cli->id }}">★ {{ $cli->nome ?: $cli->documento }} (Minha Empresa)</option>
            @else
                <option value="{{ $cli->id }}">{{ $cli->nome ?: $cli->documento }}</option>
            @endif
        @endforeach
    </select>
    <label class="block text-sm text-gray-500 mb-1" for="dossie-lote-top">Participantes por cliente</label>
    <select id="dossie-lote-top" class="w-full text-sm py-2.5 px-3 border border-gray-300 rounded">
        <option value="10" selected>Top 10 por volume</option>
        <option value="20">Top 20 por volume</option>
        <option value="50">Top 50 por volume</option>
    </select>

    <x-slot:rodape>
        <x-acoes-modal fechar-id="btn-cancelar-dossie-lote-rodape">
            <x-botao-modal id="btn-confirmar-dossie-lote">Gerar PDF</x-botao-modal>
        </x-acoes-modal>
    </x-slot:rodape>
</x-modal-painel>


<script>
(function() {
    'use strict';

    var STORAGE_KEY = 'clientes_selecionados';

    function initClientes() {
        var container = document.getElementById('clientes-container');
        if (!container || container.dataset.initialized === '1') return;
        container.dataset.initialized = '1';
        var errorRegion = document.getElementById('clientes-error-region');

        // Auto-aplica os filtros ao mudar qualquer select (sem AJAX; form-submit).
        var formFiltrosClientes = container.querySelector('form[action="/app/clientes"]');
        if (formFiltrosClientes) {
            formFiltrosClientes.querySelectorAll('select').forEach(function (sel) {
                sel.addEventListener('change', function () {
                    if (typeof formFiltrosClientes.requestSubmit === 'function') {
                        formFiltrosClientes.requestSubmit();
                    } else {
                        formFiltrosClientes.submit();
                    }
                });
            });
        }

        var clientesSelecionados = carregarSelecao();
        var selectAll = document.getElementById('select-all-clientes');
        var btnSelecionarTodos = document.getElementById('btn-selecionar-todos-clientes');
        var btnLimparSelecaoGlobal = document.getElementById('btn-limpar-selecao-clientes');

        function carregarSelecao() {
            try {
                var raw = sessionStorage.getItem(STORAGE_KEY);
                if (raw) return new Set(JSON.parse(raw).map(Number));
            } catch (e) {}
            return new Set();
        }

        function salvarSelecao(setIds) {
            try {
                sessionStorage.setItem(STORAGE_KEY, JSON.stringify(Array.from(setIds)));
            } catch (e) {}
        }

        function limparSelecaoStorage() {
            try {
                sessionStorage.removeItem(STORAGE_KEY);
            } catch (e) {}
        }

        function atualizarBarraAcoes() {
            var total = clientesSelecionados.size;
            var acoesLote = document.getElementById('acoes-lote');
            var totalInfo = document.getElementById('total-selecionados-clientes-info');
            var totalSelecionados = document.getElementById('total-selecionados-clientes');
            var countBadge = document.getElementById('clientes-selecionados-count');
            var label = document.getElementById('clientes-selecionados-label');
            var btnLimparGlobal = document.getElementById('btn-limpar-selecao-clientes');

            if (acoesLote) acoesLote.classList.toggle('hidden', total === 0);
            if (totalInfo) totalInfo.classList.toggle('hidden', total === 0);
            if (btnLimparGlobal) btnLimparGlobal.classList.toggle('hidden', total === 0);
            if (totalSelecionados) totalSelecionados.textContent = total;
            if (countBadge) countBadge.textContent = total;
            if (label) label.textContent = total === 1 ? 'cliente selecionado' : 'clientes selecionados';

            if (!selectAll) return;
            var checkboxes = Array.from(container.querySelectorAll('.cliente-checkbox'));
            var checked = 0;
            checkboxes.forEach(function(cb) {
                if (cb.checked) checked++;
            });
            selectAll.checked = checked > 0 && checked === checkboxes.length && checkboxes.length > 0;
            selectAll.indeterminate = checked > 0 && checked <checkboxes.length;
            selectAll.disabled = checkboxes.length === 0;
            salvarSelecao(clientesSelecionados);
        }

        function sincronizarCheckboxesCliente(id, checked) {
            container.querySelectorAll('.cliente-checkbox[data-id="' + id + '"]').forEach(function(cb) {
                cb.checked = checked;
            });
        }

        function sincronizarCheckboxes() {
            container.querySelectorAll('.cliente-checkbox').forEach(function(cb) {
                var id = Number(cb.dataset.id);
                cb.checked = clientesSelecionados.has(id);
            });
        }

        function removerClienteDaTela(id) {
            container.querySelectorAll('tr[data-cliente-id="' + id + '"]').forEach(function(row) {
                row.remove();
            });
        }

        if (selectAll) {
            selectAll.addEventListener('change', function() {
                container.querySelectorAll('.cliente-checkbox').forEach(function(cb) {
                    var id = parseInt(cb.dataset.id, 10);
                    cb.checked = selectAll.checked;
                    if (selectAll.checked) {
                        clientesSelecionados.add(id);
                    } else {
                        clientesSelecionados.delete(id);
                    }
                });
                atualizarBarraAcoes();
            });
        }

        container.addEventListener('change', function(event) {
            if (!event.target.classList.contains('cliente-checkbox')) return;
            var id = parseInt(event.target.dataset.id, 10);
            sincronizarCheckboxesCliente(id, event.target.checked);
            if (event.target.checked) {
                clientesSelecionados.add(id);
            } else {
                clientesSelecionados.delete(id);
            }
            atualizarBarraAcoes();
        });

        if (btnSelecionarTodos) {
            btnSelecionarTodos.addEventListener('click', async function() {
                btnSelecionarTodos.disabled = true;
                btnSelecionarTodos.textContent = 'Carregando...';

                try {
                    clearInlineError();
                    var params = new URLSearchParams();
                    var filtrosForm = container.querySelector('form[action="/app/clientes"]');

                    if (filtrosForm) {
                        ['status', 'tipo', 'regime', 'situacao', 'uf', 'busca', 'importacao', 'regularidade', 'status_consulta'].forEach(function(name) {
                            var field = filtrosForm.querySelector('[name="' + name + '"]');
                            if (field && field.value) params.set(name, field.value);
                        });
                    }

                    var url = '/app/clientes/todos-ids' + (params.toString() ? '?' + params.toString() : '');
                    var res = await fetch(url, {
                        headers: {
                            'X-Requested-With': 'XMLHttpRequest',
                            'Accept': 'application/json',
                        },
                    });

                    var data = await res.json();
                    if (!data.success) throw new Error('Erro ao buscar IDs');

                    data.ids.forEach(function(id) { clientesSelecionados.add(Number(id)); });
                    sincronizarCheckboxes();
                    atualizarBarraAcoes();

                    window.showToast && window.showToast(data.total + ' clientes selecionados', 'success');
                } catch (err) {
                    console.error('[Clientes] Erro ao selecionar todos:', err);
                    showInlineError('Erro ao selecionar todos os clientes', 'clientes-selecionar-todos');
                } finally {
                    var totalEl = document.getElementById('total-filtrado-clientes');
                    var total = totalEl ? totalEl.textContent : '?';
                    btnSelecionarTodos.disabled = false;
                    btnSelecionarTodos.innerHTML = 'Selecionar todos (<span id="total-filtrado-clientes">' + total + '</span>)';
                }
            });
        }

        function limparSelecao() {
            clientesSelecionados.clear();
            limparSelecaoStorage();
            sincronizarCheckboxes();
            atualizarBarraAcoes();
        }

        var btnLimparSelecao = document.getElementById('btn-limpar-selecao');
        if (btnLimparSelecao) btnLimparSelecao.addEventListener('click', limparSelecao);
        if (btnLimparSelecaoGlobal) btnLimparSelecaoGlobal.addEventListener('click', limparSelecao);

        sincronizarCheckboxes();
        atualizarBarraAcoes();

        // Abrir/fechar/posicionar do menu fica por conta do componente padrão de ações.
        // Aqui só escutamos o clique no item "Excluir" — delegado em document, sobrevive aos
        // swaps do SPA (cleanup registrado abaixo).
        function _clientesOnExcluirClick(event) {
            var btn = event.target.closest('[data-excluir-cliente]');
            if (!btn) return;
            abrirModalExclusao(btn.dataset.excluirCliente, btn.dataset.nome, btn.dataset.documento);
        }
        document.addEventListener('click', _clientesOnExcluirClick);
        if (!window._cleanupFunctions) window._cleanupFunctions = {};
        window._cleanupFunctions.clientes = function () {
            document.removeEventListener('click', _clientesOnExcluirClick);
        };

        var modalExcluir = document.getElementById('modal-excluir');
        var modalExcluirNome = document.getElementById('modal-excluir-nome');
        var modalExcluirDocumento = document.getElementById('modal-excluir-documento');
        var btnCancelarExclusao = document.getElementById('btn-cancelar-exclusao');
        var btnConfirmarExclusao = document.getElementById('btn-confirmar-exclusao');
        var clienteIdParaExcluir = null;

        function abrirModalExclusao(id, nome, documento) {
            clienteIdParaExcluir = id;
            if (modalExcluirNome) modalExcluirNome.textContent = nome || 'Sem nome';
            if (modalExcluirDocumento) modalExcluirDocumento.textContent = documento || '';
            window.modalPainel('modal-excluir', true);
        }

        function fecharModalExclusao() {
            clienteIdParaExcluir = null;
            window.modalPainel('modal-excluir', false);
        }

        // Duas saídas para o mesmo fecha: o X da faixa e o botão do rodapé.
        ['btn-cancelar-exclusao', 'btn-cancelar-exclusao-rodape'].forEach(function (id) {
            var b = document.getElementById(id);
            if (b) b.addEventListener('click', fecharModalExclusao);
        });

        if (btnConfirmarExclusao) {
            btnConfirmarExclusao.addEventListener('click', function() {
                if (!clienteIdParaExcluir) return;
                var tokenMeta = document.querySelector('meta[name="csrf-token"]');
                btnConfirmarExclusao.disabled = true;
                btnConfirmarExclusao.textContent = 'Excluindo...';

                fetch('/app/cliente/' + clienteIdParaExcluir, {
                    method: 'DELETE',
                    headers: {
                        'X-CSRF-TOKEN': tokenMeta ? tokenMeta.content : '',
                        'X-Requested-With': 'XMLHttpRequest',
                        'Accept': 'application/json',
                    },
                })
                    .then(function(res) { return res.json(); })
                    .then(function(data) {
                        clearInlineError();
                        if (!data.success) throw new Error(data.message || 'Erro ao excluir cliente');
                        removerClienteDaTela(clienteIdParaExcluir);
                        clientesSelecionados.delete(parseInt(clienteIdParaExcluir, 10));
                        atualizarBarraAcoes();
                        fecharModalExclusao();
                        if (window.showToast) window.showToast(data.message || 'Cliente excluído com sucesso.', 'success');
                    })
                    .catch(function(err) {
                        showInlineError(err.message || 'Erro ao excluir cliente', 'clientes-excluir');
                    })
                    .finally(function() {
                        btnConfirmarExclusao.disabled = false;
                        btnConfirmarExclusao.textContent = 'Excluir';
                    });
            });
        }

        var modalBulkDelete = document.getElementById('modal-bulk-delete');
        var btnBulkDelete = document.getElementById('btn-bulk-delete');
        var btnCancelarBulkDelete = document.getElementById('btn-cancelar-bulk-delete');
        var btnConfirmarBulkDelete = document.getElementById('btn-confirmar-bulk-delete');
        var modalBulkDeleteCount = document.getElementById('modal-bulk-delete-count');
        var modalBulkDeleteLabel = document.getElementById('modal-bulk-delete-label');

        function abrirModalBulkDelete() {
            if (clientesSelecionados.size === 0 || !modalBulkDelete) return;
            if (modalBulkDeleteCount) modalBulkDeleteCount.textContent = clientesSelecionados.size;
            if (modalBulkDeleteLabel) modalBulkDeleteLabel.textContent = clientesSelecionados.size === 1 ? 'cliente' : 'clientes';
            window.modalPainel('modal-bulk-delete', true);
        }

        function fecharModalBulkDelete() {
            window.modalPainel('modal-bulk-delete', false);
        }

        if (btnBulkDelete) btnBulkDelete.addEventListener('click', abrirModalBulkDelete);
        ['btn-cancelar-bulk-delete', 'btn-cancelar-bulk-delete-rodape'].forEach(function (id) {
            var b = document.getElementById(id);
            if (b) b.addEventListener('click', fecharModalBulkDelete);
        });

        if (btnConfirmarBulkDelete) {
            btnConfirmarBulkDelete.addEventListener('click', function() {
                if (clientesSelecionados.size === 0) return;
                var tokenMeta = document.querySelector('meta[name="csrf-token"]');
                var ids = Array.from(clientesSelecionados);
                btnConfirmarBulkDelete.disabled = true;
                btnConfirmarBulkDelete.textContent = 'Excluindo...';

                fetch('/app/clientes/bulk-delete', {
                    method: 'DELETE',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': tokenMeta ? tokenMeta.content : '',
                        'X-Requested-With': 'XMLHttpRequest',
                        'Accept': 'application/json',
                    },
                    body: JSON.stringify({ ids: ids }),
                })
                    .then(function(res) { return res.json(); })
                    .then(function(data) {
                        clearInlineError();
                        if (!data.success) throw new Error(data.message || 'Erro ao excluir clientes');
                        ids.forEach(function(id) {
                            removerClienteDaTela(id);
                        });
                        limparSelecao();
                        fecharModalBulkDelete();
                        if (window.showToast) window.showToast(data.message || 'Clientes excluídos com sucesso.', 'success');
                    })
                    .catch(function(err) {
                        showInlineError(err.message || 'Erro ao excluir clientes', 'clientes-excluir-lote');
                    })
                    .finally(function() {
                        btnConfirmarBulkDelete.disabled = false;
                        btnConfirmarBulkDelete.textContent = 'Excluir';
                    });
            });
        }

        // Dossiê em lote: no modal o usuário escolhe o cliente (selecionados, carteira
        // inteira ou 1 específico) e o top N de participantes por volume. O submit é
        // form POST (não fetch) para o navegador tratar a resposta como download,
        // mantendo a página atual intacta.
        var modalDossieLote = document.getElementById('modal-dossie-lote');
        var btnCancelarDossieLote = document.getElementById('btn-cancelar-dossie-lote');
        var btnConfirmarDossieLote = document.getElementById('btn-confirmar-dossie-lote');
        var selectDossieCliente = document.getElementById('dossie-lote-cliente');

        function abrirModalDossieLote() {
            if (!modalDossieLote) return;
            // Opção "Clientes selecionados" só existe quando há seleção — e vira o default.
            var opt = document.getElementById('dossie-lote-opt-selecionados');
            if (opt) {
                var total = clientesSelecionados.size;
                opt.classList.toggle('hidden', total === 0);
                opt.disabled = total === 0;
                opt.textContent = 'Clientes selecionados (' + total + ')';
                if (selectDossieCliente) {
                    selectDossieCliente.value = total > 0 ? 'selecionados' : '';
                }
            }
            window.modalPainel('modal-dossie-lote', true);
        }

        function fecharModalDossieLote() {
            window.modalPainel('modal-dossie-lote', false);
        }

        ['btn-dossie-lote', 'btn-dossie-lote-header'].forEach(function(btnId) {
            var btn = document.getElementById(btnId);
            if (btn) btn.addEventListener('click', abrirModalDossieLote);
        });
        ['btn-cancelar-dossie-lote', 'btn-cancelar-dossie-lote-rodape'].forEach(function (id) {
            var b = document.getElementById(id);
            if (b) b.addEventListener('click', fecharModalDossieLote);
        });

        function submitDossieLote(ids) {
            var tokenMeta = document.querySelector('meta[name="csrf-token"]');
            var topSelect = document.getElementById('dossie-lote-top');
            var form = document.createElement('form');
            form.method = 'POST';
            form.action = '/app/clientes/dossie-lote';
            form.style.display = 'none';

            var token = document.createElement('input');
            token.type = 'hidden';
            token.name = '_token';
            token.value = tokenMeta ? tokenMeta.content : '';
            form.appendChild(token);

            var top = document.createElement('input');
            top.type = 'hidden';
            top.name = 'top';
            top.value = topSelect ? topSelect.value : '10';
            form.appendChild(top);

            ids.forEach(function(id) {
                var input = document.createElement('input');
                input.type = 'hidden';
                input.name = 'ids[]';
                input.value = id;
                form.appendChild(input);
            });

            document.body.appendChild(form);
            form.submit();
            document.body.removeChild(form);
            fecharModalDossieLote();
            if (window.showToast) window.showToast('Gerando dossiê... o download começa em instantes.', 'info');
        }

        if (btnConfirmarDossieLote) {
            btnConfirmarDossieLote.addEventListener('click', async function() {
                var escolha = selectDossieCliente ? selectDossieCliente.value : '';

                if (escolha === 'selecionados') {
                    if (clientesSelecionados.size === 0) return;
                    submitDossieLote(Array.from(clientesSelecionados));
                    return;
                }

                if (escolha !== '') {
                    submitDossieLote([escolha]);
                    return;
                }

                // Carteira inteira: busca os ids respeitando os filtros ativos da tela
                // (mesma fonte do "Selecionar todos").
                btnConfirmarDossieLote.disabled = true;
                btnConfirmarDossieLote.textContent = 'Carregando...';
                try {
                    clearInlineError();
                    var params = new URLSearchParams();
                    var filtrosForm = container.querySelector('form[action="/app/clientes"]');
                    if (filtrosForm) {
                        ['status', 'tipo', 'regime', 'situacao', 'uf', 'busca', 'importacao', 'regularidade', 'status_consulta'].forEach(function(name) {
                            var field = filtrosForm.querySelector('[name="' + name + '"]');
                            if (field && field.value) params.set(name, field.value);
                        });
                    }
                    var url = '/app/clientes/todos-ids' + (params.toString() ? '?' + params.toString() : '');
                    var res = await fetch(url, {
                        headers: {
                            'X-Requested-With': 'XMLHttpRequest',
                            'Accept': 'application/json',
                        },
                    });
                    var data = await res.json();
                    if (!data.success) throw new Error('Erro ao buscar clientes');
                    if (!data.ids || data.ids.length === 0) throw new Error('Nenhum cliente para gerar o dossiê');
                    submitDossieLote(data.ids);
                } catch (err) {
                    console.error('[Clientes] Erro no dossiê em lote:', err);
                    showInlineError(err.message || 'Erro ao gerar o dossiê em lote', 'clientes-dossie-lote');
                } finally {
                    btnConfirmarDossieLote.disabled = false;
                    btnConfirmarDossieLote.textContent = 'Gerar PDF';
                }
            });
        }

        // Escopo dos exports (PDF/XLSX/CSV): os clientes selecionados na grade. O componente
        // export-option monta o POST ids[] num iframe oculto e cuida do overlay/cookie.
        window.exportClientesIds = function() {
            return Array.from(clientesSelecionados);
        };

        var btnConsultarSelecionados = document.getElementById('btn-consultar-selecionados');
        if (btnConsultarSelecionados) {
            btnConsultarSelecionados.addEventListener('click', function() {
                if (window.showToast) window.showToast('Consulta em lote por cliente permanece indisponível nesta tela.', 'info');
            });
        }

        function showInlineError(message, action) {
            if (window.showInlineError) {
                if (errorRegion) errorRegion.classList.remove('hidden');
                window.showInlineError(errorRegion, {
                    message: message,
                    context: {
                        action: action || 'clientes',
                        url: window.location.pathname + window.location.search,
                    },
                });
                return;
            }

            if (window.showToast) window.showToast(message, 'error');
        }

        function clearInlineError() {
            if (window.clearInlineError) {
                window.clearInlineError(errorRegion);
                if (errorRegion) errorRegion.classList.add('hidden');
            }
        }
    }

    window.initClientes = initClientes;

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initClientes, { once: true });
    } else {
        initClientes();
    }
})();
</script>
