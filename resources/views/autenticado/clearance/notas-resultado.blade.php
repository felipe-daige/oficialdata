@php
    $resultados = $resultados ?? collect();
    $resumo = $resumo ?? ['total' => 0, 'ja_no_acervo' => 0, 'autorizadas' => 0, 'alertas' => 0, 'indeterminadas' => 0, 'erros' => 0];
    $statusMeta = $statusMeta ?? ['label' => 'Pendente', 'hex' => '#9ca3af'];
    $aguardaPersistencia = (bool) ($aguardaPersistencia ?? false);
    $statusLote = \App\Models\ConsultaLote::normalizeStatus($lote->status ?? 'pendente');
    $tipoValidacao = strtolower((string) ($tipoValidacao ?? ''));
    $tipoValidacaoLabel = match ($tipoValidacao) {
        'full' => 'Full',
        'basico' => 'Básico',
        default => null,
    };
    $erroCriticoLote = $lote->publicErrorUi([
        'context' => 'clearance-lote',
        'url' => request()->getPathInfo(),
    ]);
    $awaitResultMessage = 'O processamento do lote foi concluído, mas os snapshots ainda não estão disponíveis nesta tela. A verificação continua automaticamente.';
    $divergencia = $divergencia ?? [
        'veredito' => ['severidade' => 'ok', 'total_criticas' => 0, 'total_revisar' => 0, 'valor_divergente' => 0.0, 'mensagem' => ''],
        'kpis' => [
            'existencia' => ['total' => 0, 'encontradas' => 0, 'nao_encontradas' => 0],
            'status' => ['total' => 0, 'canceladas_declaradas' => 0, 'denegadas' => 0, 'inutilizadas' => 0],
            'valor' => ['notas_divergentes' => 0, 'valor_divergente' => 0],
            'roi' => ['creditos' => 0, 'custo_reais' => 0, 'exposicao_reais' => 0],
        ],
        'breakdown' => [
            'notas_frias' => ['count' => 0, 'valor' => 0],
            'canceladas_declaradas' => ['count' => 0, 'valor' => 0],
            'valor_divergente' => ['count' => 0, 'valor' => 0],
            'partes_divergentes' => ['count' => 0, 'valor' => 0],
            'operacionais' => ['count' => 0, 'valor' => 0],
        ],
        'divergencias' => collect(),
        'sem_divergencia' => collect(),
        'ruido' => collect(),
    ];
    $veredictoHex = match ($divergencia['veredito']['severidade']) {
        'critica' => '#dc2626',
        'revisar' => '#b45309',
        default => '#047857',
    };
    $veredictoLabel = match ($divergencia['veredito']['severidade']) {
        'critica' => 'Atenção crítica',
        'revisar' => 'Revisar',
        default => 'Tudo certo',
    };
    $formatMoney = fn ($v) => 'R$ '.number_format((float) $v, 2, ',', '.');
    $breakdownCards = [
        ['key' => 'notas_frias', 'label' => 'Notas frias', 'sub' => 'chave inexistente na SEFAZ', 'hex' => '#dc2626'],
        ['key' => 'canceladas_declaradas', 'label' => 'Canceladas declaradas', 'sub' => 'SEFAZ cancelou, escriturado', 'hex' => '#dc2626'],
        ['key' => 'valor_divergente', 'label' => 'Valor divergente', 'sub' => 'acima da tolerância', 'hex' => '#b45309'],
        ['key' => 'partes_divergentes', 'label' => 'Emitente / destinatário', 'sub' => 'CNPJ ou nome diferente', 'hex' => '#b45309'],
        ['key' => 'operacionais', 'label' => 'Operacionais', 'sub' => 'NCM, quantidade, itens', 'hex' => '#6b7280'],
    ];
@endphp

