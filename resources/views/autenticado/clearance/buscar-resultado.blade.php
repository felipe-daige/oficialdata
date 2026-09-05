@php
    $notaResultado = $notaResultado ?? null;
    $statusMeta = $statusMeta ?? ['label' => 'Pendente', 'hex' => '#9ca3af'];
    $tipoDocumento = strtoupper((string) ($tipoDocumento ?? 'NFE'));
    $chaveConsultada = $chaveConsultada ?? null;
    $aguardaPersistencia = (bool) ($aguardaPersistencia ?? false);
    $statusLote = \App\Models\ConsultaLote::normalizeStatus($lote->status ?? 'pendente');
    $erroCriticoLote = $lote->publicErrorUi([
        'context' => 'clearance-busca-avulsa',
        'url' => request()->getPathInfo(),
    ]);
@endphp

<div
    class="min-h-screen bg-gray-100"
    id="clearance-resultado-root"
    data-status="{{ $statusLote }}"
    data-tab-id="{{ $lote->tab_id ?? '' }}"
    data-stream-url="{{ url('/app/consulta/progresso/stream') }}"
    data-json-url="{{ route('app.clearance.buscar.resultado', ['consultaLoteId' => $lote->id, 'tipo_documento' => strtolower($tipoDocumento), 'chave_acesso' => $chaveConsultada]) }}"
    data-await-result="{{ $aguardaPersistencia ? '1' : '0' }}"
    data-poll-result="1"
    data-progress-snapshot='@json($progressSnapshot ?? null)'
    {{-- Trilha de etapas (ClearanceEtapas) — mesmo contrato da tela do lote. --}}
    data-etapas='@json($etapasClearance ?? [])'
    data-iniciado-em="{{ optional($lote->created_at)->timestamp }}"
