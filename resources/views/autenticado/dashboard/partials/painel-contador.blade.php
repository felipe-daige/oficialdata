{{-- Painel da visão CONTADOR — o cockpit fiscal. Era o dashboard inteiro até 2026-08-12, quando
     virou um dos três painéis (ver dashboard/index.blade.php).

     É o único painel com JS: filtra por cliente/período sem recarregar (dashboard.js, ancorado em
     `#dashboard-cockpit`) e desenha dois gráficos Apex. Advogado e imobiliária são server-side
     puros — não têm pivot, então não pagam Apex nem refetch. --}}
@php
    $periodoAtual = (int) ($cockpit['meta']['periodo'] ?? 6);
    $referenciaFiscal = ! empty($cockpit['meta']['referencia']) ? \Carbon\Carbon::parse($cockpit['meta']['referencia']) : null;
    $dadosDesatualizados = (bool) ($cockpit['meta']['dados_desatualizados'] ?? false);
    $periodoAncorado = (bool) ($cockpit['meta']['ancorado'] ?? false);
    $escopoInicial = "Todos os clientes — {$periodoAtual} meses";
    if ($periodoAncorado && $referenciaFiscal) {
        $escopoInicial .= ' até '.$referenciaFiscal->format('m/Y');
    }
@endphp