<div
    class="min-h-screen bg-gray-100"
    id="clearance-resultado-root"
    data-status="{{ $statusLote }}"
    data-tab-id="{{ $lote->tab_id ?? '' }}"
    data-stream-url="{{ url('/app/consulta/progresso/stream') }}"
    data-json-url="{{ route('app.clearance.notas.resultado', ['consultaLoteId' => $lote->id, 'tipo_validacao' => $tipoValidacao]) }}"
    data-await-result="{{ $aguardaPersistencia ? '1' : '0' }}"
    data-await-result-message="{{ $awaitResultMessage }}"
    data-poll-result="1"
    data-progress-snapshot='@json($progressSnapshot ?? null)'
    {{-- Trilha de etapas do lote (ClearanceEtapas) — o strip é montado a partir DELA, como no
         Consulta CNPJ. Sem isso o JS adivinhava os rótulos e imprimia "Etapa N" ao finalizar. --}}
    data-etapas='@json($etapasClearance ?? [])'
    data-iniciado-em="{{ optional($lote->created_at)->timestamp }}"
>
    <div class="w-full px-4 sm:px-6 lg:px-8 py-4 sm:py-8">
        <x-clearance.certificado-banner />

        <div class="mb-4 sm:mb-6 flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
            <div>
                <a href="/app/clearance/notas" data-link class="inline-flex items-center gap-2 text-xs text-gray-600 hover:text-gray-900 hover:underline mb-3">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"></path>
                    </svg>
                    Voltar para verificação
                </a>
                <h1 class="text-lg sm:text-xl font-bold text-gray-900 uppercase tracking-wide">Resultado do Clearance</h1>
                <p class="text-xs text-gray-500 mt-1">Esta pagina concentra o andamento do lote e recarrega o resultado final quando o provedor finalizar.</p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <span class="whitespace-nowrap px-2 py-0.5 rounded text-[10px] font-bold uppercase tracking-wide text-white" style="background-color: #374151">
                    Lote #{{ $lote->id }}
                </span>
                @if($tipoValidacaoLabel)
                    <span class="whitespace-nowrap px-2 py-0.5 rounded text-[10px] font-bold uppercase tracking-wide text-white" style="background-color: #374151">
                        {{ $tipoValidacaoLabel }}
                    </span>
                @endif
                <span class="whitespace-nowrap px-2 py-0.5 rounded text-[10px] font-bold uppercase tracking-wide text-white" style="background-color: {{ $statusMeta['hex'] }}">
                    {{ $statusMeta['label'] }}
                </span>
                @if($statusLote === 'finalizado' && empty($aguardaPersistencia))
                    <x-export-menu id="modal-exportar-clearance-resultado" titulo="Exportar resultado"
                                   descricao="Relatório executivo do lote — mesmo conteúdo em ambos os formatos."
                                   overlay="download-overlay-clearance-resultado">
                        <x-export-grupo label="Documento" />
                        <x-export-option format="pdf"
                            :path="route('app.clearance.notas.resultado-pdf', ['consultaLoteId' => $lote->id])"
                            modalId="modal-exportar-clearance-resultado"
                            overlay="download-overlay-clearance-resultado"
                            descricao="Relatório executivo pronto para entrega ao cliente." />
                        <x-export-grupo label="Planilhas" />
                        <x-export-option format="xlsx"
                            :path="route('app.clearance.notas.resultado-xlsx', ['consultaLoteId' => $lote->id])"
                            modalId="modal-exportar-clearance-resultado"
                            overlay="download-overlay-clearance-resultado"
                            descricao="Mesmo conteúdo do relatório, em abas de planilha." />
                    </x-export-menu>
                @endif
            </div>
        </div>

        @if($statusLote === 'finalizado')
            <div class="rounded border overflow-hidden mb-4" style="border-color: {{ $veredictoHex }}">
                <div class="px-4 py-3 text-white" style="background-color: {{ $veredictoHex }}">
                    <p class="text-[10px] font-semibold uppercase tracking-widest opacity-80">Veredito do lote</p>
                    <p class="text-lg font-bold leading-tight mt-1">{{ $veredictoLabel }}</p>
                    <p class="text-sm opacity-95 mt-1">{{ $divergencia['veredito']['mensagem'] }}</p>
                </div>
            </div>
        @endif

        <div class="bg-white rounded border border-gray-300 overflow-hidden mb-4">
            <div class="bg-gray-50 px-4 py-2 border-b border-gray-200">
                <span class="text-[10px] font-semibold text-gray-500 uppercase tracking-widest">Indicadores operacionais</span>
            </div>
            <div class="grid grid-cols-2 lg:grid-cols-4 divide-x divide-y lg:divide-y-0 divide-gray-200">
                <div class="px-4 py-3">
                    <p class="text-[10px] font-semibold text-gray-400 uppercase tracking-wide">Existência SEFAZ</p>
                    <p class="text-lg font-bold text-gray-900">{{ $divergencia['kpis']['existencia']['encontradas'] }} de {{ $divergencia['kpis']['existencia']['total'] }}</p>
                    <p class="text-[11px] text-gray-500 mt-1">documentos localizados</p>
                </div>
                <div class="px-4 py-3">
                    <p class="text-[10px] font-semibold text-gray-400 uppercase tracking-wide">Status SEFAZ</p>
                    <p class="text-lg font-bold text-gray-900">{{ $divergencia['kpis']['status']['canceladas_declaradas'] + $divergencia['kpis']['status']['denegadas'] + $divergencia['kpis']['status']['inutilizadas'] }}</p>
                    <p class="text-[11px] text-gray-500 mt-1">canceladas / denegadas escrituradas</p>
                </div>
                <div class="px-4 py-3">
                    <p class="text-[10px] font-semibold text-gray-400 uppercase tracking-wide">Divergência de valor</p>
                    <p class="text-lg font-bold text-gray-900">{{ $formatMoney($divergencia['kpis']['valor']['valor_divergente']) }}</p>
                    <p class="text-[11px] text-gray-500 mt-1">{{ $divergencia['kpis']['valor']['notas_divergentes'] }} nota(s) afetada(s)</p>
                </div>
                <div class="px-4 py-3">
                    @php $roi = $divergencia['kpis']['roi']; @endphp
                    <p class="text-[10px] font-semibold text-gray-400 uppercase tracking-wide">ROI da auditoria</p>
                    @if(($roi['exposicao_reais'] ?? 0) > 0)
                        <p class="text-lg font-bold text-gray-900">{{ number_format($roi['multiplicador'], 0, ',', '.') }}×</p>
                        <p class="text-[11px] text-gray-500 mt-1">{{ $formatMoney($roi['custo_reais']) }} revelaram {{ $formatMoney($roi['exposicao_reais']) }} em risco</p>
                    @else
                        <p class="text-lg font-bold text-gray-900">Tudo conforme</p>
                        <p class="text-[11px] text-gray-500 mt-1">{{ $roi['conformes'] }}/{{ $roi['total_documentos'] }} conformes · custo {{ $formatMoney($roi['custo_reais']) }}</p>
                    @endif
                </div>
            </div>
        </div>

        @if($statusLote === 'finalizado')
            <div class="bg-white rounded border border-gray-300 overflow-hidden mb-4">
                <div class="bg-gray-50 px-4 py-2 border-b border-gray-200">
                    <span class="text-[10px] font-semibold text-gray-500 uppercase tracking-widest">Categorias de divergência</span>
                </div>
                <div class="grid grid-cols-2 lg:grid-cols-5 divide-x divide-y lg:divide-y-0 divide-gray-200">
                    @foreach($breakdownCards as $card)
                        @php $d = $divergencia['breakdown'][$card['key']] ?? ['count' => 0, 'valor' => 0]; @endphp
                        <div class="px-4 py-3">
                            <div class="flex items-center gap-2">
                                <span class="w-1.5 h-1.5 rounded-full inline-block" style="background-color: {{ $d['count'] > 0 ? $card['hex'] : 'var(--ui-surface-strong)' }}"></span>
                                <p class="text-[10px] font-semibold text-gray-400 uppercase tracking-wide">{{ $card['label'] }}</p>
                            </div>
                            <p class="text-lg font-bold {{ $d['count'] > 0 ? 'text-gray-900' : 'text-gray-300' }} mt-1">{{ $d['count'] }}</p>
                            <p class="text-[11px] text-gray-500 mt-0.5">{{ $d['count'] > 0 ? $formatMoney($d['valor']) : $card['sub'] }}</p>
                        </div>
                    @endforeach
                </div>
            </div>
        @endif

        @if(in_array($statusLote, ['pendente', 'processando'], true))
            <div id="clearance-resultado-progresso" class="bg-white rounded border border-gray-300 overflow-hidden mb-4">
                <div class="bg-gray-50 px-4 py-2 border-b border-gray-200 flex items-center justify-between">
                    <span class="text-[10px] font-semibold text-gray-500 uppercase tracking-widest">Andamento</span>
                    <span id="clearance-resultado-percent" class="text-[10px] text-gray-500 font-mono">0%</span>
                </div>
                <div class="p-4">
                    <p id="clearance-resultado-mensagem" class="text-sm text-gray-600 mb-1">Iniciando clearance...</p>
                    <div class="w-full h-1.5 rounded-full overflow-hidden" style="background-color: var(--ui-surface-strong)">
                        <div id="clearance-resultado-bar" class="h-full" style="background-color: #1f2937; width: 8%; transition: width 350ms ease-out"></div>
                    </div>
                    @include('autenticado.partials.progresso-tempo', [
                        'prefixo' => 'clearance-resultado',
                        'dica' => 'consultamos a SEFAZ em tempo real — cada documento pode levar alguns segundos.',
                    ])
                    <p id="clearance-resultado-etapa-label" class="text-[11px] text-gray-500 mt-2 hidden"></p>
                    <div id="clearance-resultado-steps" class="hidden mt-3 flex flex-wrap gap-2"></div>
                </div>
            </div>
        @endif

        @if($statusLote === 'erro')
            <div class="bg-white rounded border border-gray-300 p-4 mb-4 border-l-4 border-l-red-500">
                <p class="text-[10px] font-semibold text-gray-400 uppercase tracking-wide">Falha crítica do processamento do lote</p>
                <p class="mt-2 text-sm text-gray-700">O lote encontrou uma falha operacional durante o processamento e não foi concluído integralmente.</p>
                <p class="mt-2 text-sm text-gray-700">Essa ocorrência não representa, por si só, o status fiscal das notas que já tiveram snapshot persistido.</p>
                <p class="mt-2 text-sm text-gray-700">Os snapshots persistidos antes da falha continuam válidos e permanecem listados abaixo.</p>
                <div class="mt-4 flex flex-wrap gap-2">
                    <a href="{{ $erroCriticoLote['action_url'] ?? config('support.whatsapp_url', 'https://wa.me/5567999844366') }}"
                       target="{{ $erroCriticoLote['action_target'] ?? '_blank' }}"
                       rel="{{ $erroCriticoLote['action_rel'] ?? 'noopener noreferrer' }}"
                       class="inline-flex items-center gap-2 px-4 py-2 rounded text-white text-sm font-medium"
                       style="background-color: #1f2937;">
                        {{ $erroCriticoLote['action_label'] ?? config('support.contact_label', 'Falar com o suporte') }}
                    </a>
                </div>
            </div>
        @endif

        @if($divergencia['divergencias']->isNotEmpty())
            <div class="bg-white rounded border border-gray-300 overflow-hidden mb-4">
                <div class="bg-gray-50 px-4 py-2 border-b border-gray-200">
                    <p class="text-[10px] font-semibold text-gray-500 uppercase tracking-widest">Divergências a investigar</p>
                    <p class="mt-1 text-[11px] text-gray-500">Listagem ordenada por severidade. Ruído abaixo da tolerância ({{ $formatMoney(\App\Services\Clearance\DivergenciaService::TOLERANCIA_ABSOLUTA_RUIDO) }} / {{ number_format(\App\Services\Clearance\DivergenciaService::TOLERANCIA_PERCENTUAL_RUIDO, 1, ',', '.') }}%) fica em seção separada.</p>
                </div>
                <div class="overflow-x-auto">
                    <table class="min-w-full tabela-cards">
                        <thead>
                            <tr class="border-b border-gray-300">
                                <th class="px-3 py-2.5 text-left text-[10px] font-semibold text-gray-400 uppercase tracking-wide bg-gray-50">Documento</th>
                                <th class="px-3 py-2.5 text-left text-[10px] font-semibold text-gray-400 uppercase tracking-wide bg-gray-50">Emitente</th>
                                <th class="px-3 py-2.5 text-right text-[10px] font-semibold text-gray-400 uppercase tracking-wide bg-gray-50">Declarado</th>
                                <th class="px-3 py-2.5 text-right text-[10px] font-semibold text-gray-400 uppercase tracking-wide bg-gray-50">SEFAZ</th>
                                <th class="px-3 py-2.5 text-right text-[10px] font-semibold text-gray-400 uppercase tracking-wide bg-gray-50">Δ</th>
                                <th class="px-3 py-2.5 text-left text-[10px] font-semibold text-gray-400 uppercase tracking-wide bg-gray-50">Severidade</th>
                                <th class="px-3 py-2.5 text-right text-[10px] font-semibold text-gray-400 uppercase tracking-wide bg-gray-50"></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @foreach($divergencia['divergencias'] as $linha)
                                @php
                                    $sevHex = $linha->severidade === 'critica' ? '#dc2626' : '#b45309';
                                    $sevLabel = $linha->severidade === 'critica' ? 'Crítica' : 'Revisar';
                                @endphp
                                <tr class="hover:bg-gray-50/50 transition-colors">
                                    <td class="px-3 py-3">
                                        <div class="flex flex-wrap items-center gap-2">
                                            <span class="whitespace-nowrap px-2 py-0.5 rounded text-[9px] font-bold uppercase tracking-wide text-white" style="background-color: #374151">{{ $linha->tipo_documento }}</span>
                                            <span class="whitespace-nowrap px-2 py-0.5 rounded text-[9px] font-bold uppercase tracking-wide text-white" style="background-color: #4b5563">{{ $linha->modelo }}</span>
                                        </div>
                                        <p class="text-sm text-gray-900 mt-1">Nº {{ $linha->numero ?: '—' }} / Série {{ $linha->serie ?: '—' }}</p>
                                        <p class="text-[10px] text-gray-400 font-mono mt-0.5">{{ $linha->chave_acesso }}</p>
                                        @if(!empty($linha->eventos_chips))
                                            <div class="flex flex-wrap gap-1 mt-1">
                                                @foreach($linha->eventos_chips as $chip)
                                                    <span class="text-[10px] font-semibold text-white px-1.5 py-0.5 rounded" style="background-color: {{ $chip['hex'] }}" title="{{ $chip['protocolo'] ? 'Protocolo '.$chip['protocolo'] : '' }}{{ $chip['data'] ? ' · '.$chip['data'] : '' }}">{{ $chip['label'] }}</span>
                                                @endforeach
                                            </div>
                                        @endif
                                        @if(in_array('partes_divergentes', (array)($linha->tipos_divergencia ?? []), true))
                                            <span class="text-[10px] font-semibold text-white px-1.5 py-0.5 rounded mt-1 inline-block" style="background-color: #7c3aed" title="Emitente/destinatário SEFAZ diferente do declarado">Partes ≠</span>
                                        @endif
                                        @if($linha->natureza_operacao ?? null)
                                            <p class="text-[10px] text-gray-400 mt-0.5">{{ $linha->natureza_operacao }}</p>
                                        @endif
                                    </td>
                                    <td class="px-3 py-3 text-sm text-gray-700" data-label="Emitente">
                                        {{ $linha->emit_nome ?: $linha->emit_cnpj ?: '—' }}
                                        @if(($linha->dest_nome ?? null) || ($linha->dest_cnpj ?? null))
                                            <p class="text-[10px] text-gray-400 mt-0.5">→ {{ $linha->dest_nome ?: $linha->dest_cnpj }}</p>
                                        @endif
                                    </td>
                                    <td class="px-3 py-3 text-sm text-gray-900 text-right font-mono whitespace-nowrap" data-label="Declarado">{{ $linha->declarado_valor_label }}</td>
                                    <td class="px-3 py-3 text-sm text-gray-900 text-right font-mono whitespace-nowrap" data-label="SEFAZ">{{ $linha->valor_total_label ?? ($linha->valor_total !== null ? $formatMoney($linha->valor_total) : '—') }}</td>
                                    <td class="px-3 py-3 text-sm text-right font-mono whitespace-nowrap" style="color: {{ $sevHex }}" data-label="Δ">
                                        <span class="font-bold">{{ $linha->delta_valor_label }}</span>
                                        <p class="text-[10px] mt-0.5">{{ $linha->delta_percentual_label }}</p>
                                    </td>
                                    <td class="px-3 py-3" data-label="Severidade">
                                        <span class="whitespace-nowrap px-2 py-0.5 rounded text-[9px] font-bold uppercase tracking-wide text-white" style="background-color: {{ $sevHex }}">{{ $sevLabel }}</span>
                                        @if(!empty($linha->motivos))
                                            <ul class="mt-1 space-y-0.5">
                                                @foreach($linha->motivos as $m)
                                                    <li class="text-[10px] text-gray-500 leading-snug">• {{ $m }}</li>
                                                @endforeach
                                            </ul>
                                        @endif
                                    </td>
                                    <td class="px-3 py-3 text-right whitespace-nowrap">
                                        @if($linha->detalhe_url ?? null)
                                            <a href="{{ $linha->detalhe_url }}" data-link class="text-xs text-gray-700 hover:text-gray-900 hover:underline">Ver documento</a>
                                        @endif
                                        @if($linha->comprovante_url ?? null)
                                            <a href="{{ $linha->comprovante_url }}" target="_blank" rel="noopener" class="block text-[11px] text-blue-700 hover:underline mt-1">ver na Receita ↗</a>
                                        @endif
                                    </td>
                                </tr>
                                @if(!empty($linha->conferencias))
                                    <tr class="border-b border-gray-100" style="background-color: var(--ui-surface-muted)">
                                        <td colspan="7" class="px-3 pb-3 pt-0">
                                            <p class="text-[10px] font-semibold uppercase tracking-wide text-gray-400 mb-1.5">Conferência Declarado × SEFAZ</p>
                                            @include('autenticado.clearance.partials._conferencias', ['conferencias' => $linha->conferencias])
                                        </td>
                                    </tr>
                                @endif
                                @if(($linha->itens_nota ?? null) && $linha->itens_nota->isNotEmpty())
                                    <tr class="border-b border-gray-100" style="background-color: var(--ui-surface-muted)">
                                        <td colspan="7" class="px-3 pb-3 pt-2">
                                            <details>
                                                <summary class="cursor-pointer select-none text-[10px] font-semibold uppercase tracking-wide text-gray-500 hover:text-gray-700">Itens da nota ({{ $linha->itens_total }}) — do seu acervo</summary>
                                                <div class="mt-2">
                                                    @include('autenticado.notas.partials._itens-tabela', [
                                                        'itens' => $linha->itens_nota,
                                                        'titulo' => 'Itens da nota',
                                                        'subtitulo' => 'Produtos e serviços escriturados no seu acervo (XML/EFD)',
                                                        'viaGemea' => (bool) ($linha->itens_via_gemea ?? false),
                                                        'totalItens' => $linha->itens_total ?? null,
                                                        'verNotaUrl' => $linha->itens_detalhe_url ?? null,
                                                    ])
                                                </div>
                                            </details>
                                        </td>
                                    </tr>
                                @endif
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @elseif($statusLote === 'finalizado' && $resultados->isNotEmpty())
            <div class="bg-white rounded border border-gray-300 p-4 mb-4 border-l-4" style="border-left-color: var(--ui-tint-green-text)">
                <p class="text-[10px] font-semibold text-gray-400 uppercase tracking-wide">Nenhuma divergência acima da tolerância</p>
                <p class="mt-2 text-sm text-gray-700">Todos os {{ $resultados->count() }} documento(s) auditado(s) estão em conformidade com a SEFAZ dentro das tolerâncias definidas.</p>
            </div>
        @elseif($statusLote === 'finalizado')
            <div class="bg-white rounded border border-gray-300 p-4 border-l-4 border-l-blue-500">
                <p class="text-[10px] font-semibold text-gray-400 uppercase tracking-wide">Aguardando snapshots persistidos</p>
                <p class="mt-2 text-sm text-gray-700">{{ $awaitResultMessage }}</p>
            </div>
        @endif

        @if($statusLote === 'finalizado' && ($divergencia['sem_divergencia']->isNotEmpty() || $divergencia['ruido']->isNotEmpty()))
            <details open class="bg-white rounded border border-gray-300 overflow-hidden mb-4">
                <summary class="cursor-pointer px-4 py-3 text-sm text-gray-700 hover:bg-gray-50 flex items-center justify-between">
                    <span>
                        <span class="text-[10px] font-semibold text-gray-400 uppercase tracking-wide">Sem divergência</span>
                        <span class="ml-2 text-gray-900 font-semibold">{{ $divergencia['sem_divergencia']->count() + $divergencia['ruido']->count() }} documento(s)</span>
                        @if($divergencia['ruido']->isNotEmpty())
                            <span class="ml-2 text-[11px] text-gray-500">({{ $divergencia['ruido']->count() }} dentro do ruído abaixo da tolerância)</span>
                        @endif
                    </span>
                    <span class="text-[10px] text-gray-400 uppercase tracking-wide">expandir</span>
                </summary>
                <div class="border-t border-gray-200">
                    <table class="min-w-full tabela-cards">
                        <thead>
                            <tr class="border-b border-gray-200 bg-gray-50">
                                <th class="px-3 py-2 text-left text-[10px] font-semibold text-gray-400 uppercase tracking-wide">Documento</th>
                                <th class="px-3 py-2 text-left text-[10px] font-semibold text-gray-400 uppercase tracking-wide">Emitente / Destinatário</th>
                                <th class="px-3 py-2 text-right text-[10px] font-semibold text-gray-400 uppercase tracking-wide">Declarado</th>
                                <th class="px-3 py-2 text-right text-[10px] font-semibold text-gray-400 uppercase tracking-wide">SEFAZ</th>
                                <th class="px-3 py-2 text-right text-[10px] font-semibold text-gray-400 uppercase tracking-wide">Δ</th>
                                <th class="px-3 py-2 text-left text-[10px] font-semibold text-gray-400 uppercase tracking-wide">Situação SEFAZ</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @foreach($divergencia['sem_divergencia']->concat($divergencia['ruido']) as $linha)
                                <tr>
                                    <td class="px-3 py-2 text-[11px] text-gray-500 font-mono align-top">
                                        {{ $linha->tipo_documento }} {{ $linha->numero }}/{{ $linha->serie }}
                                        @if(!empty($linha->eventos_chips))
                                            @foreach($linha->eventos_chips as $chip)
                                                <span class="text-[9px] font-semibold text-white px-1 py-0.5 rounded ml-1" style="background-color: {{ $chip['hex'] }}" title="{{ $chip['protocolo'] ? 'Protocolo '.$chip['protocolo'] : '' }}{{ $chip['data'] ? ' · '.$chip['data'] : '' }}">{{ $chip['label'] }}</span>
                                            @endforeach
                                        @endif
                                        @if($linha->natureza_operacao ?? null)
                                            <p class="text-[10px] text-gray-400 mt-0.5 normal-case">{{ $linha->natureza_operacao }}</p>
                                        @endif
                                        @if($linha->detalhe_url ?? null)
                                            <a href="{{ $linha->detalhe_url }}" data-link class="block text-[10px] text-gray-700 hover:text-gray-900 hover:underline mt-0.5">Ver documento</a>
                                        @endif
                                        @if($linha->comprovante_url ?? null)
                                            <a href="{{ $linha->comprovante_url }}" target="_blank" rel="noopener" class="text-[10px] text-blue-700 hover:underline">ver na Receita ↗</a>
                                        @endif
                                    </td>
                                    <td class="px-3 py-2 text-sm text-gray-700 align-top" data-label="Emitente / Destinatário">
                                        {{ $linha->emit_nome ?: $linha->emit_cnpj ?: '—' }}
                                        @if(($linha->dest_nome ?? null) || ($linha->dest_cnpj ?? null))
                                            <p class="text-[10px] text-gray-400 mt-0.5">→ {{ $linha->dest_nome ?: $linha->dest_cnpj }}</p>
                                        @endif
                                    </td>
                                    <td class="px-3 py-2 text-sm text-gray-700 text-right font-mono align-top whitespace-nowrap" data-label="Declarado">{{ $linha->declarado_valor_label }}</td>
                                    <td class="px-3 py-2 text-sm text-gray-700 text-right font-mono align-top whitespace-nowrap" data-label="SEFAZ">{{ $linha->valor_total_label ?? ($linha->valor_total !== null ? $formatMoney($linha->valor_total) : '—') }}</td>
                                    <td class="px-3 py-2 text-sm text-gray-500 text-right font-mono align-top whitespace-nowrap" data-label="Δ">{{ $linha->delta_valor_label }}</td>
                                    <td class="px-3 py-2 align-top" data-label="Situação SEFAZ">
                                        <span class="whitespace-nowrap px-2 py-0.5 rounded text-[9px] font-bold uppercase tracking-wide text-white" style="background-color: {{ $linha->status_hex ?? '#374151' }}">{{ $linha->status_label ?? $linha->status }}</span>
                                        @if(!empty($linha->motivos))
                                            <ul class="mt-1 space-y-0.5">
                                                @foreach($linha->motivos as $m)
                                                    {{-- Parecer positivo em verde (não cinza) — cor acompanha o veredito da linha --}}
                                                    <li class="text-[10px] leading-snug" style="color: {{ ($linha->severidade ?? null) === 'ok' ? 'var(--ui-tint-green-text)' : 'var(--ui-text-muted)' }}">{{ ($linha->severidade ?? null) === 'ok' ? '✓' : '•' }} {{ $m }}</li>
                                                @endforeach
                                            </ul>
                                        @endif
                                    </td>
                                </tr>
                                @if(!empty($linha->conferencias))
                                    <tr style="background-color: var(--ui-surface-muted)">
                                        <td colspan="6" class="px-3 pb-3 pt-0">
                                            <p class="text-[10px] font-semibold uppercase tracking-wide text-gray-400 mb-1.5">Conferência Declarado × SEFAZ</p>
                                            @include('autenticado.clearance.partials._conferencias', ['conferencias' => $linha->conferencias])
                                        </td>
                                    </tr>
                                @endif
                                @if(($linha->itens_nota ?? null) && $linha->itens_nota->isNotEmpty())
                                    <tr style="background-color: var(--ui-surface-muted)">
                                        <td colspan="6" class="px-3 pb-3 pt-2">
                                            <details>
                                                <summary class="cursor-pointer select-none text-[10px] font-semibold uppercase tracking-wide text-gray-500 hover:text-gray-700">Itens da nota ({{ $linha->itens_total }}) — do seu acervo</summary>
                                                <div class="mt-2">
                                                    @include('autenticado.notas.partials._itens-tabela', [
                                                        'itens' => $linha->itens_nota,
                                                        'titulo' => 'Itens da nota',
                                                        'subtitulo' => 'Produtos e serviços escriturados no seu acervo (XML/EFD)',
                                                        'viaGemea' => (bool) ($linha->itens_via_gemea ?? false),
                                                        'totalItens' => $linha->itens_total ?? null,
                                                        'verNotaUrl' => $linha->itens_detalhe_url ?? null,
                                                    ])
                                                </div>
                                            </details>
                                        </td>
                                    </tr>
                                @endif
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </details>

            {{-- Clearance Full — Camada A: regularidade da contraparte (cadastral + SINTEGRA + CND Federal). --}}
            @include('autenticado.clearance.partials._regularidade-contraparte', ['regularidade' => $regularidade ?? []])

            {{-- Camada B: a consulta COM certificado já traz tributos/itens completos, mas o
                 confronto com o declarado (EFD/XML) ainda não foi construído — segue "em breve".
                 Gate próprio (não `full.habilitado`, que é a Camada A). --}}
            @unless(config('clearance.comparacao_declarado'))
                <div class="bg-white rounded border border-dashed border-gray-300 p-4 mb-4">
                    <div class="flex items-center gap-2">
                        <span class="text-[10px] font-bold uppercase tracking-wide text-white px-2 py-0.5 rounded" style="background-color: #6b7280">Em breve</span>
                        <p class="text-sm font-semibold text-gray-700">Tributos e itens (Declarado × SEFAZ)</p>
                    </div>
                    <p class="text-[12px] text-gray-500 mt-1">Comparação de ICMS/PIS/COFINS/IPI e confronto item-a-item entre o que foi declarado (EFD/XML) e o que a SEFAZ tem. Com o certificado digital A1 cadastrado, a consulta já traz esses dados — falta o confronto nas telas.</p>
                </div>
            @endunless

            <p class="text-[11px] text-gray-500 mt-2">
                Dados confrontados com a Receita Federal em
                {{ $lote->processado_em?->format('d/m/Y H:i') ?? '—' }}.
                Snapshot arquivado por documento ({{ $divergencia['kpis']['existencia']['total'] }} chave(s)) para evidência de auditoria.
            </p>
        @endif
    </div>
</div>

<x-download-overlay id="download-overlay-clearance-resultado" texto="Gerando arquivo…" />

<script src="{{ asset('js/clearance-resultado.js') }}?v={{ @filemtime(public_path('js/clearance-resultado.js')) ?: time() }}" defer></script>