>
    <div class="w-full px-4 sm:px-6 lg:px-8 py-4 sm:py-8">
        <x-clearance.certificado-banner />

        <div class="mb-4 sm:mb-6 flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
            <div>
                <a href="/app/clearance/buscar" data-link class="inline-flex items-center gap-2 text-xs text-gray-600 hover:text-gray-900 hover:underline mb-3">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"></path>
                    </svg>
                    Voltar para busca avulsa
                </a>
                <h1 class="text-lg sm:text-xl font-bold text-gray-900 uppercase tracking-wide">Resultado da Busca de Nota</h1>
                <p class="text-xs text-gray-500 mt-1">A consulta abre nesta página e acompanha o processamento até a finalização do DF-e.</p>
            </div>
            <span class="whitespace-nowrap px-2 py-0.5 rounded text-[10px] font-bold uppercase tracking-wide text-white self-start" style="background-color: {{ $statusMeta['hex'] }}">
                {{ $statusMeta['label'] }}
            </span>
        </div>

        <div class="bg-white rounded border border-gray-300 overflow-hidden mb-4">
            <div class="bg-gray-50 px-4 py-2 border-b border-gray-200">
                <span class="text-[10px] font-semibold text-gray-500 uppercase tracking-widest">Resumo Operacional</span>
            </div>
            <div class="grid grid-cols-2 lg:grid-cols-4 divide-x divide-y lg:divide-y-0 divide-gray-200">
                <div class="px-4 py-3">
                    <p class="text-[10px] font-semibold text-gray-400 uppercase tracking-wide">Consulta</p>
                    <p class="text-lg font-bold text-gray-900">#{{ $lote->id }}</p>
                    <p class="text-[11px] text-gray-500 mt-1">busca avulsa</p>
                </div>
                <div class="px-4 py-3">
                    <p class="text-[10px] font-semibold text-gray-400 uppercase tracking-wide">Documento</p>
                    <p class="text-lg font-bold text-gray-900">{{ $tipoDocumento === 'CTE' ? 'CT-e' : 'NF-e' }}</p>
                    <p class="text-[11px] text-gray-500 mt-1">consulta unitária</p>
                </div>
                <div class="px-4 py-3">
                    <p class="text-[10px] font-semibold text-gray-400 uppercase tracking-wide">Cliente</p>
                    <p class="text-sm font-bold text-gray-900">{{ $lote->cliente?->razao_social ?? 'Não informado' }}</p>
                    <p class="text-[11px] text-gray-500 mt-1">vínculo obrigatório</p>
                </div>
                <div class="px-4 py-3">
                    <p class="text-[10px] font-semibold text-gray-400 uppercase tracking-wide">Custo</p>
                    <p class="text-lg font-bold text-gray-900">@brl((($lote->creditos_cobrados ?? 0)))</p>
                    <p class="text-[11px] text-gray-500 mt-1">debitados nesta consulta</p>
                </div>
            </div>
        </div>

        @if(in_array($statusLote, ['pendente', 'processando'], true))
            <div id="clearance-resultado-progresso" class="bg-white rounded border border-gray-300 overflow-hidden mb-4">
                <div class="bg-gray-50 px-4 py-2 border-b border-gray-200 flex items-center justify-between">
                    <span class="text-[10px] font-semibold text-gray-500 uppercase tracking-widest">Andamento</span>
                    <span id="clearance-resultado-percent" class="text-[10px] text-gray-500 font-mono">0%</span>
                </div>
                <div class="p-4">
                    <p id="clearance-resultado-mensagem" class="text-sm text-gray-600 mb-1">Iniciando consulta...</p>
                    <div class="w-full h-1.5 rounded-full overflow-hidden" style="background-color: var(--ui-surface-strong)">
                        <div id="clearance-resultado-bar" class="h-full" style="background-color: #1f2937; width: 8%; transition: width 350ms ease-out"></div>
                    </div>
                    @include('autenticado.partials.progresso-tempo', [
                        'prefixo' => 'clearance-resultado',
                        'dica' => 'consultamos a SEFAZ em tempo real — pode levar alguns segundos.',
                    ])
                    <p id="clearance-resultado-etapa-label" class="text-[11px] text-gray-500 mt-2 hidden"></p>
                    <div id="clearance-resultado-steps" class="hidden mt-3 flex flex-wrap gap-2"></div>
                </div>
            </div>
        @endif

        @if($statusLote === 'erro')
            @include('autenticado.partials.system-critical-error', ['errorUi' => $erroCriticoLote])
        @elseif($notaResultado)
            <x-proximos-passos
                class="mb-4"
                descricao="Abra o documento completo, compartilhe este resultado ou faça uma nova busca."
                data-clearance-busca-acoes
            >
                @if(!empty($notaResultado['detalhe_url']))
                    <a href="{{ $notaResultado['detalhe_url'] }}" data-link
                       class="auth-control inline-flex w-full items-center justify-center gap-2 whitespace-nowrap rounded text-white transition-opacity hover:opacity-90 xl:w-auto"
                       style="background-color: var(--ui-action)">
                        <svg class="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8Z" />
                            <path stroke-linecap="round" stroke-linejoin="round" d="M14 2v6h6M9 13h6M9 17h4" />
                        </svg>
                        <span>Ver detalhe do documento</span>
                    </a>
                @endif

                <a href="/app/clearance/buscar" data-link
                   class="auth-control inline-flex w-full items-center justify-center gap-2 whitespace-nowrap rounded border font-medium transition-colors hover:bg-gray-50 xl:w-auto"
                   @if(empty($notaResultado['detalhe_url']))
                       style="background-color: var(--ui-action); border-color: var(--ui-action); color: #ffffff"
                   @else
                       style="border-color: var(--ui-tint-action-border); color: var(--ui-action)"
                   @endif
                >
                    <svg class="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 5v14m-7-7h14" />
                    </svg>
                    <span>Nova busca</span>
                </a>

                @if(!empty($notaResultado['consulta_lote_id']))
                    <x-export-menu id="modal-exportar-busca-avulsa" titulo="Exportar documento"
                                   descricao="Resultado da consulta deste documento — mesmo conteúdo da tela."
                                   overlay="download-overlay-busca-avulsa"
                                   class="w-full whitespace-nowrap xl:w-auto">
                        <x-export-grupo label="Documento" />
                        <x-export-option format="pdf"
                            :path="route('app.clearance.buscar.resultado-pdf', ['consultaLoteId' => $notaResultado['consulta_lote_id']])"
                            modalId="modal-exportar-busca-avulsa"
                            overlay="download-overlay-busca-avulsa"
                            descricao="Situação na SEFAZ, partes, eventos, totais e itens — pronto para enviar." />
                        <x-export-grupo label="Planilhas" />
                        <x-export-option format="xlsx"
                            :path="route('app.clearance.buscar.resultado-xlsx', ['consultaLoteId' => $notaResultado['consulta_lote_id']])"
                            modalId="modal-exportar-busca-avulsa"
                            overlay="download-overlay-busca-avulsa"
                            descricao="Abas Documento, Eventos e Produtos/Componentes." />
                        <x-export-option format="csv"
                            :path="route('app.clearance.buscar.resultado-csv', ['consultaLoteId' => $notaResultado['consulta_lote_id']])"
                            modalId="modal-exportar-busca-avulsa"
                            overlay="download-overlay-busca-avulsa"
                            descricao="Seções empilhadas em texto puro (documento, eventos, itens)." />
                    </x-export-menu>
                @endif
            </x-proximos-passos>

            <div class="bg-white rounded border border-gray-300 overflow-hidden">
                <div class="bg-gray-50 px-4 py-2 border-b border-gray-200 flex flex-col gap-1 sm:flex-row sm:items-center sm:justify-between">
                    <span class="text-[10px] font-semibold text-gray-500 uppercase tracking-widest">Resultado Final</span>
                    <div class="flex items-center gap-2 self-start sm:self-auto">
                        <span class="whitespace-nowrap px-2 py-0.5 rounded text-[10px] font-bold uppercase tracking-wide text-white" style="background-color: {{ $notaResultado['situacao_hex'] ?? '#374151' }}">
                            {{ $notaResultado['situacao'] ?? 'INDETERMINADO' }}
                        </span>
                    </div>
                </div>
                <div class="p-4 space-y-3">
                    <div class="grid grid-cols-2 lg:grid-cols-4 gap-2">
                        <div class="border border-gray-200 rounded p-3 bg-gray-50/60">
                            <p class="text-[10px] font-semibold text-gray-400 uppercase tracking-wide">Tipo</p>
                            <p class="text-sm font-bold text-gray-900 mt-1">{{ $notaResultado['tipo_documento'] ?? $tipoDocumento }}</p>
                        </div>
                        <div class="border border-gray-200 rounded p-3 bg-gray-50/60">
                            <p class="text-[10px] font-semibold text-gray-400 uppercase tracking-wide">Situação</p>
                            <p class="text-sm font-bold text-gray-900 mt-1">{{ $notaResultado['situacao'] ?? '—' }}</p>
                        </div>
                        <div class="border border-gray-200 rounded p-3 bg-gray-50/60">
                            <p class="text-[10px] font-semibold text-gray-400 uppercase tracking-wide">Valor total</p>
                            <p class="text-sm font-bold text-gray-900 font-mono mt-1 whitespace-nowrap">{{ $notaResultado['valor_total_label'] ?? '—' }}</p>
                        </div>
                        <div class="border border-gray-200 rounded p-3 bg-gray-50/60">
                            <p class="text-[10px] font-semibold text-gray-400 uppercase tracking-wide">Emissão</p>
                            <p class="text-sm font-bold text-gray-900 mt-1">{{ $notaResultado['data_emissao'] ?? '—' }}</p>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 lg:grid-cols-2 gap-2">
                        <div class="border border-gray-200 rounded p-3">
                            <p class="text-[10px] font-semibold text-gray-400 uppercase tracking-wide">Emitente</p>
                            <p class="text-sm text-gray-900 mt-1">{{ $notaResultado['emit'] ?? '—' }}</p>
                        </div>
                        <div class="border border-gray-200 rounded p-3">
                            <p class="text-[10px] font-semibold text-gray-400 uppercase tracking-wide">Destinatário / Tomador</p>
                            <p class="text-sm text-gray-900 mt-1">{{ $notaResultado['dest'] ?? '—' }}</p>
                            @if(!empty($notaResultado['dest_identificado_acervo']))
                                <span class="inline-block mt-1 px-1.5 py-0.5 rounded text-[10px] font-semibold text-white" style="background-color: #0e7490;">Identificado no seu acervo</span>
                            @endif
                        </div>
                    </div>

                    <div class="grid grid-cols-1 lg:grid-cols-[1fr,240px] gap-2">
                        <div class="border border-gray-200 rounded p-3">
                            <p class="text-[10px] font-semibold text-gray-400 uppercase tracking-wide">Chave consultada</p>
                            <p class="text-xs text-gray-900 font-mono break-all mt-1">{{ $notaResultado['nfe_id'] ?? $chaveConsultada ?? '—' }}</p>
                        </div>
                        <div class="border border-gray-200 rounded p-3">
                            <p class="text-[10px] font-semibold text-gray-400 uppercase tracking-wide">Cliente associado</p>
                            <p class="text-sm text-gray-900 mt-1">{{ $notaResultado['cliente_nome'] ?? ($lote->cliente?->razao_social ?? '—') }}</p>
                        </div>
                    </div>

                    @php $detalhes = $notaResultado['detalhes'] ?? null; @endphp
                    @if($detalhes)
                        @php $isCteResultado = ($notaResultado['tipo_documento'] ?? '') === 'CTE'; @endphp

                        {{-- Consulta pública: SEFAZ mascara dados — explica e atalha pro certificado A1 --}}
                        @if(!empty($detalhes['consulta_sem_certificado']))
                            <div class="border rounded overflow-hidden" style="border-color: var(--ui-tint-action-border);">
                                <div class="px-3 py-2.5 flex flex-col sm:flex-row sm:items-center gap-2 sm:gap-3" style="background-color: var(--ui-tint-action-bg);">
                                    <div class="flex-1">
                                        <p class="text-[10px] font-bold uppercase tracking-widest" style="color: var(--ui-tint-action-text);">Consulta pública (sem certificado digital)</p>
                                        <p class="text-xs mt-0.5" style="color: var(--ui-tint-action-text);">
                                            A SEFAZ oculta parte dos dados nesse tipo de consulta: CNPJ e nome da contraparte aparecem mascarados, descrições de itens vêm reduzidas e totais/tributos não são informados.
                                            @if(!empty($detalhes['certificado_cadastrado']))
                                                Seu certificado A1 já está cadastrado — a consulta completa com certificado será usada assim que estiver disponível na plataforma.
                                            @else
                                                Com um certificado digital A1 cadastrado, a consulta retorna o documento completo.
                                            @endif
                                        </p>
                                    </div>
                                    @if(empty($detalhes['certificado_cadastrado']))
                                        <a href="/app/minha-empresa#certificado-digital" data-link
                                           class="self-start sm:self-center whitespace-nowrap inline-flex items-center justify-center px-3 py-1.5 text-white rounded text-xs font-semibold"
                                           style="background-color: #1d4ed8;">
                                            Cadastrar certificado A1
                                        </a>
                                    @endif
                                </div>
                            </div>
                        @endif

                        {{-- Dados da operação --}}
                        <div class="border border-gray-200 rounded overflow-hidden">
                            <div class="bg-gray-50 px-3 py-2 border-b border-gray-200">
                                <span class="text-[10px] font-semibold text-gray-500 uppercase tracking-widest">Dados da operação</span>
                            </div>
                            <div class="grid grid-cols-2 lg:grid-cols-4 divide-x divide-y lg:divide-y-0 divide-gray-200">
                                <div class="px-3 py-2.5 col-span-2 lg:col-span-1">
                                    <p class="text-[10px] font-semibold text-gray-400 uppercase tracking-wide">Natureza da operação</p>
                                    <p class="text-xs text-gray-900 mt-1">{{ $detalhes['natureza_operacao'] ?? '—' }}</p>
                                </div>
                                @if($isCteResultado)
                                    <div class="px-3 py-2.5">
                                        <p class="text-[10px] font-semibold text-gray-400 uppercase tracking-wide">Tipo de serviço / CFOP</p>
                                        <p class="text-xs text-gray-900 mt-1">{{ $detalhes['tipo_servico'] ?? '—' }}{{ !empty($detalhes['cfop']) ? ' · CFOP '.$detalhes['cfop'] : '' }}</p>
                                    </div>
                                    <div class="px-3 py-2.5">
                                        <p class="text-[10px] font-semibold text-gray-400 uppercase tracking-wide">Modal / Trajeto</p>
                                        <p class="text-xs text-gray-900 mt-1">{{ $detalhes['modal'] ?? '—' }}{{ !empty($detalhes['trajeto']) ? ' · '.$detalhes['trajeto'] : '' }}</p>
                                    </div>
                                    <div class="px-3 py-2.5">
                                        <p class="text-[10px] font-semibold text-gray-400 uppercase tracking-wide">Valor da carga</p>
                                        <p class="text-xs text-gray-900 font-mono mt-1">{{ $detalhes['valor_carga_label'] ?? '—' }}</p>
                                    </div>
                                @else
                                    <div class="px-3 py-2.5">
                                        <p class="text-[10px] font-semibold text-gray-400 uppercase tracking-wide">Tipo de operação</p>
                                        <p class="text-xs text-gray-900 mt-1">{{ $detalhes['tipo_operacao'] ?? '—' }}</p>
                                    </div>
                                    <div class="px-3 py-2.5">
                                        <p class="text-[10px] font-semibold text-gray-400 uppercase tracking-wide">Versão XML</p>
                                        <p class="text-xs text-gray-900 mt-1">{{ $detalhes['versao_xml'] ?? '—' }}</p>
                                    </div>
                                    <div class="px-3 py-2.5">
                                        <p class="text-[10px] font-semibold text-gray-400 uppercase tracking-wide">Abrangência</p>
                                        <p class="text-xs text-gray-900 mt-1">{{ ($detalhes['consulta_sem_certificado'] ?? false) ? 'Consulta pública (sem certificado)' : 'Consulta completa' }}</p>
                                    </div>
                                @endif
                            </div>
                        </div>

                        {{-- Partes --}}
                        <div class="border border-gray-200 rounded overflow-hidden">
                            <div class="bg-gray-50 px-3 py-2 border-b border-gray-200">
                                <span class="text-[10px] font-semibold text-gray-500 uppercase tracking-widest">Partes do documento</span>
                            </div>
                            <div class="grid grid-cols-1 lg:grid-cols-2 divide-y lg:divide-y-0 lg:divide-x divide-gray-200">
                                <div class="px-3 py-2.5">
                                    <p class="text-[10px] font-semibold text-gray-400 uppercase tracking-wide">Emitente</p>
                                    <p class="text-sm text-gray-900 mt-1">{{ $detalhes['emit']['nome'] ?? '—' }}</p>
                                    <p class="text-[11px] text-gray-500 font-mono">{{ $detalhes['emit']['documento'] ?? '' }}</p>
                                    <p class="text-[11px] text-gray-500">
                                        {{ !empty($detalhes['emit']['ie']) ? 'IE '.$detalhes['emit']['ie'] : '' }}
                                        {{ !empty($detalhes['emit']['local']) ? ' · '.$detalhes['emit']['local'] : '' }}
                                    </p>
                                </div>
                                @if($isCteResultado)
                                    <div class="px-3 py-2.5 space-y-2">
                                        @forelse($detalhes['partes'] ?? [] as $parte)
                                            <div>
                                                <p class="text-[10px] font-semibold text-gray-400 uppercase tracking-wide">{{ $parte['papel'] }}</p>
                                                <p class="text-sm text-gray-900">{{ $parte['nome'] ?? '—' }}</p>
                                                <p class="text-[11px] text-gray-500 font-mono">{{ $parte['documento'] ?? '' }}{{ !empty($parte['local']) ? ' · '.$parte['local'] : '' }}</p>
                                                @if(!empty($parte['identificado_acervo']))
                                                    <span class="inline-block mt-0.5 px-1.5 py-0.5 rounded text-[10px] font-semibold text-white" style="background-color: #0e7490;">Identificado no seu acervo</span>
                                                @endif
                                            </div>
                                        @empty
                                            <p class="text-xs text-gray-500">Sem partes adicionais informadas.</p>
                                        @endforelse
                                    </div>
                                @else
                                    <div class="px-3 py-2.5">
                                        <p class="text-[10px] font-semibold text-gray-400 uppercase tracking-wide">Destinatário</p>
                                        <p class="text-sm text-gray-900 mt-1">{{ $detalhes['dest']['nome'] ?? '—' }}</p>
                                        <p class="text-[11px] text-gray-500 font-mono">{{ $detalhes['dest']['documento'] ?? '' }}</p>
                                        <p class="text-[11px] text-gray-500">{{ $detalhes['dest']['local'] ?? '' }}</p>
                                        @if(!empty($detalhes['dest']['identificado_acervo']))
                                            <span class="inline-block mt-0.5 px-1.5 py-0.5 rounded text-[10px] font-semibold text-white" style="background-color: #0e7490;">Identificado no seu acervo</span>
                                        @endif
                                    </div>
                                @endif
                            </div>
                        </div>

                        {{-- Eventos SEFAZ — linha do tempo --}}
                        @if(!empty($detalhes['eventos_timeline']))
                            <div class="border border-gray-200 rounded overflow-hidden">
                                <div class="bg-gray-50 px-3 py-2 border-b border-gray-200">
                                    <span class="text-[10px] font-semibold text-gray-500 uppercase tracking-widest">Eventos na SEFAZ</span>
                                </div>
                                <div class="px-4 py-3">
                                    <ol style="position: relative; margin-left: 5px; border-left: 2px solid var(--ui-border-soft); list-style: none; padding-left: 0;">
                                        @foreach($detalhes['eventos_timeline'] as $ev)
                                            <li style="position: relative; padding-left: 18px; {{ $loop->last ? '' : 'padding-bottom: 16px;' }}">
                                                <span style="position: absolute; left: -7px; top: 3px; width: 12px; height: 12px; border-radius: 9999px; border: 2px solid var(--ui-border-soft); box-shadow: 0 0 0 1px var(--ui-border-soft); background-color: {{ $ev['hex'] ?? '#374151' }};"></span>
                                                <div class="flex flex-wrap items-center gap-2">
                                                    <span class="px-1.5 py-0.5 rounded text-[10px] font-bold uppercase tracking-wide text-white" style="background-color: {{ $ev['hex'] ?? '#374151' }}">{{ $ev['label'] }}</span>
                                                    @if(!empty($ev['data_label']))
                                                        <span class="text-[11px] text-gray-500">{{ $ev['data_label'] }}</span>
                                                    @endif
                                                </div>
                                                @if(!empty($ev['descricao']) && mb_strtoupper($ev['descricao']) !== mb_strtoupper($ev['label']))
                                                    <p class="text-xs text-gray-700 mt-0.5">{{ $ev['descricao'] }}</p>
                                                @endif
                                                @if(!empty($ev['protocolo']))
                                                    <p class="text-[11px] text-gray-500 font-mono mt-0.5">Protocolo {{ $ev['protocolo'] }}</p>
                                                @endif
                                            </li>
                                        @endforeach
                                    </ol>
                                </div>
                            </div>
                        @endif

                        {{-- Totais (NF-e) / Componentes da prestação (CT-e) --}}
                        @if($isCteResultado && !empty($detalhes['componentes']))
                            <div class="border border-gray-200 rounded overflow-hidden">
                                <div class="bg-gray-50 px-3 py-2 border-b border-gray-200">
                                    <span class="text-[10px] font-semibold text-gray-500 uppercase tracking-widest">Componentes da prestação</span>
                                </div>
                                <div class="grid grid-cols-2 lg:grid-cols-4 divide-x divide-y lg:divide-y-0 divide-gray-200">
                                    @foreach($detalhes['componentes'] as $componente)
                                        <div class="px-3 py-2.5">
                                            <p class="text-[10px] font-semibold text-gray-400 uppercase tracking-wide">{{ $componente['nome'] }}</p>
                                            <p class="text-xs text-gray-900 font-mono mt-1">{{ $componente['valor'] !== null ? 'R$ '.$componente['valor'] : '—' }}</p>
                                        </div>
                                    @endforeach
                                    @if(($detalhes['nfes_referenciadas_count'] ?? 0) > 0)
                                        <div class="px-3 py-2.5">
                                            <p class="text-[10px] font-semibold text-gray-400 uppercase tracking-wide">NF-e referenciadas</p>
                                            <p class="text-xs text-gray-900 mt-1">{{ $detalhes['nfes_referenciadas_count'] }}</p>
                                        </div>
                                    @endif
                                </div>
                            </div>
                        @elseif(!$isCteResultado && !empty($detalhes['totais']))
                            <div class="border border-gray-200 rounded overflow-hidden">
                                <div class="bg-gray-50 px-3 py-2 border-b border-gray-200">
                                    <span class="text-[10px] font-semibold text-gray-500 uppercase tracking-widest">Totais informados pela SEFAZ</span>
                                </div>
                                <div class="grid grid-cols-2 lg:grid-cols-4 divide-x divide-y lg:divide-y-0 divide-gray-200">
                                    @foreach($detalhes['totais'] as $total)
                                        <div class="px-3 py-2.5">
                                            <p class="text-[10px] font-semibold text-gray-400 uppercase tracking-wide">{{ $total['label'] }}</p>
                                            <p class="text-xs text-gray-900 font-mono mt-1">{{ $total['valor'] }}</p>
                                        </div>
                                    @endforeach
                                </div>
                            </div>
                        @endif

                        {{-- Produtos (NF-e, quando a consulta traz itens) --}}
                        @if(!$isCteResultado && !empty($detalhes['produtos']))
                            <div class="border border-gray-200 rounded overflow-hidden">
                                <div class="bg-gray-50 px-3 py-2 border-b border-gray-200">
                                    <div class="flex items-center justify-between gap-2 flex-wrap">
                                        <span class="text-[10px] font-semibold text-gray-500 uppercase tracking-widest">Produtos ({{ count($detalhes['produtos']) }})</span>
                                        @if(!empty($detalhes['consulta_sem_certificado']))
                                            <span class="inline-flex items-center gap-1.5 px-2 py-1 rounded text-[10px] font-semibold" style="background-color: var(--ui-tint-action-bg); color: var(--ui-tint-action-text); border: 1px solid var(--ui-tint-action-border);">
                                                <svg class="w-3 h-3 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M16.5 10.5V6.75a4.5 4.5 0 10-9 0v3.75m-.75 11.25h10.5a2.25 2.25 0 002.25-2.25v-6.75a2.25 2.25 0 00-2.25-2.25H6.75a2.25 2.25 0 00-2.25 2.25v6.75a2.25 2.25 0 002.25 2.25z" />
                                                </svg>
                                                <span>Descrições reduzidas na consulta pública</span>
                                                <a href="/app/minha-empresa#certificado-digital" data-link class="underline font-bold whitespace-nowrap">ver completas com certificado A1</a>
                                            </span>
                                        @endif
                                    </div>
                                </div>
                                <div class="overflow-x-auto">
                                    <table class="w-full text-xs">
                                        <thead>
                                            <tr class="bg-gray-50 text-left text-[10px] font-semibold text-gray-500 uppercase tracking-wide">
                                                <th class="px-3 py-2">Descrição</th>
                                                <th class="px-3 py-2">NCM</th>
                                                <th class="px-3 py-2">CFOP</th>
                                                <th class="px-3 py-2 text-right">Qtd</th>
                                                <th class="px-3 py-2 text-right">Valor</th>
                                            </tr>
                                        </thead>
                                        <tbody class="divide-y divide-gray-100">
                                            @foreach($detalhes['produtos'] as $produto)
                                                <tr>
                                                    <td class="px-3 py-2 text-gray-900">{{ $produto['descricao'] }}</td>
                                                    <td class="px-3 py-2 text-gray-600 font-mono">{{ $produto['ncm'] ?? '—' }}</td>
                                                    <td class="px-3 py-2 text-gray-600 font-mono">{{ $produto['cfop'] ?? '—' }}</td>
                                                    <td class="px-3 py-2 text-gray-600 text-right">{{ $produto['quantidade'] ?? '—' }}</td>
                                                    <td class="px-3 py-2 text-gray-900 font-mono text-right">{{ $produto['valor'] ?? '—' }}</td>
                                                </tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        @endif

                        {{-- Metadados da consulta --}}
                        <div class="grid grid-cols-2 lg:grid-cols-4 gap-2">
                            <div class="border border-gray-200 rounded p-3 bg-gray-50/60">
                                <p class="text-[10px] font-semibold text-gray-400 uppercase tracking-wide">Consultado em</p>
                                <p class="text-xs text-gray-900 mt-1">{{ $notaResultado['consultado_em'] ?? '—' }}</p>
                            </div>
                            @if($isCteResultado)
                                <div class="border border-gray-200 rounded p-3 bg-gray-50/60">
                                    <p class="text-[10px] font-semibold text-gray-400 uppercase tracking-wide">Valor da prestação</p>
                                    <p class="text-xs text-gray-900 font-mono mt-1">{{ $detalhes['valor_prestacao_label'] ?? '—' }}</p>
                                </div>
                            @endif
                            @if(!empty($detalhes['comprovante_url']))
                                <div class="border border-gray-200 rounded p-3 bg-gray-50/60">
                                    <p class="text-[10px] font-semibold text-gray-400 uppercase tracking-wide">Comprovante</p>
                                    <a href="{{ $detalhes['comprovante_url'] }}" target="_blank" rel="noopener" class="text-xs text-blue-700 hover:underline mt-1 inline-block">Abrir comprovante oficial</a>
                                </div>
                            @endif
                            @if(!empty($detalhes['url_xml']))
                                <div class="border border-gray-200 rounded p-3 bg-gray-50/60">
                                    <p class="text-[10px] font-semibold text-gray-400 uppercase tracking-wide">XML</p>
                                    <a href="{{ $detalhes['url_xml'] }}" target="_blank" rel="noopener" class="text-xs text-blue-700 hover:underline mt-1 inline-block">Baixar XML</a>
                                </div>
                            @endif
                        </div>
                    @endif

                    {{-- Clearance Full — Camada A: regularidade da contraparte da nota consultada. --}}
                    @include('autenticado.clearance.partials._regularidade-contraparte', ['regularidade' => $regularidade ?? []])

                    {{-- Nenhum dos CNPJs é cliente: usuário classifica quem é cliente e quem é participante --}}
                    @if(!empty($classificacaoPartes))
                        <div id="classificar-partes-bloco"
                             class="border rounded overflow-hidden"
                             style="border-color: var(--ui-tint-amber-border);"
                             data-endpoint="{{ route('app.clearance.buscar.classificar-partes') }}"
                             data-chave="{{ $classificacaoPartes['chave_acesso'] }}">
                            <div class="px-3 py-2 border-b" style="background-color: var(--ui-tint-amber-bg); border-color: var(--ui-tint-amber-border);">
                                <p class="text-[10px] font-bold uppercase tracking-widest" style="color: var(--ui-tint-amber-text);">Organize sua carteira</p>
                                <p class="text-xs mt-0.5" style="color: var(--ui-tint-amber-text);">Nenhum destes CNPJs está cadastrado como seu cliente. Qual deles é o seu cliente? O outro será registrado como participante (contraparte).</p>
                            </div>
                            <div class="grid grid-cols-1 sm:grid-cols-2 divide-y sm:divide-y-0 sm:divide-x divide-gray-200 bg-white">
                                @foreach($classificacaoPartes['lados'] as $parte)
                                    <div class="px-3 py-3 flex flex-col gap-2">
                                        <div>
                                            <p class="text-[10px] font-semibold text-gray-400 uppercase tracking-wide">{{ $parte['papel'] }}</p>
                                            <p class="text-sm font-semibold text-gray-900 mt-0.5">{{ $parte['nome'] }}</p>
                                            <p class="text-[11px] text-gray-500 font-mono">{{ $parte['cnpj_fmt'] }}</p>
                                            @if(!empty($parte['identificado_acervo']))
                                                <span class="inline-block mt-0.5 px-1.5 py-0.5 rounded text-[10px] font-semibold text-white" style="background-color: #0e7490;">Identificado no seu acervo</span>
                                            @endif
                                        </div>
                                        @if(!empty($parte['mascarado']))
                                            <p class="text-[11px] text-gray-500">CNPJ mascarado pela SEFAZ (consulta sem certificado) — para cadastrar como cliente, use o CNPJ completo em Cadastros → Clientes.</p>
                                        @else
                                            <button type="button"
                                                    data-classificar-lado="{{ $parte['lado'] }}"
                                                    class="self-start inline-flex items-center justify-center px-3 py-1.5 text-white rounded text-xs font-semibold"
                                                    style="background-color: #1f2937;">
                                                Este é meu cliente
                                            </button>
                                        @endif
                                    </div>
                                @endforeach
                            </div>
                            <div class="px-3 py-2 border-t border-gray-200 bg-gray-50 flex items-center justify-between gap-2">
                                <p id="classificar-partes-feedback" class="text-[11px] text-gray-500"></p>
                                <button type="button" id="classificar-partes-dispensar" class="text-[11px] text-gray-500 hover:text-gray-800 hover:underline whitespace-nowrap">Nenhum é meu cliente</button>
                            </div>
                        </div>
                    @endif

                </div>
            </div>
        @else
            <div class="bg-white rounded border border-gray-300 p-4 border-l-4 border-l-blue-500">
                <p class="text-[10px] font-semibold text-gray-400 uppercase tracking-wide">Aguardando persistência</p>
                <p class="mt-2 text-sm text-gray-700">O provedor finalizou a consulta, mas o resultado final ainda não apareceu no acervo/tabelas canônicas. Esta página continuará tentando carregar o retorno.</p>
            </div>
        @endif
    </div>
</div>

<x-download-overlay id="download-overlay-busca-avulsa" texto="Gerando arquivo…" />

<script src="{{ asset('js/clearance-resultado.js') }}?v={{ @filemtime(public_path('js/clearance-resultado.js')) ?: time() }}" defer></script>