<div id="dashboard-cockpit">
    {{-- Atalhos ANTES do filtro: eles não são filtrados por cliente nem por período, e ficar no
         meio da região filtrada partia essa região em duas — o usuário trocava o período e via
         metade da tela reagir, com um bloco inerte no meio. --}}
    @include('autenticado.dashboard.partials.atalhos')

    {{-- Daqui até o fim dos gráficos é a REGIÃO FILTRADA: tudo abaixo responde a cliente/período.
         O filtro morava no topo absoluto da tela, acima até do resumo — de lá ele parecia
         governar a página inteira, inclusive atalhos e atividade recente, que ele nunca tocou. --}}
    <div class="bg-white rounded border border-gray-300 p-4 sm:p-5 mb-4 sm:mb-6">
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-12 gap-3 lg:items-end">
            <div class="lg:col-span-5">
                <label for="dashboard-cliente" class="block text-[10px] font-semibold text-gray-400 uppercase tracking-wide mb-1">Cliente</label>
                <select id="dashboard-cliente" data-control="cliente" class="w-full px-3 py-2 rounded border border-gray-300 bg-white text-gray-700 text-sm focus:outline-none focus:ring-1 focus:ring-gray-400 focus:border-gray-400">
                    <option value="">Todos os clientes</option>
                    @foreach($clientesOpcoes as $opt)
                        <option value="{{ $opt['id'] }}">{{ $opt['label'] }}</option>
                    @endforeach
                </select>
            </div>
            <div class="lg:col-span-3">
                <label for="dashboard-periodo" class="block text-[10px] font-semibold text-gray-400 uppercase tracking-wide mb-1">Período</label>
                <select id="dashboard-periodo" data-control="periodo" class="w-full px-3 py-2 rounded border border-gray-300 bg-white text-gray-700 text-sm focus:outline-none focus:ring-1 focus:ring-gray-400 focus:border-gray-400">
                    <option value="3" @selected($periodoAtual === 3)>3 meses</option>
                    <option value="6" @selected($periodoAtual === 6)>6 meses</option>
                    <option value="12" @selected($periodoAtual === 12)>12 meses</option>
                </select>
            </div>
            <div class="lg:col-span-4 flex items-end gap-2">
                <div class="min-w-0 flex-1">
                    <p class="text-[10px] font-semibold text-gray-400 uppercase tracking-wide mb-1">Escopo</p>
                    <div class="min-h-[38px] px-3 py-2 rounded border border-gray-200 bg-gray-50 text-xs text-gray-600 flex items-center">
                        <span data-dashboard-scope class="truncate">{{ $escopoInicial }}</span>
                    </div>
                </div>
                <x-status-carregando class="shrink-0" />
            </div>
        </div>
    </div>

    @include('autenticado.dashboard.partials.base-desatualizada')

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-4 sm:gap-6 mb-4 sm:mb-6">
        <div data-card="tendencia" data-carregando class="lg:col-span-2 bg-white rounded border border-gray-300 overflow-hidden">
            <div class="bg-gray-50 px-4 py-2 border-b border-gray-200 flex items-center justify-between gap-3">
                <span class="text-[10px] font-semibold text-gray-500 uppercase tracking-widest">Tendência - entradas x saídas</span>
                <select aria-label="Métrica da tendência" data-control="metrica" class="text-[11px] text-gray-600 border border-gray-300 rounded bg-white px-2 py-1 focus:ring-1 focus:ring-gray-400 focus:border-gray-400">
                    <option value="valor" selected>Faturamento</option>
                    <option value="qtd">Volume</option>
                </select>
            </div>
            <div class="p-4">
                <div id="chartTendencia" class="min-h-[268px]" data-esqueleto-grafico></div>
            </div>
        </div>

        <div data-card="triagem" data-carregando class="bg-white rounded border border-gray-300 overflow-hidden flex flex-col">
            <div class="bg-gray-50 px-4 py-2 border-b border-gray-200">
                <span class="text-[10px] font-semibold text-gray-500 uppercase tracking-widest">Precisa de atenção</span>
            </div>
            <div id="triagem-lista" class="flex-1 flex flex-col">
                @include('autenticado.dashboard.partials.triagem', ['triagem' => $cockpit['triagem']])
            </div>
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-4 sm:gap-6 mb-4 sm:mb-6">
        <div data-card="risco" data-carregando class="bg-white rounded border border-gray-300 overflow-hidden">
            <div class="bg-gray-50 px-4 py-2 border-b border-gray-200">
                <span class="text-[10px] font-semibold text-gray-500 uppercase tracking-widest">Risco da carteira</span>
            </div>
            <div class="p-4">
                <div id="chartRisco" class="min-h-[244px]" data-esqueleto-grafico></div>
                <p id="risco-vazio" class="hidden text-center text-sm text-gray-500 py-12">Nenhum participante avaliado ainda.</p>
            </div>
        </div>

        <div data-card="fornecedores" data-carregando class="bg-white rounded border border-gray-300 overflow-hidden">
            <div class="bg-gray-50 px-4 py-2 border-b border-gray-200 flex items-center justify-between gap-3">
                <span class="text-[10px] font-semibold text-gray-500 uppercase tracking-widest">Top fornecedores</span>
                <span class="text-[10px] text-gray-400">Compras no período</span>
            </div>
            <div class="p-4">
                <div id="chartFornecedores" data-fornecedores-ranking class="min-h-[244px]" data-esqueleto-grafico></div>
                <p id="fornecedores-vazio" class="hidden text-center text-sm text-gray-500 py-12">Sem compras no período.</p>
            </div>
        </div>
    </div>
    {{-- Fim da região filtrada. --}}

    {{-- Atividade recente é log da CONTA: não muda com cliente nem com período. Ficava na mesma
         linha de Risco e Top fornecedores e por isso escurecia junto no pivot, sugerindo que o
         filtro a recarregava — feedback de carregamento em bloco que não recarrega é mentira. --}}
    @include('autenticado.dashboard.partials.atividade')

    {{-- Estado inicial pro JS (evita refetch na 1ª pintura) --}}
    <script type="application/json" id="cockpit-initial">{!! json_encode($cockpit) !!}</script>
</div>

{{-- Apex só aqui: é o script pesado da tela e só este painel desenha gráfico. dashboard.js fica no
     shell (index.blade.php) porque o SPA procura `window.initDashboard` em toda visita a
     /app/dashboard, inclusive nas visões sem cockpit. --}}
<script src="/js/apexcharts.min.js"></script>
