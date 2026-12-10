<x-abas-pagina familia="historico" atual="consultas" :cabecalho="false" class="px-4 pt-4 sm:px-6" />
<style data-historico-compacto>
    #consultas-historico-container > div { padding-top: 16px; padding-bottom: 16px; }
    #consultas-historico-container .hc-pagina-topo { margin-bottom: 16px; }
    #consultas-historico-container .hc-filtros { margin-bottom: 16px; }
    #consultas-historico-container .hc-filtros-conteudo { padding: 12px 16px; }
    #consultas-historico-container .hc-filtros-grid { gap: 8px; }
    #consultas-historico-container .hc-filtros-acoes { margin-top: 12px; padding-top: 8px; gap: 8px; }
    #consultas-historico-container .hc-filtros input,
    #consultas-historico-container .hc-filtros select { display: block; margin-top: 6px; min-height: 44px; font-size: 16px; }
    @media (min-width: 1280px) {
        #consultas-historico-container .hc-filtros-grid { grid-template-columns: minmax(260px, 2fr) repeat(3, minmax(0, 1fr)); }
        #consultas-historico-container .hc-filtros-grid > label:first-child { grid-column: auto; }
    }
    @media (min-width: 1024px) {
        #consultas-historico-container .historico-consultas th { padding: 8px 12px; }
        #consultas-historico-container .historico-consultas > tbody > tr > td:not([colspan]) { padding: 8px 12px; }
    }
    @media (max-width: 1023px) {
        #consultas-historico-container .historico-consultas tr { margin: 6px 8px; }
        #consultas-historico-container .historico-consultas td.hc-alvo { padding-top: 8px; padding-bottom: 6px; }
        #consultas-historico-container .historico-consultas td.hc-produto,
        #consultas-historico-container .historico-consultas td.hc-custo { padding-top: 6px; }
        #consultas-historico-container .historico-consultas td.hc-resultado,
        #consultas-historico-container .historico-consultas td.hc-status { padding-bottom: 6px; }
        #consultas-historico-container .hc-filtros input,
        #consultas-historico-container .hc-filtros select,
        #consultas-historico-container .mobile-filter-actions > * { min-height: 44px; }
    }
</style>
@php
    $buscaFiltro = $filtros['busca'] ?? '';
    $statusFiltro = $filtros['status'] ?? '';
    $dataInicio = $filtros['data_inicio'] ?? '';
    $dataFim = $filtros['data_fim'] ?? '';
@endphp

