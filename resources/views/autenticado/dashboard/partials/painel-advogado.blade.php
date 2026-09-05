{{-- Painel da visão ADVOGADO. Dados: App\Services\Dashboard\PainelAdvogadoService.

     Server-side puro, sem Apex e sem pivot: a pergunta desta visão ("o que vence e o que se
     mexeu?") se responde com listas datadas, não com série temporal — e cobrar o custo de dois
     gráficos por uma resposta que cabe em texto seria copiar o cockpit fiscal sem motivo. --}}

<div id="dashboard-advogado">
    @include('autenticado.dashboard.partials.atalhos')

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-4 sm:gap-6 mb-4 sm:mb-6">
        {{-- Agenda: o bloco que justifica a visão existir. Ocupa 2 colunas porque é onde o olho
             deve cair primeiro ao abrir a tela. --}}
        <div class="lg:col-span-2 bg-white rounded border border-gray-300 overflow-hidden flex flex-col">
            <div class="bg-gray-50 px-4 py-2 border-b border-gray-200 flex items-center justify-between gap-3">
                <span class="text-[10px] font-semibold text-gray-500 uppercase tracking-widest">Próximos compromissos</span>
                <a href="/app/prazos" data-link class="text-[10px] font-semibold text-gray-500 hover:text-gray-900">Ver agenda</a>
            </div>
            <div class="divide-y divide-gray-100">
                @forelse($painel['agenda'] as $item)
                    <a href="{{ $item['url'] }}" data-link class="group relative flex items-center gap-3 pl-5 pr-4 py-3 hover:bg-gray-50 transition-colors">
                        <span class="absolute left-0 top-1.5 bottom-1.5 w-1 rounded-r" style="background-color: {{ $item['cor'] }}"></span>
                        <span class="flex-shrink-0 w-12 text-center">
                            <span class="block text-sm font-bold text-gray-900 leading-none">{{ $item['data'] }}</span>
                            <span class="block text-[10px] text-gray-400 mt-1">
                                {{ $item['dias'] === 0 ? 'hoje' : ($item['dias'] === 1 ? 'amanhã' : "em {$item['dias']}d") }}
                            </span>
                        </span>
                        <span class="min-w-0 flex-1">
                            <span class="block text-sm text-gray-800 truncate group-hover:text-gray-900">{{ $item['titulo'] }}</span>
                            <span class="block text-[11px] text-gray-500 truncate">{{ $item['parte'] }} · {{ $item['processo'] }}</span>
                        </span>
                        @unless($item['monitorado'])
                            {{-- Compromisso de processo NÃO monitorado: a data é a última conhecida e não
                                 será atualizada por varredura nenhuma. Dizer isso na linha é o que separa
                                 agenda de armadilha. --}}
                            <span class="flex-shrink-0 text-[10px] font-semibold px-1.5 py-0.5 rounded" style="background-color:var(--ui-tint-amber-bg);color:var(--ui-tint-amber-text);">Sem monitoramento</span>
                        @endunless
                    </a>
                @empty
                    <div class="px-4 py-12 text-center">
                        <p class="text-sm font-semibold text-gray-700">Nenhum compromisso à frente</p>
                        <p class="text-xs text-gray-500 mt-1">Prazos e audiências aparecem aqui conforme as varreduras encontram publicações.</p>
                        <a href="/app/processos" data-link class="mt-4 inline-flex items-center justify-center min-h-[40px] px-4 py-2 border border-gray-300 rounded text-xs font-semibold text-gray-700 hover:bg-gray-50">Monitorar um processo</a>
                    </div>
                @endforelse
            </div>
        </div>

        <div class="bg-white rounded border border-gray-300 overflow-hidden flex flex-col">
            <div class="bg-gray-50 px-4 py-2 border-b border-gray-200">
                <span class="text-[10px] font-semibold text-gray-500 uppercase tracking-widest">Precisa de atenção</span>
            </div>
            <div class="flex-1 flex flex-col">
                @include('autenticado.dashboard.partials.triagem', [
                    'triagem' => $painel['triagem'],
                    'vazioTitulo' => 'Acervo em dia',
                    'vazioTexto' => 'Nenhum prazo ou lacuna de cobertura aberta',
                ])
            </div>
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-4 sm:gap-6 mb-4 sm:mb-6">
        <div class="lg:col-span-2 bg-white rounded border border-gray-300 overflow-hidden">
            <div class="bg-gray-50 px-4 py-2 border-b border-gray-200 flex items-center justify-between gap-3">
                <span class="text-[10px] font-semibold text-gray-500 uppercase tracking-widest">Movimentações relevantes</span>
                <span class="text-[10px] text-gray-400">Últimos {{ $painel['meta']['dias_movimentacao'] }} dias</span>
            </div>
            <div class="divide-y divide-gray-100">
                @forelse($painel['movimentacoes'] as $mov)
                    <a href="{{ $mov['url'] }}" data-link class="group flex items-start gap-3 px-4 py-3 hover:bg-gray-50/50 transition-colors">
                        <span class="flex-shrink-0 w-11 text-[11px] font-semibold text-gray-500 pt-0.5">{{ $mov['data'] }}</span>
                        <span class="min-w-0 flex-1">
                            <span class="block text-sm text-gray-800 group-hover:text-gray-900">{{ $mov['texto'] }}</span>
                            <span class="block text-[11px] text-gray-400 truncate">{{ $mov['processo'] }}{{ $mov['tribunal'] ? ' · '.$mov['tribunal'] : '' }}</span>
                        </span>
                        @if($mov['critica'])
                            <span class="flex-shrink-0 text-[10px] font-semibold px-1.5 py-0.5 rounded text-white" style="background-color:#dc2626;">Crítica</span>
                        @endif
                    </a>
                @empty
                    <div class="px-4 py-12 text-center text-sm text-gray-500">Nenhuma movimentação relevante na janela</div>
                @endforelse
            </div>
        </div>

        <div class="bg-white rounded border border-gray-300 overflow-hidden">
            <div class="bg-gray-50 px-4 py-2 border-b border-gray-200 flex items-center justify-between gap-3">
                <span class="text-[10px] font-semibold text-gray-500 uppercase tracking-widest">Vigilância de partes</span>
                <a href="/app/vigilancia" data-link class="text-[10px] font-semibold text-gray-500 hover:text-gray-900">Ver todas</a>
            </div>
            <div class="divide-y divide-gray-100">
                {{-- Uma linha por PARTE, não por assinatura: a mesma parte vigiada no TJSP 1º, TJSP 2º
                     e TJRJ ocupava três linhas e empurrava as outras partes para fora do card. Os
                     tribunais ficam num <details> — quem quer só saber "quem está vigiado" lê a linha,
                     quem quer conferir a cobertura abre. Mesmo agrupamento de /app/vigilancia. --}}
                @forelse($painel['vigilancias'] as $vig)
                    @php($qtdTribunais = count($vig['tribunais']))
                    <div class="px-4 py-3">
                        <p class="text-sm text-gray-800 truncate">{{ $vig['parte'] }}</p>
                        @if($qtdTribunais === 1)
                            <p class="text-[11px] text-gray-500 mt-0.5">
                                {{ $vig['tribunais'][0]['rotulo'] }}{{ $vig['proxima'] ? ' · próxima em '.$vig['proxima'] : '' }}
                            </p>
                        @else
                            <details class="group/vig mt-0.5">
                                <summary class="flex items-center gap-1 cursor-pointer text-[11px] text-gray-500 marker:content-none [&::-webkit-details-marker]:hidden hover:text-gray-700">
                                    <span>{{ $qtdTribunais }} tribunais/graus{{ $vig['proxima'] ? ' · próxima em '.$vig['proxima'] : '' }}</span>
                                    <svg class="w-3 h-3 flex-shrink-0 transition-transform group-open/vig:rotate-180" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path>
                                    </svg>
                                </summary>
                                <ul class="mt-1.5 pl-3 border-l border-gray-200 space-y-1">
                                    @foreach($vig['tribunais'] as $trib)
                                        <li class="flex items-center justify-between gap-2 text-[11px] text-gray-500">
                                            <span class="truncate">{{ $trib['rotulo'] }}</span>
                                            @if($trib['proxima'])
                                                <span class="flex-shrink-0 text-gray-400">{{ $trib['proxima'] }}</span>
                                            @endif
                                        </li>
                                    @endforeach
                                </ul>
                            </details>
                        @endif
                    </div>
                @empty
                    <div class="px-4 py-8 text-center">
                        <p class="text-xs text-gray-500">Nenhuma parte sob vigilância.</p>
                        {{-- Vigilância é amostragem declarada, não varredura completa
                             (App\Models\VigilanciaParte). O convite não pode prometer o contrário. --}}
                        <p class="text-[11px] text-gray-400 mt-1">Ela procura ação NOVA contra a parte, em amostra das primeiras páginas.</p>
                        <a href="/app/vigilancia" data-link class="mt-3 inline-flex items-center justify-center min-h-[40px] px-3 py-2 border border-gray-300 rounded text-xs font-semibold text-gray-700 hover:bg-gray-50">Assinar vigilância</a>
                    </div>
                @endforelse
            </div>
        </div>
    </div>

    @include('autenticado.dashboard.partials.atividade')
</div>
