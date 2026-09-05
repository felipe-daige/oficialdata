@php
    $notas = $notas ?? collect();
    $contadores = $contadores ?? ['bloqueante' => 0, 'atencao' => 0, 'info' => 0];
    $filtroNivel = $filtroNivel ?? '';
    $filtroCategoria = $filtroCategoria ?? '';
    $categorias = $categorias ?? [];
    $catalogoDocumentos = $catalogoDocumentos ?? [];

    $cards = [
        'bloqueante' => ['label' => 'Bloqueantes', 'hex' => '#dc2626', 'valor' => $contadores['bloqueante'] ?? 0],
        'atencao' => ['label' => 'Atenção', 'hex' => '#b45309', 'valor' => $contadores['atencao'] ?? 0],
        'info' => ['label' => 'Informativos', 'hex' => '#374151', 'valor' => $contadores['info'] ?? 0],
    ];

    $classificacaoHex = [
        'conforme' => '#047857',
        'atencao' => '#b45309',
        'irregular' => '#b45309',
        'critico' => '#dc2626',
    ];
@endphp

<div class="min-h-screen bg-gray-100" id="validacao-alertas-container">
    <div class="w-full px-4 sm:px-6 lg:px-8 py-4 sm:py-8">
        <x-clearance.certificado-banner />

        <div class="mb-4 sm:mb-8">
            <a href="/app/clearance/dashboard" data-link class="inline-flex items-center gap-2 text-xs text-gray-600 hover:text-gray-900 hover:underline mb-3">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"></path>
                </svg>
                Voltar para validação
            </a>
            <h1 class="text-lg sm:text-xl font-bold text-gray-900 uppercase tracking-wide">Alertas de Validação</h1>
            <p class="text-xs text-gray-500 mt-1">Notas fiscais validadas com ocorrências classificadas por severidade e categoria.</p>
        </div>

        {{-- Risco de fornecedores: Consultas × Clearance (resumo; detalhe em /app/bi/cruzamentos) --}}
        @if(!empty($cruzamentos) && (($cruzamentos['irregulares_qtd'] ?? 0) + ($cruzamentos['canceladas_qtd'] ?? 0)) > 0)
            <a href="/app/bi/cruzamentos" data-link class="block bg-white rounded border border-gray-300 border-l-4 mb-6 p-4 hover:border-gray-400 transition-colors" style="border-left-color: var(--ui-tint-red-text)">
                <div class="flex items-center justify-between mb-2">
                    <span class="text-[11px] font-semibold text-gray-500 uppercase tracking-widest">Risco de fornecedores — Consultas × Clearance</span>
                    <span class="text-[11px] text-blue-600">Ver detalhe →</span>
                </div>
                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <p class="text-lg font-bold text-gray-900">{{ number_format($cruzamentos['irregulares_qtd'], 0, ',', '.') }}</p>
                        <p class="text-[11px] text-gray-500">Fornecedores irregulares com compras (R$&nbsp;{{ number_format($cruzamentos['irregulares_valor'], 2, ',', '.') }})</p>
                    </div>
                    <div>
                        <p class="text-lg font-bold text-gray-900">{{ number_format($cruzamentos['canceladas_qtd'], 0, ',', '.') }}</p>
                        <p class="text-[11px] text-gray-500">Notas canceladas na SEFAZ</p>
                    </div>
                </div>
            </a>
        @endif

        {{-- Catálogo × Documentos (XML): divergência NCM / sem-catálogo / não declaradas --}}
        @if(!empty($catalogoDocumentos) && ($catalogoDocumentos['temSinal'] ?? false))
            <a href="/app/bi/catalogo-itens" data-link class="block bg-white rounded border border-gray-300 border-l-4 mb-6 p-4 hover:border-gray-400 transition-colors" style="border-left-color: var(--ui-tint-amber-text)">
                <div class="flex items-center justify-between mb-2">
                    <span class="text-[11px] font-semibold text-gray-500 uppercase tracking-widest">Catálogo × Documentos (XML)</span>
                    <span class="text-[11px] text-blue-600">Ver detalhe →</span>
                </div>
                <div class="grid grid-cols-3 gap-4">
                    <div>
                        <p class="text-lg font-bold text-gray-900">{{ number_format($catalogoDocumentos['ncm_revisar_qtd'], 0, ',', '.') }}</p>
                        <p class="text-[11px] text-gray-500">Itens com NCM a revisar (documento × cadastro)</p>
                    </div>
                    <div>
                        <p class="text-lg font-bold text-gray-900">{{ number_format($catalogoDocumentos['sem_catalogo_qtd'], 0, ',', '.') }}</p>
                        <p class="text-[11px] text-gray-500">Itens sem catálogo (0200)</p>
                    </div>
                    <div>
                        <p class="text-lg font-bold text-gray-900">{{ number_format($catalogoDocumentos['nao_declaradas_qtd'], 0, ',', '.') }}</p>
                        <p class="text-[11px] text-gray-500">Notas documentadas não declaradas</p>
                    </div>
                </div>
            </a>
        @endif

        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 mb-6">
            @foreach($cards as $nivel => $card)
                <a
                    href="/app/clearance/alertas{{ $nivel ? '?nivel=' . $nivel : '' }}"
                    data-link
                    class="bg-white rounded border {{ $filtroNivel === $nivel ? 'border-gray-500' : 'border-gray-300' }} overflow-hidden hover:border-gray-400 transition-colors"
                >
                    <div class="bg-gray-50 px-4 py-2 border-b border-gray-200 flex items-center justify-between">
                        <span class="text-[10px] font-semibold text-gray-500 uppercase tracking-widest">{{ $card['label'] }}</span>
                        <span class="whitespace-nowrap px-2 py-0.5 rounded text-[10px] font-bold uppercase tracking-wide text-white" style="background-color: {{ $card['hex'] }}">{{ number_format($card['valor'], 0, ',', '.') }}</span>
                    </div>
                    <div class="p-4">
                        <p class="text-lg font-bold text-gray-900">{{ number_format($card['valor'], 0, ',', '.') }}</p>
                        <p class="text-[11px] text-gray-500 mt-1">Ocorrências registradas neste nível.</p>
                    </div>
                </a>
            @endforeach
        </div>

        <div class="bg-white rounded border border-gray-300 overflow-hidden mb-6" data-mobile-filters>
            <div class="bg-gray-50 px-4 py-2 border-b border-gray-200">
                <span class="text-[10px] font-semibold text-gray-500 uppercase tracking-widest">Filtros</span>
            </div>
            <div class="p-4">
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 items-end">
                    <div>
                        <label class="block text-[10px] font-semibold text-gray-400 uppercase tracking-wide mb-1">Nível</label>
                        <select id="filtro-nivel" class="w-full border border-gray-300 rounded text-sm px-3 py-2 focus:ring-1 focus:ring-gray-400 focus:border-gray-400 bg-white">
                            <option value="">Todos</option>
                            <option value="bloqueante" {{ $filtroNivel === 'bloqueante' ? 'selected' : '' }}>Bloqueante</option>
                            <option value="atencao" {{ $filtroNivel === 'atencao' ? 'selected' : '' }}>Atenção</option>
                            <option value="info" {{ $filtroNivel === 'info' ? 'selected' : '' }}>Informativo</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-[10px] font-semibold text-gray-400 uppercase tracking-wide mb-1">Categoria</label>
                        <select id="filtro-categoria" class="w-full border border-gray-300 rounded text-sm px-3 py-2 focus:ring-1 focus:ring-gray-400 focus:border-gray-400 bg-white">
                            <option value="">Todas</option>
                            @foreach($categorias as $key => $categoria)
                                <option value="{{ $key }}" {{ $filtroCategoria === $key ? 'selected' : '' }}>{{ $categoria['nome'] }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="flex gap-2">
                        <a href="/app/clearance/alertas" data-link class="w-full sm:w-auto px-4 py-2 bg-white border border-gray-300 text-gray-600 hover:bg-gray-50 rounded text-sm font-medium text-center {{ ($filtroNivel || $filtroCategoria) ? '' : 'invisible' }}">
                            Limpar filtros
                        </a>
                    </div>
                </div>
            </div>
        </div>

        <div id="lista-clearance-alertas" data-spa-list class="bg-white rounded border border-gray-300 overflow-hidden">
            @if($notas->count() > 0)
                <div class="hidden md:block overflow-x-auto">
                    <table class="min-w-full">
                        <thead>
                            <tr class="border-b border-gray-300">
                                <th class="px-3 py-2.5 text-left text-[10px] font-semibold text-gray-400 uppercase tracking-wide bg-gray-50">Nota</th>
                                <th class="px-3 py-2.5 text-left text-[10px] font-semibold text-gray-400 uppercase tracking-wide bg-gray-50">Emitente</th>
                                <th class="px-3 py-2.5 text-center text-[10px] font-semibold text-gray-400 uppercase tracking-wide bg-gray-50">Score</th>
                                <th class="px-3 py-2.5 text-center text-[10px] font-semibold text-gray-400 uppercase tracking-wide bg-gray-50">Classificação</th>
                                <th class="px-3 py-2.5 text-center text-[10px] font-semibold text-gray-400 uppercase tracking-wide bg-gray-50">Alertas</th>
                                <th class="px-3 py-2.5 text-right text-[10px] font-semibold text-gray-400 uppercase tracking-wide bg-gray-50">Ação</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @foreach($notas as $nota)
                                @php
                                    $alertasBloqueantes = collect($nota->validacao_alertas)->where('nivel', 'bloqueante')->count();
                                    $alertasAtencao = collect($nota->validacao_alertas)->where('nivel', 'atencao')->count();
                                    $alertasInfo = collect($nota->validacao_alertas)->where('nivel', 'info')->count();
                                    $badgeHex = $classificacaoHex[strtolower((string) ($nota->validacao_classificacao ?? ''))] ?? '#374151';
                                @endphp
                                <tr class="hover:bg-gray-50/50 transition-colors">
                                    <td class="px-3 py-3">
                                        <div class="text-sm text-gray-900">NF {{ $nota->numero_documento }}</div>
                                        <div class="text-[11px] text-gray-500">{{ $nota->data_emissao?->format('d/m/Y') }}</div>
                                    </td>
                                    <td class="px-3 py-3">
                                        <div class="text-sm text-gray-700">{{ $nota->emitente->razao_social ?? $nota->emit_razao_social ?? '-' }}</div>
                                        <div class="text-[11px] font-mono text-gray-400">{{ $nota->emit_documento_formatado }}</div>
                                    </td>
                                    <td class="px-3 py-3 text-center">
                                        <span class="text-sm font-semibold text-gray-900 font-mono">{{ $nota->validacao_score ?? '-' }}</span>
                                    </td>
                                    <td class="px-3 py-3 text-center">
                                        <span class="whitespace-nowrap px-2 py-0.5 rounded text-[10px] font-bold uppercase tracking-wide text-white" style="background-color: {{ $badgeHex }}">
                                            {{ strtoupper($nota->validacao_classificacao_label ?? 'N/A') }}
                                        </span>
                                    </td>
                                    <td class="px-3 py-3 text-center">
                                        <div class="flex items-center justify-center gap-2">
                                            @if($alertasBloqueantes > 0)
                                                <span class="whitespace-nowrap px-2 py-0.5 rounded text-[10px] font-bold uppercase tracking-wide text-white" style="background-color: #dc2626">{{ $alertasBloqueantes }}</span>
                                            @endif
                                            @if($alertasAtencao > 0)
                                                <span class="whitespace-nowrap px-2 py-0.5 rounded text-[10px] font-bold uppercase tracking-wide text-white" style="background-color: #b45309">{{ $alertasAtencao }}</span>
                                            @endif
                                            @if($alertasInfo > 0)
                                                <span class="whitespace-nowrap px-2 py-0.5 rounded text-[10px] font-bold uppercase tracking-wide text-white" style="background-color: #374151">{{ $alertasInfo }}</span>
                                            @endif
                                        </div>
                                    </td>
                                    <td class="px-3 py-3 text-right">
                                        <a href="/app/clearance/nota/{{ $nota->id }}" data-link class="text-xs text-gray-600 hover:text-gray-900 hover:underline">
                                            Ver detalhes
                                        </a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <div class="md:hidden divide-y divide-gray-100">
                    @foreach($notas as $nota)
                        @php
                            $alertasBloqueantes = collect($nota->validacao_alertas)->where('nivel', 'bloqueante')->count();
                            $alertasAtencao = collect($nota->validacao_alertas)->where('nivel', 'atencao')->count();
                            $alertasInfo = collect($nota->validacao_alertas)->where('nivel', 'info')->count();
                            $badgeHex = $classificacaoHex[strtolower((string) ($nota->validacao_classificacao ?? ''))] ?? '#374151';
                        @endphp
                        <div class="px-4 py-3">
                            <div class="flex items-start justify-between gap-3">
                                <div class="min-w-0">
                                    <p class="text-sm text-gray-900">NF {{ $nota->numero_documento }}</p>
                                    <p class="text-[10px] text-gray-400 uppercase mt-1">Emitente</p>
                                    <p class="text-sm text-gray-700">{{ $nota->emitente->razao_social ?? $nota->emit_razao_social ?? '-' }}</p>
                                    <p class="text-[11px] font-mono text-gray-400 mt-1">{{ $nota->emit_documento_formatado }}</p>
                                </div>
                                <span class="whitespace-nowrap px-2 py-0.5 rounded text-[10px] font-bold uppercase tracking-wide text-white shrink-0" style="background-color: {{ $badgeHex }}">
                                    {{ strtoupper($nota->validacao_classificacao_label ?? 'N/A') }}
                                </span>
                            </div>
                            <div class="flex items-center justify-between gap-3 mt-3">
                                <span class="text-sm text-gray-700">Score: <span class="font-mono text-gray-900">{{ $nota->validacao_score ?? '-' }}</span></span>
                                <div class="flex gap-2">
                                    @if($alertasBloqueantes > 0)
                                        <span class="whitespace-nowrap px-2 py-0.5 rounded text-[10px] font-bold uppercase tracking-wide text-white" style="background-color: #dc2626">{{ $alertasBloqueantes }}</span>
                                    @endif
                                    @if($alertasAtencao > 0)
                                        <span class="whitespace-nowrap px-2 py-0.5 rounded text-[10px] font-bold uppercase tracking-wide text-white" style="background-color: #b45309">{{ $alertasAtencao }}</span>
                                    @endif
                                    @if($alertasInfo > 0)
                                        <span class="whitespace-nowrap px-2 py-0.5 rounded text-[10px] font-bold uppercase tracking-wide text-white" style="background-color: #374151">{{ $alertasInfo }}</span>
                                    @endif
                                </div>
                            </div>
                            <a href="/app/clearance/nota/{{ $nota->id }}" data-link class="mt-3 inline-flex text-xs text-gray-600 hover:text-gray-900 hover:underline">
                                Ver detalhes
                            </a>
                        </div>
                    @endforeach
                </div>

                @if($notas->hasPages())
                    <div class="border-t border-gray-300 px-4 py-3">
                        {{ $notas->withQueryString()->links() }}
                    </div>
                @endif
            @else
                <div class="px-4 py-10 text-center">
                    <p class="text-sm text-gray-700">Nenhum alerta encontrado.</p>
                    <p class="text-[11px] text-gray-500 mt-1">
                        @if($filtroNivel || $filtroCategoria)
                            Nenhuma nota corresponde aos filtros aplicados.
                        @else
                            Todas as notas validadas estão sem ocorrências visíveis.
                        @endif
                    </p>
                </div>
            @endif
        </div>
    </div>
</div>

<script src="{{ asset('js/clearance.js') }}"></script>