<div class="bg-gray-100 min-h-screen" id="consultas-historico-container" data-spa-init="initConsultaHistorico">
    <div class="w-full px-4 sm:px-6 lg:px-8 py-4 sm:py-8">
        <div class="hc-pagina-topo flex items-start justify-between gap-3 sm:gap-4 mb-4 sm:mb-6">
            <div class="min-w-0 flex-1">
                <h1 class="text-xl sm:text-2xl font-bold text-gray-900">Histórico de Consultas</h1>
                <p class="text-sm text-gray-500 mt-1">Encontre uma consulta, confira o resultado e baixe seu relatório.</p>
            </div>
            <a
                href="/app/consultas"
                class="inline-flex shrink-0 items-center gap-2 whitespace-nowrap px-3 sm:px-4 py-2 rounded border border-gray-300 bg-white text-sm font-medium text-gray-700 hover:bg-gray-50"
                data-link
            >
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"></path>
                </svg>
                Nova Consulta
            </a>
        </div>

        @if(($retencaoMeses ?? null) !== null)
            <div class="bg-white rounded border border-gray-300 border-l-4 mb-4 p-3 text-sm text-gray-600" style="border-left-color: var(--ui-tint-amber-text)">
                Seu plano exibe o histórico dos últimos <strong>{{ $retencaoMeses }} meses</strong>. Consultas mais antigas continuam guardadas e voltam a aparecer ao fazer upgrade. <a href="/app/plano" data-link class="font-semibold underline text-gray-700">Ver planos</a>
            </div>
        @endif

        <div class="hc-filtros bg-white rounded border border-gray-300 overflow-hidden mb-6">
            <div class="bg-gray-50 px-4 py-2 border-b border-gray-200 hidden sm:block">
                <div class="flex items-center justify-between">
                    <span class="text-base font-semibold text-gray-900">Filtros</span>
                    @if(($filtrosAtivos ?? 0) > 0)
                        <span class="text-sm font-semibold text-gray-500 bg-gray-200 px-2 py-0.5 rounded">{{ $filtrosAtivos }} ativos</span>
                    @endif
                </div>
            </div>
            <form method="GET" action="/app/consulta/historico" data-mobile-filters data-mobile-filters-native>
                <div class="hc-filtros-conteudo px-4 py-4">
                    <div class="hc-filtros-grid grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-3">
                        <label class="md:col-span-2 text-sm font-medium text-gray-700">Nome do cliente ou documento
                        <input
                            type="search"
                            name="busca"
                            value="{{ $buscaFiltro }}"
                            placeholder="Digite um nome, CPF/CNPJ ou número do lote"
                            maxlength="100"
                            class="w-full px-3 py-2 border border-gray-300 rounded text-sm text-gray-700 focus:ring-1 focus:ring-gray-400 focus:border-gray-400 "
                        >
                        </label>
                        <label class="text-sm font-medium text-gray-700">Situação
                        <select name="status" class="w-full px-3 py-2 border border-gray-300 rounded text-sm text-gray-700 focus:ring-1 focus:ring-gray-400 focus:border-gray-400">
                            <option value="">Todos os status</option>
                            <option value="pendente" {{ $statusFiltro === 'pendente' ? 'selected' : '' }}>Pendente</option>
                            <option value="processando" {{ $statusFiltro === 'processando' ? 'selected' : '' }}>Processando</option>
                            <option value="finalizado" {{ in_array($statusFiltro, ['finalizado', 'concluido'], true) ? 'selected' : '' }}>Finalizado</option>
                            <option value="parcial" {{ $statusFiltro === 'parcial' ? 'selected' : '' }}>Parcial</option>
                            <option value="erro" {{ $statusFiltro === 'erro' ? 'selected' : '' }}>Erro</option>
                        </select>
                        </label>
                        <label class="text-sm font-medium text-gray-700">De
                        <input
                            type="date"
                            name="data_inicio"
                            aria-label="Data inicial"
                            title="Data inicial"
                            value="{{ $dataInicio }}"
                            class="w-full px-3 py-2 border border-gray-300 rounded text-sm text-gray-700 focus:ring-1 focus:ring-gray-400 focus:border-gray-400"
                        >
                        </label>
                        <label class="text-sm font-medium text-gray-700">Até
                        <input
                            type="date"
                            name="data_fim"
                            aria-label="Data final"
                            title="Data final"
                            value="{{ $dataFim }}"
                            class="w-full px-3 py-2 border border-gray-300 rounded text-sm text-gray-700 focus:ring-1 focus:ring-gray-400 focus:border-gray-400"
                        >
                        </label>
                    </div>

                    <div class="hc-filtros-acoes flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 mt-4 pt-3 border-t border-gray-200">
                        <div class="text-sm text-gray-500" data-historico-contagem>
                            {{ $lotes->total() }} lote{{ $lotes->total() === 1 ? '' : 's' }} encontrado{{ $lotes->total() === 1 ? '' : 's' }}
                        </div>
                        <div class="mobile-filter-actions flex gap-2 w-full sm:w-auto">
                            <button type="submit" class="flex-1 sm:flex-none px-4 py-2 bg-gray-800 text-white hover:bg-gray-700 rounded text-sm font-medium">
                                Buscar consultas
                            </button>
                            <a href="/app/consulta/historico" data-link class="flex-1 sm:flex-none px-4 py-2 bg-white border border-gray-300 text-gray-600 hover:bg-gray-50 rounded text-sm font-medium text-center">
                                Limpar filtros
                            </a>
                        </div>
                    </div>
                </div>
            </form>
        </div>

        <p data-historico-aviso role="status" aria-live="polite" class="text-sm text-gray-600 mb-4">Os resultados atualizam enquanto você digita.</p>
        <div data-historico-resultados>
        @if($lotes->isNotEmpty())
            <div id="lista-consultas" data-spa-list class="bg-white rounded border border-gray-300 overflow-hidden">
                <div class="bg-gray-50 px-4 py-2 border-b border-gray-200">
                    <div class="flex items-center justify-between gap-3">
                        <span class="text-base font-semibold text-gray-900">Consultas Recentes</span>
                        <span class="shrink-0 whitespace-nowrap text-sm font-semibold text-gray-500 bg-gray-200 px-2 py-0.5 rounded">{{ $lotes->total() }} no histórico</span>
                    </div>
                </div>

                <div class="w-full min-w-0">
                    <table class="tabela-cards historico-tabela historico-consultas">
                        {{-- Largura inline: classe arbitrária (w-[34%]) só existe se o Tailwind a
                             tiver visto no build; com `table-layout: fixed`, colgroup sem largura
                             cai em colunas iguais e o conteúdo estoura para a coluna vizinha. --}}
                        <colgroup>
                            <col style="width: 37%">
                            <col style="width: 15%">
                            <col style="width: 19%">
                            <col style="width: 9%">
                            {{-- 14%: "PROCESSANDO" (10px bold + tracking) exige ~110px úteis; com
                                 12% o badge truncava em telas de 1280. --}}
                            <col style="width: 14%">
                            <col style="width: 6%">
                        </colgroup>
                        <thead>
                            <tr class="border-b border-gray-300">
                                <th class="px-4 py-3 text-left text-sm font-semibold text-gray-600 bg-gray-50">Consulta realizada</th>
                                <th class="px-4 py-3 text-center text-sm font-semibold text-gray-600 bg-gray-50">Produto</th>
                                <th class="px-4 py-3 text-left text-sm font-semibold text-gray-600 bg-gray-50">Resultado</th>
                                <th class="px-4 py-3 text-right text-sm font-semibold text-gray-600 bg-gray-50">Custo</th>
                                <th class="px-4 py-3 text-center text-sm font-semibold text-gray-600 bg-gray-50">Status</th>
                                <th class="w-12 px-4 py-3 text-right text-sm font-semibold text-gray-600 bg-gray-50">
                                    <span class="sr-only">Ações</span>
                                </th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @foreach($lotes as $lote)
                                @if(isset($relatoriosHistorico[$lote->id]))
                                    @include('autenticado.consulta._linha-relatorio', ['grupo' => $relatoriosHistorico[$lote->id]])
                                    @continue
                                @endif
                                @php
                                    $preview = $previewsLotes->get($lote->id);
                                    $statusMeta = $preview['status'];
                                    $produtoPreview = $preview['produto'];
                                    $alvoPreview = $preview['alvo'];
                                    $resultadoPreview = $preview['resultado'];
                                    $erroCritico = $lote->publicErrorUi([
                                        'url' => '/app/consulta/historico',
                                    ]);
                                @endphp
                                <tr class="hover:bg-gray-50/50 transition-colors cursor-pointer"
                                    style="--hc-status: {{ $statusMeta['hex'] }}"
                                    data-history-result-url="/app/consulta/lote/{{ $lote->id }}"
                                    onclick="if(event.target.closest('a,button,[data-acoes-menu]'))return; var u='/app/consulta/lote/{{ $lote->id }}'; window.navigateTo?window.navigateTo(u):window.location.href=u;">
                                    {{-- Filete de status na borda esquerda (inset shadow, não empurra
                                         layout): dá leitura de varredura sem poluir a linha. A cor
                                         vem de `--hc-status` no <tr>, porque no card mobile o
                                         filete sobe para o card inteiro (`.historico-consultas`). --}}
                                    <td class="hc-alvo px-3 py-3 align-top">
                                        <div class="flex w-full min-w-0 items-start gap-3">
                                            {{-- `whitespace-nowrap` + w-14: com w-12 e pr-3 sobravam 36px
                                                 e "16/09" quebrava em "16/0 · 9", até no desktop. --}}
                                            <div class="hc-data w-14 shrink-0 whitespace-nowrap border-r border-gray-200 pr-3 text-center" title="{{ $lote->created_at->format('d/m/Y H:i') }}">
                                                <p class="text-sm font-bold uppercase text-gray-500">{{ $preview['data_label'] }}</p>
                                                <p class="mt-0.5 text-sm font-semibold text-gray-900">{{ $lote->created_at->format('H:i') }}</p>
                                            </div>
                                            <div class="min-w-0 flex-1">
                                                <div class="flex min-w-0 items-center gap-1.5">
                                                    @if($alvoPreview['tipo'])
                                                        <span class="shrink-0 rounded border border-gray-300 px-1 text-sm font-bold text-gray-500">{{ $alvoPreview['tipo'] }}</span>
                                                    @endif
                                                    <p class="truncate text-sm font-semibold text-gray-900" title="{{ $alvoPreview['nome'] }}">{{ $alvoPreview['nome'] }}</p>
                                                </div>
                                                <div class="mt-0.5 flex min-w-0 flex-wrap items-center gap-x-1.5 gap-y-0.5 text-sm text-gray-500">
                                                    @if($alvoPreview['documento'])
                                                        <span class="font-mono">{{ $alvoPreview['documento'] }}</span>
                                                    @endif
                                                    @if($alvoPreview['outros_total'] > 0)
                                                        <span aria-hidden="true">•</span>
                                                        <span class="font-semibold text-gray-700">+ {{ number_format($alvoPreview['outros_total'], 0, ',', '.') }} alvo{{ $alvoPreview['outros_total'] === 1 ? '' : 's' }}</span>
                                                    @endif
                                                    <span class="hc-lote" aria-hidden="true">•</span>
                                                    <span class="hc-lote text-gray-500">Lote #{{ $lote->id }}</span>
                                                </div>
                                                {{-- Data + lote em linha no card mobile, no lugar da coluna lateral (o
                                                     "• Lote #" de cima some ali, senão quebrava sozinho). --}}
                                                <p class="hc-data-inline mt-0.5 text-sm text-gray-500 whitespace-nowrap">{{ $preview['data_label'] }} · {{ $lote->created_at->format('H:i') }} · Lote #{{ $lote->id }}</p>
                                                @if($alvoPreview['outros_nomes'] !== '')
                                                    <p class="mt-1 truncate text-sm text-gray-500" title="{{ $alvoPreview['outros_nomes'] }}">Também: {{ $alvoPreview['outros_nomes'] }}</p>
                                                @endif
                                            </div>
                                        </div>
                                    </td>
                                    <td data-label="Produto" class="hc-produto px-3 py-3 align-top text-sm text-gray-700">
                                        {{-- Centralizado só no desktop: no modo card (<=1023px) a
                                             regra `td[data-label] > *` alinha à direita e vence
                                             este `text-center` por especificidade. --}}
                                        <div class="min-w-0 text-center">
                                            <span class="inline-block max-w-full truncate rounded px-2 py-0.5 align-middle text-sm font-semibold text-white" style="background-color: {{ $produtoPreview['hex'] }}" title="{{ $produtoPreview['nome'] }}">{{ $produtoPreview['nome'] }}</span>
                                            <p class="mt-1 truncate text-sm text-gray-500" title="{{ $produtoPreview['detalhe_titulo'] !== '' ? $produtoPreview['detalhe_titulo'] : $produtoPreview['origem_titulo'] }}">
                                                @if($produtoPreview['detalhe'])
                                                    <span class="font-medium text-gray-600">{{ $produtoPreview['detalhe'] }}</span>
                                                    <span aria-hidden="true">·</span>
                                                @endif
                                                {{ $produtoPreview['origem'] }}
                                            </p>
                                        </div>
                                        @if($lote->eh_monitoramento ?? false)
                                            <span class="sr-only">Monitoramento</span>
                                        @endif
                                    </td>
                                    <td data-label="Resultado" class="hc-resultado px-3 py-3 align-top text-sm text-gray-700">
                                        <div class="min-w-0 text-left">
                                            <p class="flex min-w-0 items-center gap-1.5 text-sm font-semibold text-gray-900">
                                                <span class="inline-block h-2 w-2 shrink-0 rounded-full" style="background-color: {{ $resultadoPreview['hex'] }}"></span>
                                                <span class="truncate">{{ $resultadoPreview['titulo'] }}</span>
                                            </p>
                                            @if(!empty($resultadoPreview['estados']))
                                                @if(!in_array($preview['desfecho'], ['finalizado', 'parcial'], true) && $resultadoPreview['detalhe'])
                                                    <p class="mt-1 text-sm text-gray-500">{{ $resultadoPreview['detalhe'] }}</p>
                                                @endif
                                                <div class="mt-1 flex flex-wrap gap-x-3 gap-y-1 text-sm">
                                                    @foreach($resultadoPreview['estados'] as $estadoFonte)
                                                        <span class="inline-flex items-center gap-1.5" style="color:var({{ match ($estadoFonte['estado']) { 'regular', 'documento' => '--ui-tint-green-text', 'irregular', 'falhou' => '--ui-tint-red-text', 'processo' => '--ui-tint-action-text', 'nao_encontrado', 'informativo', 'nada', 'fila' => '--ui-text-muted', default => '--ui-tint-amber-text' } }}, {{ $estadoFonte['hex'] }})"><span aria-hidden="true" class="h-2 w-2 shrink-0 rounded-full" style="background-color:{{ $estadoFonte['hex'] }}"></span>{{ $estadoFonte['label'] }}</span>
                                                    @endforeach
                                                </div>
                                            @elseif($resultadoPreview['detalhe'])
                                                <p class="mt-1 truncate text-sm text-gray-500" title="{{ $resultadoPreview['detalhe'] }}">{{ $resultadoPreview['detalhe'] }}</p>
                                            @endif

                                            @if($lote->isErro())
                                                <a href="{{ $erroCritico['action_url'] ?? config('support.whatsapp_url') }}"
                                                   target="{{ $erroCritico['action_target'] ?? '_blank' }}"
                                                   rel="{{ $erroCritico['action_rel'] ?? 'noopener noreferrer' }}"
                                                   class="mt-1 inline-flex max-w-full truncate text-sm text-gray-600 hover:text-gray-900 hover:underline">
                                                    {{ $erroCritico['action_label'] ?? config('support.contact_label') }}
                                                </a>
                                            @endif
                                        </div>
                                    </td>
                                    <td data-label="Custo" class="hc-custo px-3 py-3 align-top text-right text-sm font-semibold text-gray-900 font-mono">
                                        <span class="whitespace-nowrap">{{ \App\Support\Dinheiro::brl(($lote->creditos_cobrados)) }}</span>
                                    </td>
                                    <td data-label="Status" class="hc-status px-3 py-3 align-top text-center">
                                        <span class="inline-block max-w-full truncate rounded px-2 py-0.5 text-sm font-semibold text-white" style="background-color: {{ $statusMeta['hex'] }}">{{ $statusMeta['label'] }}</span>
                                    </td>
                                    <td class="hc-acoes px-3 py-3 align-top text-right">
                                        <x-acoes-menu trigger="kebab">
                                            <x-acoes-item href="/app/consulta/lote/{{ $lote->id }}" data-link>Abrir</x-acoes-item>
                                            {{-- Busca nacional: "Abrir" leva ao mapa por estado; o resultado de
                                                 CADA pesquisa, um bloco por tribunal, fica na visão completa. --}}
                                            @if($preview['busca_nacional'])
                                                <x-acoes-item href="/app/consulta/lote/{{ $lote->id }}?visao=completa" data-link>Ver cada pesquisa</x-acoes-item>
                                            @endif
                                            {{-- SEGUNDO destino, só para lote que trouxe pesquisa processual: os
                                                 processos daquela consulta, com seleção múltipla para monitorar.
                                                 Sem ele `/app/processos/busca/{lote}` era um beco — chegava-se lá
                                                 pelo redirect do JS ou pelo botão do resultado, e nunca mais.
                                                 A decisão vem do controller (`$lotesProcessuais`), em UMA query
                                                 para a página inteira: perguntar por linha aqui seria N+1. --}}
                                            @if(isset($lotesProcessuais[$lote->id]))
                                                <x-acoes-item href="{{ route('app.processos.busca', ['loteId' => $lote->id]) }}" data-link>Ver processos</x-acoes-item>
                                            @endif
                                            {{-- Fonte entregue é fonte baixável, mesmo em lote parcial:
                                                 o `isFinalizado()` sozinho lia a coluna `status`, que
                                                 vale CONCLUIDO até no lote que não entregou nada. --}}
                                            @if($resultadoPreview['sucessos'] > 0)
                                                <x-acoes-item href="/app/consulta/lote/{{ $lote->id }}/baixar?formato=pdf">PDF</x-acoes-item>
                                            @endif
                                        </x-acoes-menu>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                @if($lotes->hasPages())
                    <div class="border-t border-gray-300 px-4 py-3">
                        {{ $lotes->withQueryString()->links() }}
                    </div>
                @endif
            </div>
        @elseif($relatoriosLegados->isNotEmpty())
            <div class="bg-white rounded border border-gray-300 overflow-hidden">
                <div class="bg-gray-50 px-4 py-2 border-b border-gray-200">
                    <span class="text-base font-semibold text-gray-900">Relatórios Legados</span>
                </div>
                <div class="px-4 py-6 text-sm text-gray-700">
                    Há apenas relatórios do sistema antigo disponíveis no momento.
                </div>
            </div>
        @else
            <div class="bg-white rounded border border-gray-300 overflow-hidden">
                <div class="px-6 py-10 text-center">
                    <svg class="w-14 h-14 text-gray-300 mx-auto mb-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path>
                    </svg>
                    <h3 class="text-lg font-bold text-gray-900">{{ ($filtrosAtivos ?? 0) > 0 ? 'Nenhuma consulta encontrada' : 'Nenhuma consulta registrada' }}</h3>
                    <p class="text-sm text-gray-600 mt-2 mb-6">{{ ($filtrosAtivos ?? 0) > 0 ? 'Tente outro termo ou limpe os filtros para ver todo o histórico.' : 'Suas consultas e relatórios aparecerão aqui após a primeira consulta.' }}</p>
                    @if(($filtrosAtivos ?? 0) > 0)
                        <a href="/app/consulta/historico" data-link class="inline-flex px-4 py-2 rounded border border-gray-300 text-gray-700">Limpar filtros</a>
                    @else
                    <a href="/app/consultas" data-link class="inline-flex items-center gap-2 px-4 py-2 bg-gray-800 text-white hover:bg-gray-700 rounded text-sm font-medium">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"></path>
                        </svg>
                        Iniciar Consulta
                    </a>
                    @endif
                </div>
            </div>
        @endif
        </div>
    </div>
</div>

<script src="{{ asset('js/consulta-historico.js') }}?v={{ filemtime(public_path('js/consulta-historico.js')) }}" data-spa-init="initConsultaHistorico"></script>
