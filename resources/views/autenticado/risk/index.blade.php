{{-- Score Fiscal - Dashboard (DANFE Modernizado) --}}
@php
    $classBadge = [
        'baixo' => ['label' => 'BAIXO', 'hex' => '#047857'],
        'medio' => ['label' => 'MÉDIO', 'hex' => '#b45309'],
        'alto' => ['label' => 'ALTO', 'hex' => '#dc2626'],
        'critico' => ['label' => 'CRÍTICO', 'hex' => '#b91c1c'],
        'inconclusivo' => ['label' => 'INCONCLUSIVO', 'hex' => '#9ca3af'],
    ];
    $fmtCnpj = function($doc) {
        $d = preg_replace('/\D/', '', (string) $doc);
        if (strlen($d) === 14) return preg_replace('/^(\d{2})(\d{3})(\d{3})(\d{4})(\d{2})$/', '$1.$2.$3/$4-$5', $d);
        if (strlen($d) === 11) return preg_replace('/^(\d{3})(\d{3})(\d{3})(\d{2})$/', '$1.$2.$3-$4', $d);
        return $d;
    };
    $tipoBadge = function($tipo) {
        return $tipo === 'cliente'
            ? ['label' => 'Cliente', 'hex' => '#4338ca']
            : ['label' => 'Participante', 'hex' => '#374151'];
    };
    // Papel comercial do participante: entrada = Fornecedor (vende pra nós),
    // saida = Comprador (compra de nós), os dois = Ambos.
    $papeisParticipante = $papeisParticipante ?? [];
    $papelBadge = function($entry) {
        if (empty($entry)) return null;
        $e = !empty($entry['entrada']); $s = !empty($entry['saida']);
        if ($e && $s) return ['label' => 'Ambos', 'hex' => '#475569'];
        if ($e) return ['label' => 'Fornecedor', 'hex' => '#0369a1'];
        if ($s) return ['label' => 'Comprador', 'hex' => '#7c3aed'];
        return null;
    };
    // Crédito IBS/CBS (Reforma): score_credito_reforma 0=gera cheio, 100=não gera, 1-99=parcial, null=sem regime.
    $creditoBadge = function($sc) {
        if ($sc === null) return ['label' => '—', 'hex' => '#9ca3af'];
        if ($sc <= 0) return ['label' => 'Gera', 'hex' => '#047857'];
        if ($sc >= 100) return ['label' => 'Não gera', 'hex' => '#b91c1c'];
        return ['label' => 'Parcial', 'hex' => '#b45309'];
    };
@endphp
<div class="min-h-screen bg-gray-100" id="risk-container">
    {{-- Largura TOTAL do shell: com a sidebar retrátil, o espaço que ela devolve ao recolher
         tem que virar conteúdo, não margem morta. O respiro fica no padding. --}}
    <div class="w-full px-4 sm:px-6 lg:px-8 py-4 sm:py-8">

        {{-- Header --}}
        <div class="mb-4 flex items-start justify-between gap-3">
            <div>
                <h1 class="text-lg sm:text-xl font-bold text-gray-900 uppercase tracking-wide">Score de Risco</h1>
                <p class="text-xs text-gray-500 mt-1">Regularidade fiscal para CNPJs e contexto separado de risco de crédito para CPFs.</p>
            </div>
            <x-export-menu id="modal-exportar-score" titulo="Exportar Score Fiscal"
                           descricao="O arquivo inclui todo o recorte filtrado, sem a paginação da tela."
                           overlay="download-overlay-score">
                <x-export-grupo label="Documento" />
                <x-export-option format="pdf" modal-id="modal-exportar-score" overlay="download-overlay-score"
                    path="/app/score-fiscal/exportar-pdf" senha
                    :extras="['filtro-classificacao' => 'classificacao', 'busca-participante' => 'busca', 'filtro-status-score' => 'status', 'filtro-tipo-score' => 'tipo', 'filtro-credito-score' => 'credito', 'score-min' => 'score_min', 'score-max' => 'score_max']"
                    descricao="Resumo e CNPJs avaliados/não consultados em papel A4 retrato." />
                <x-export-grupo label="Planilhas" />
                <x-export-option format="xlsx" modal-id="modal-exportar-score" overlay="download-overlay-score"
                    path="/app/score-fiscal/exportar-xlsx"
                    :extras="['filtro-classificacao' => 'classificacao', 'busca-participante' => 'busca', 'filtro-status-score' => 'status', 'filtro-tipo-score' => 'tipo', 'filtro-credito-score' => 'credito', 'score-min' => 'score_min', 'score-max' => 'score_max']"
                    descricao="Resumo em uma aba e dados completos em outra, sem corte de linhas." />
                <x-export-option format="csv" modal-id="modal-exportar-score" overlay="download-overlay-score"
                    path="/app/score-fiscal/exportar-csv"
                    :extras="['filtro-classificacao' => 'classificacao', 'busca-participante' => 'busca', 'filtro-status-score' => 'status', 'filtro-tipo-score' => 'tipo', 'filtro-credito-score' => 'credito', 'score-min' => 'score_min', 'score-max' => 'score_max']"
                    descricao="Tabela única com todos os campos e sem corte de linhas." />
            </x-export-menu>
        </div>
        <x-download-overlay id="download-overlay-score" texto="Gerando relatório…" />

        {{-- Como funciona --}}
        <details class="bg-white rounded border border-gray-300 border-l-4 mb-6 group" style="border-left-color: #2563eb;">
            <summary class="cursor-pointer px-4 py-3 flex items-center justify-between list-none hover:bg-gray-50">
                <div class="flex items-center gap-2">
                    <svg class="w-4 h-4 text-blue-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                    </svg>
                    <span class="text-sm font-semibold text-gray-900">Como funciona o Score Fiscal</span>
                </div>
                <span class="text-[11px] font-semibold text-gray-500 group-open:hidden">Abrir</span>
                <span class="text-[11px] font-semibold text-gray-500 hidden group-open:inline">Fechar</span>
            </summary>
            <div class="border-t border-gray-200 px-4 py-4 space-y-4">
                <p class="text-xs text-gray-600 leading-relaxed">
                    O Score é uma nota de <strong>0 (ótimo)</strong> a <strong>100 (pior)</strong>, calculada
                    automaticamente ao final de cada <a href="/app/consultas" data-link class="text-blue-600 hover:underline">Consulta de CNPJ</a>.
                    Quanto menor, mais regular o CNPJ. Vale para participantes (contrapartes) e clientes (suas empresas).
                </p>

                <div>
                    <p class="text-[11px] font-semibold text-gray-500 uppercase tracking-wide mb-2">Faixas de classificação</p>
                    <div class="flex flex-wrap gap-3 text-xs">
                        <span class="inline-flex items-center gap-1.5"><span class="w-3 h-3 rounded" style="background-color: #047857"></span><span class="text-gray-600">0–20 Baixo</span></span>
                        <span class="inline-flex items-center gap-1.5"><span class="w-3 h-3 rounded" style="background-color: #b45309"></span><span class="text-gray-600">21–50 Médio</span></span>
                        <span class="inline-flex items-center gap-1.5"><span class="w-3 h-3 rounded" style="background-color: #dc2626"></span><span class="text-gray-600">51–80 Alto</span></span>
                        <span class="inline-flex items-center gap-1.5"><span class="w-3 h-3 rounded" style="background-color: #b91c1c"></span><span class="text-gray-600">81–100 Crítico</span></span>
                        <span class="inline-flex items-center gap-1.5"><span class="w-3 h-3 rounded" style="background-color: #9ca3af"></span><span class="text-gray-600">Risco Não Conclusivo (cobertura insuficiente)</span></span>
                    </div>
                </div>

                <div>
                    <p class="text-[11px] font-semibold text-gray-500 uppercase tracking-wide mb-2">O que entra na nota e o peso de cada fonte</p>
                    @php
                        $pesosScore = app(\App\Services\RiskScoreService::class)->getPesos();
                        $labelsScore = [
                            'cadastral' => 'Situação cadastral (Receita)',
                            'cnd_federal' => 'CND Federal (Receita/PGFN)',
                            'cnd_estadual' => 'CND Estadual (SEFAZ)',
                            'fgts' => 'FGTS — CRF (Caixa)',
                            'trabalhista' => 'CNDT (débitos trabalhistas)',
                        ];
                    @endphp
                    <table class="w-full text-xs">
                        <tbody>
                            @foreach($pesosScore as $cat => $peso)
                                <tr class="border-b border-gray-100">
                                    <td class="py-1.5 text-gray-600">{{ $labelsScore[$cat] ?? $cat }}</td>
                                    <td class="py-1.5 text-right font-mono font-semibold text-gray-800">{{ round($peso * 100) }}%</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                    <p class="text-[11px] text-gray-500 leading-relaxed mt-2">
                        A nota é a <strong>média ponderada só das fontes efetivamente consultadas</strong>: os pesos acima são
                        <strong>renormalizados</strong> sobre o que foi consultado — o que não foi checado (ou veio indeterminado)
                        sai do cálculo. Cada fonte pontua 0 (regular) a 100 (irregular).
                    </p>
                </div>

                <div class="rounded border px-3 py-2" style="border-color:var(--ui-tint-red-border);background-color:var(--ui-tint-red-bg);">
                    <p class="text-[11px] leading-relaxed" style="color:var(--ui-tint-red-text);">
                        <strong>Piso por certidão positiva:</strong> uma certidão <strong>Positiva</strong> (débito exigível) força uma
                        <strong>classificação mínima</strong>, mesmo que a média ponderada dê baixa — um débito conhecido não é "baixo risco".
                        CND <strong>Federal ou Estadual</strong> positiva → no mínimo <strong>Alto</strong>; <strong>FGTS ou CNDT</strong> positiva →
                        no mínimo <strong>Médio</strong>; situação <strong>Inapta/Baixada/Nula</strong> → <strong>Crítico</strong>. Por isso um CNPJ pode
                        aparecer como "Alto Risco" com nota numérica baixa: a certidão positiva domina a classificação (o número segue visível para ordenar).
                    </p>
                </div>

                <div class="rounded border border-amber-200 bg-amber-50 px-3 py-2">
                    <p class="text-[11px] text-amber-800 leading-relaxed">
                        <strong>Cobertura mínima — por que aparece "Risco Não Conclusivo":</strong> o score só é conclusivo
                        quando a <strong>CND Federal</strong> + pelo menos <strong>2 certidões</strong> de regularidade
                        (federal/estadual/FGTS/CNDT) foram consultadas. Uma consulta só cadastral (ex.: Gratuito) confirma
                        que a empresa está ativa, mas <strong>não mede regularidade fiscal</strong> — então aparece como
                        <strong>Risco Não Conclusivo</strong> (cinza), e <strong>não "Baixo"</strong>, pra evitar falso conforto.
                        Para um score real, use um plano que consulta as certidões (Licitação, Compliance ou Due Diligence).
                    </p>
                </div>

            </div>
        </details>

        <div class="bg-white rounded border border-gray-300 border-l-4 p-4 mb-6" style="border-left-color: var(--ui-text-muted);">
            <p class="text-[11px] font-semibold text-gray-700 uppercase tracking-wide">Pessoa física (CPF)</p>
            <p class="mt-1 text-xs text-gray-600 leading-relaxed">Notas fiscais comprovam relacionamento e volume comercial, mas não revelam pagamento, atraso, renda ou restrições. Por isso CPF aparece como <strong>risco de crédito não avaliado</strong> até existir uma fonte própria — nunca como risco médio por padrão.</p>
        </div>

        {{-- Como funciona: Crédito IBS/CBS na Reforma Tributária --}}
        <details class="bg-white rounded border border-gray-300 border-l-4 mb-6 group" style="border-left-color: var(--ui-tint-green-text);">
            <summary class="cursor-pointer px-4 py-3 flex items-center justify-between list-none hover:bg-gray-50">
                <div class="flex items-center gap-2">
                    <svg class="w-4 h-4 text-emerald-700" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 7h6m-6 4h6m-6 4h4M5 3h14a2 2 0 012 2v14a2 2 0 01-2 2H5a2 2 0 01-2-2V5a2 2 0 012-2z"/>
                    </svg>
                    <span class="text-sm font-semibold text-gray-900">Crédito IBS/CBS na Reforma Tributária — como funciona e base legal</span>
                </div>
                <span class="text-[11px] font-semibold text-gray-500 group-open:hidden">Abrir</span>
                <span class="text-[11px] font-semibold text-gray-500 hidden group-open:inline">Fechar</span>
            </summary>
            <div class="border-t border-gray-200 px-4 py-4 space-y-4">
                <p class="text-xs text-gray-600 leading-relaxed">
                    Além do risco de regularidade, estimamos se cada <strong>fornecedor</strong> vai
                    <strong>gerar crédito de IBS/CBS</strong> para você sob a Reforma Tributária — e quanto crédito você pode
                    <strong>perder</strong> comprando dele. É uma <strong>previsão</strong>, não garantia.
                </p>

                <div>
                    <p class="text-[11px] font-semibold text-gray-500 uppercase tracking-wide mb-2">A regra (por regime do fornecedor)</p>
                    <ul class="text-xs text-gray-600 leading-relaxed list-disc pl-4 space-y-1">
                        <li><strong>Regime Normal</strong> (Lucro Real/Presumido): gera crédito <strong>integral</strong>.</li>
                        <li><strong>Simples Nacional</strong>: crédito <strong>reduzido</strong>, salvo se optar pelo regime regular/híbrido (aí gera integral).</li>
                        <li><strong>MEI</strong>: <strong>não gera</strong> crédito ao adquirente.</li>
                    </ul>
                </div>

                <div>
                    <p class="text-[11px] font-semibold text-gray-500 uppercase tracking-wide mb-2">Semáforo do crédito</p>
                    <div class="flex flex-wrap gap-3 text-xs">
                        <span class="inline-flex items-center gap-1.5"><span class="w-3 h-3 rounded" style="background-color: #047857"></span><span class="text-gray-600">Gera crédito integral</span></span>
                        <span class="inline-flex items-center gap-1.5"><span class="w-3 h-3 rounded" style="background-color: #b45309"></span><span class="text-gray-600">Parcial (Simples)</span></span>
                        <span class="inline-flex items-center gap-1.5"><span class="w-3 h-3 rounded" style="background-color: #b91c1c"></span><span class="text-gray-600">Não gera (MEI)</span></span>
                        <span class="inline-flex items-center gap-1.5"><span class="w-3 h-3 rounded" style="background-color: #9ca3af"></span><span class="text-gray-600">Regime não identificado</span></span>
                    </div>
                </div>

                <div>
                    <p class="text-[11px] font-semibold text-gray-500 uppercase tracking-wide mb-2">Como o valor em risco é calculado</p>
                    <p class="text-xs text-gray-600 leading-relaxed">
                        <span class="font-mono">crédito em risco = volume de entradas (EFD) × alíquota de referência × (1 − fator do regime)</span>.
                        O valor por fornecedor aparece na tela de <strong>detalhe</strong> de cada CNPJ.
                    </p>
                </div>

                <div>
                    <p class="text-[11px] font-semibold text-gray-500 uppercase tracking-wide mb-2">Base legal</p>
                    <p class="text-xs text-gray-600 leading-relaxed">
                        EC 132/2023; <strong>LC 214/2025</strong> — crédito do adquirente condicionado à <strong>extinção do
                        débito</strong> (arts. 27 e 47), com dispensa fora do split payment/recolhimento pelo adquirente (art. 48);
                        Simples em regime unificado (crédito reduzido) × híbrido (integral); <strong>LC 225/2026</strong> (devedor
                        contumaz → recolhimento incerto). O <em>split payment</em> (2027+) é que confirmará o recolhimento.
                    </p>
                </div>

                <div>
                    <p class="text-[11px] font-semibold text-gray-500 uppercase tracking-wide mb-2">Alíquota total IBS+CBS por ano (estimativa)</p>
                    @php $fasesReforma = config('reforma.aliquotas_por_fase', []); $plenoReforma = (float) config('reforma.aliquota_referencia'); @endphp
                    <div class="flex flex-wrap gap-2 text-[11px]">
                        @foreach($fasesReforma as $anoFase => $aliqFase)
                            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded bg-gray-100 text-gray-600"><strong>{{ $anoFase }}</strong> {{ number_format($aliqFase * 100, 1, ',', '.') }}%</span>
                        @endforeach
                        <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded bg-emerald-50 text-emerald-800"><strong>2033+</strong> {{ number_format($plenoReforma * 100, 1, ',', '.') }}% (pleno)</span>
                    </div>
                    <p class="mt-1 text-[11px] text-gray-400">2026 é fase de teste; CBS plena em 2027; IBS rampa 2029–2032; estado pleno em 2033. Alíquotas fixadas anualmente por Resolução do Senado (cálculo do TCU). O valor em risco no detalhe usa o <strong>estado pleno</strong> (impacto total).</p>
                </div>

                <div class="rounded border border-amber-200 bg-amber-50 px-3 py-2">
                    <p class="text-[11px] text-amber-800 leading-relaxed">
                        <strong>Premissas (não são lei):</strong> alíquota de referência do IVA pleno ≈ <strong>28,5%</strong>
                        (faixa oficial 26,5%–28%) e fator do Simples sem opção ≈ <strong>30%</strong> são parâmetros, revisáveis
                        com a regulamentação. É previsão de risco — <strong>não confirma recolhimento</strong> nem substitui a apuração fiscal.
                    </p>
                </div>
            </div>
        </details>

        {{-- KPIs --}}
        <div class="bg-white rounded border border-gray-300 overflow-hidden mb-6">
            <div class="bg-gray-50 px-4 py-2 border-b border-gray-200">
                <span class="text-[10px] font-semibold text-gray-500 uppercase tracking-widest">Resumo</span>
            </div>
            <div class="grid grid-cols-2 lg:grid-cols-5 divide-x divide-y lg:divide-y-0 divide-gray-200">
                <div class="p-4 sm:p-6 col-span-2 lg:col-span-1">
                    <p class="text-[10px] font-semibold text-gray-400 uppercase tracking-wide mb-1">Avaliados</p>
                    <p class="text-lg font-bold text-gray-900 font-mono">{{ $estatisticas['total_avaliados'] ?? 0 }}</p>
                </div>
                <div class="p-4 sm:p-6">
                    <p class="text-[10px] font-semibold text-gray-400 uppercase tracking-wide mb-1">Baixo Risco</p>
                    <p class="text-lg font-bold text-gray-900 font-mono">{{ $estatisticas['baixo_risco'] ?? 0 }}</p>
                    <span class="whitespace-nowrap inline-block mt-1 px-2 py-0.5 rounded text-[10px] font-bold uppercase tracking-wide text-white" style="background-color: #047857">BAIXO</span>
                </div>
                <div class="p-4 sm:p-6">
                    <p class="text-[10px] font-semibold text-gray-400 uppercase tracking-wide mb-1">Médio Risco</p>
                    <p class="text-lg font-bold text-gray-900 font-mono">{{ $estatisticas['medio_risco'] ?? 0 }}</p>
                    <span class="whitespace-nowrap inline-block mt-1 px-2 py-0.5 rounded text-[10px] font-bold uppercase tracking-wide text-white" style="background-color: #b45309">MÉDIO</span>
                </div>
                <div class="p-4 sm:p-6">
                    <p class="text-[10px] font-semibold text-gray-400 uppercase tracking-wide mb-1">Alto Risco</p>
                    <p class="text-lg font-bold text-gray-900 font-mono">{{ $estatisticas['alto_risco'] ?? 0 }}</p>
                    <span class="whitespace-nowrap inline-block mt-1 px-2 py-0.5 rounded text-[10px] font-bold uppercase tracking-wide text-white" style="background-color: #dc2626">ALTO</span>
                </div>
                <div class="p-4 sm:p-6">
                    <p class="text-[10px] font-semibold text-gray-400 uppercase tracking-wide mb-1">Crítico</p>
                    <p class="text-lg font-bold text-gray-900 font-mono">{{ $estatisticas['critico'] ?? 0 }}</p>
                    <span class="whitespace-nowrap inline-block mt-1 px-2 py-0.5 rounded text-[10px] font-bold uppercase tracking-wide text-white" style="background-color: #b91c1c">CRÍTICO</span>
                </div>
            </div>
        </div>

        @if(($emRiscoCritico ?? collect())->count() > 0)
        {{-- Alerta de Risco Crítico --}}
        <div class="bg-white rounded border border-gray-300 border-l-4 border-l-red-500 p-4 mb-6">
            <div class="flex items-start gap-3">
                <svg class="w-5 h-5 text-gray-500 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"></path>
                </svg>
                <div>
                    <h4 class="text-sm font-semibold text-gray-900 uppercase tracking-wide">CNPJs em Risco Crítico</h4>
                    <ul class="mt-2 space-y-1">
                        @foreach($emRiscoCritico as $scoreItem)
                            @php
                                $motivoPrincipal = $scoreItem->motivo_principal_risco;
                                $motivosRisco = $scoreItem->motivos_risco;
                                $outrosMotivos = max(0, count($motivosRisco) - 1);
                                $motivoTexto = $motivoPrincipal
                                    ? $motivoPrincipal.($outrosMotivos > 0 ? ' + '.$outrosMotivos.' '.($outrosMotivos === 1 ? 'outro sinal' : 'outros sinais') : '')
                                    : 'Score na faixa crítica';
                            @endphp
                            <li class="text-sm text-gray-700">
                                @if($scoreItem->participante_id)
                                    <a href="/app/score-fiscal/participante/{{ $scoreItem->participante_id }}" data-link class="text-gray-900 hover:text-gray-600 hover:underline">
                                        {{ $scoreItem->alvo_nome }} <span class="font-mono text-[11px] text-gray-500">({{ $scoreItem->alvo_documento }})</span> — Score: <span class="font-bold" style="color: var(--ui-tint-red-text)">{{ $scoreItem->score_total }}</span> <span class="text-gray-500">· Motivo:</span> <span class="font-medium text-gray-800" title="{{ implode(' · ', $motivosRisco) }}">{{ $motivoTexto }}</span>
                                    </a>
                                @else
                                    {{ $scoreItem->alvo_nome }} <span class="font-mono text-[11px] text-gray-500">({{ $scoreItem->alvo_documento }})</span> — Score: <span class="font-bold" style="color: var(--ui-tint-red-text)">{{ $scoreItem->score_total }}</span> <span class="text-gray-500">· Motivo:</span> <span class="font-medium text-gray-800" title="{{ implode(' · ', $motivosRisco) }}">{{ $motivoTexto }}</span>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                </div>
            </div>
        </div>
        @endif

        {{-- Filtros — mesmo contrato das demais telas: card `data-mobile-filters` (o
             mobile-filters.js colapsa em botão "Filtros" no mobile) + gaveta de avançados. --}}
        @php
            $temAvancadoScore = ($filtroStatus ?? 'todos') !== 'todos'
                || ($filtroTipo ?? 'todos') !== 'todos'
                || ($filtroClassificacao ?? 'todos') !== 'todos'
                || ($filtroCredito ?? 'todos') !== 'todos'
                || ($filtroScoreMin ?? null) !== null
                || ($filtroScoreMax ?? null) !== null;
        @endphp
        <div class="bg-white rounded border border-gray-300 overflow-hidden mb-6" data-mobile-filters>
            <div class="bg-gray-50 px-4 py-2 border-b border-gray-200">
                <span class="text-[10px] font-semibold text-gray-500 uppercase tracking-widest">Filtros</span>
            </div>
            <div class="p-3 sm:p-4 space-y-3">
                {{-- Filtros primários (sempre visíveis) --}}
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 items-end gap-3">
                    <div class="lg:col-span-2">
                        <label class="block text-[10px] font-semibold text-gray-500 uppercase tracking-wide leading-4">Buscar</label>
                        <div class="relative mt-1">
                            <svg class="w-4 h-4 text-gray-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none z-10" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                            <input type="text" id="busca-participante" placeholder="CNPJ ou razão social..." value="{{ $filtroBusca ?? '' }}" class="w-full border border-gray-300 rounded pl-9 pr-2 py-1.5 text-sm focus:ring-1 focus:ring-gray-400 focus:border-gray-400">
                        </div>
                    </div>
                    <div>
                        <label class="block text-[10px] font-semibold text-gray-500 uppercase tracking-wide leading-4">Cliente</label>
                        <select id="filtro-cliente" class="mt-1 w-full border border-gray-300 rounded px-2 py-1.5 text-sm focus:ring-1 focus:ring-gray-400 focus:border-gray-400">
                            @foreach(($clientes ?? collect()) as $cli)
                                <option value="{{ $cli->id }}" {{ (! ($verTodosCnpjs ?? false) && (int)($clienteSelecionadoId ?? 0) === (int)$cli->id) ? 'selected' : '' }}>
                                    {{ $cli->is_empresa_propria ? '★ '.$cli->nome.' (Minha Empresa)' : $cli->nome }}
                                </option>
                            @endforeach
                            <option value="todos" {{ ($verTodosCnpjs ?? false) ? 'selected' : '' }}>Todos os CNPJs</option>
                        </select>
                    </div>
                </div>

                {{-- Filtros avançados (gaveta) — abre sozinha quando algum está ativo. --}}
                <details class="border-t border-gray-200 pt-3 group" {{ $temAvancadoScore ? 'open' : '' }}>
                    <summary class="cursor-pointer select-none inline-flex items-center gap-1.5 text-[10px] font-semibold text-gray-500 uppercase tracking-wide hover:text-gray-700">
                        <svg class="w-3.5 h-3.5 transition-transform group-open:rotate-90" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/></svg>
                        Filtros avançados
                        @if($temAvancadoScore)<span class="normal-case text-[9px] font-bold text-gray-600 bg-gray-200 rounded px-1.5 py-0.5 tracking-normal">ativos</span>@endif
                    </summary>
                    <div class="mt-3 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3">
                        <div>
                            <label class="block text-[10px] font-semibold text-gray-500 uppercase tracking-wide leading-4">Lista</label>
                            <select id="filtro-status-score" class="mt-1 w-full border border-gray-300 rounded px-2 py-1.5 text-sm focus:ring-1 focus:ring-gray-400 focus:border-gray-400">
                                <option value="todos" {{ ($filtroStatus ?? 'todos') === 'todos' ? 'selected' : '' }}>Todos</option>
                                <option value="consultados" {{ ($filtroStatus ?? '') === 'consultados' ? 'selected' : '' }}>Consultados</option>
                                <option value="nao_consultados" {{ ($filtroStatus ?? '') === 'nao_consultados' ? 'selected' : '' }}>Não consultados</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-[10px] font-semibold text-gray-500 uppercase tracking-wide leading-4">Tipo</label>
                            <select id="filtro-tipo-score" class="mt-1 w-full border border-gray-300 rounded px-2 py-1.5 text-sm focus:ring-1 focus:ring-gray-400 focus:border-gray-400">
                                <option value="todos" {{ ($filtroTipo ?? 'todos') === 'todos' ? 'selected' : '' }}>Todos</option>
                                <option value="cliente" {{ ($filtroTipo ?? '') === 'cliente' ? 'selected' : '' }}>Clientes</option>
                                <option value="participante" {{ ($filtroTipo ?? '') === 'participante' ? 'selected' : '' }}>Participantes</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-[10px] font-semibold text-gray-500 uppercase tracking-wide leading-4">Classificação</label>
                            <select id="filtro-classificacao" class="mt-1 w-full border border-gray-300 rounded px-2 py-1.5 text-sm focus:ring-1 focus:ring-gray-400 focus:border-gray-400">
                                <option value="todos" {{ ($filtroClassificacao ?? 'todos') === 'todos' ? 'selected' : '' }}>Todas</option>
                                <option value="baixo" {{ ($filtroClassificacao ?? '') === 'baixo' ? 'selected' : '' }}>Baixo</option>
                                <option value="medio" {{ ($filtroClassificacao ?? '') === 'medio' ? 'selected' : '' }}>Médio</option>
                                <option value="alto" {{ ($filtroClassificacao ?? '') === 'alto' ? 'selected' : '' }}>Alto</option>
                                <option value="critico" {{ ($filtroClassificacao ?? '') === 'critico' ? 'selected' : '' }}>Crítico</option>
                                <option value="inconclusivo" {{ ($filtroClassificacao ?? '') === 'inconclusivo' ? 'selected' : '' }}>Inconclusivo</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-[10px] font-semibold text-gray-500 uppercase tracking-wide leading-4">Crédito IBS/CBS</label>
                            <select id="filtro-credito-score" class="mt-1 w-full border border-gray-300 rounded px-2 py-1.5 text-sm focus:ring-1 focus:ring-gray-400 focus:border-gray-400">
                                <option value="todos" {{ ($filtroCredito ?? 'todos') === 'todos' ? 'selected' : '' }}>Todos</option>
                                <option value="gera" {{ ($filtroCredito ?? '') === 'gera' ? 'selected' : '' }}>Gera</option>
                                <option value="parcial" {{ ($filtroCredito ?? '') === 'parcial' ? 'selected' : '' }}>Parcial</option>
                                <option value="nao_gera" {{ ($filtroCredito ?? '') === 'nao_gera' ? 'selected' : '' }}>Não gera</option>
                                <option value="indefinido" {{ ($filtroCredito ?? '') === 'indefinido' ? 'selected' : '' }}>Indefinido</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-[10px] font-semibold text-gray-500 uppercase tracking-wide leading-4">Score mín.</label>
                            <input type="number" id="score-min" min="0" max="100" inputmode="numeric" placeholder="0" value="{{ $filtroScoreMin ?? '' }}" class="mt-1 w-full border border-gray-300 rounded px-2 py-1.5 text-sm focus:ring-1 focus:ring-gray-400 focus:border-gray-400">
                        </div>
                        <div>
                            <label class="block text-[10px] font-semibold text-gray-500 uppercase tracking-wide leading-4">Score máx.</label>
                            <input type="number" id="score-max" min="0" max="100" inputmode="numeric" placeholder="100" value="{{ $filtroScoreMax ?? '' }}" class="mt-1 w-full border border-gray-300 rounded px-2 py-1.5 text-sm focus:ring-1 focus:ring-gray-400 focus:border-gray-400">
                        </div>
                    </div>
                    <p class="mt-2 text-[11px] text-gray-500">Score e crédito filtram apenas CNPJs já consultados.</p>
                </details>
            </div>
            <div class="mobile-filter-actions bg-gray-50 px-3 sm:px-4 py-2 border-t border-gray-200 grid grid-cols-2 md:flex gap-2">
                <button type="button" id="btn-filtrar-score" class="px-3 py-1.5 rounded text-[11px] font-bold uppercase tracking-wide text-white" style="background-color: #374151">Filtrar</button>
                <button type="button" id="btn-limpar-filtros-score" class="px-3 py-1.5 rounded text-[11px] font-bold uppercase tracking-wide border border-gray-300 bg-white text-gray-700">Limpar</button>
            </div>
        </div>
        {{-- CONSULTADOS — participantes que já têm score (ordenados por risco) --}}
        <div class="bg-white rounded border border-gray-300 overflow-hidden mb-6">
            <div class="bg-gray-50 px-4 py-2 border-b border-gray-200 flex items-center justify-between">
                <span class="text-[10px] font-semibold text-gray-500 uppercase tracking-widest">Consultados</span>
                <span class="text-[10px] font-semibold text-gray-400 bg-gray-200 px-2 py-0.5 rounded">{{ $consultados->total() ?? 0 }}</span>
            </div>

            @if(($consultados ?? collect())->count() > 0)
            <div class="hidden md:block overflow-x-auto">
                <table class="min-w-full">
                    <thead>
                        <tr class="border-b border-gray-300">
                            <th class="px-2 py-2.5 text-left text-[10px] font-semibold text-gray-400 uppercase tracking-wide bg-gray-50">CNPJ / Razão Social</th>
                            <th class="px-2 py-2.5 text-left text-[10px] font-semibold text-gray-400 uppercase tracking-wide bg-gray-50">Tipo</th>
                            <th class="px-2 py-2.5 text-center text-[10px] font-semibold text-gray-400 uppercase tracking-wide bg-gray-50">Score / Risco</th>
                            <th class="px-2 py-2.5 text-center text-[10px] font-semibold text-gray-400 uppercase tracking-wide bg-gray-50">Crédito IBS/CBS</th>
                            <th class="px-2 py-2.5 text-center text-[10px] font-semibold text-gray-400 uppercase tracking-wide bg-gray-50">Última Consulta</th>
                            <th class="px-2 py-2.5 text-right text-[10px] font-semibold text-gray-400 uppercase tracking-wide bg-gray-50">Ações</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @foreach($consultados as $sc)
                        @php
                            $tb = $tipoBadge($sc->alvo_tipo);
                            $b = $classBadge[$sc->classificacao] ?? ['label' => 'Não Avaliado', 'hex' => '#9ca3af'];
                            $detalheId = $sc->participante_id ?: $sc->cliente_id;
                            $detalheUrl = $sc->participante_id
                                ? "/app/score-fiscal/participante/{$sc->participante_id}/detalhe"
                                : "/app/score-fiscal/cliente/{$sc->cliente_id}/detalhe";
                            $detalheTargetDesktop = "detalhe-row-d-{$sc->alvo_tipo}-{$detalheId}";
                        @endphp
                        <tr class="hover:bg-gray-50/50 transition-colors">
                            <td class="px-2 py-3 max-w-0 w-full">
                                <div class="text-sm text-gray-900 font-medium truncate" title="{{ $sc->alvo_nome }}">{{ $sc->alvo_nome }}</div>
                                <div class="text-[11px] text-gray-500 font-mono truncate">{{ $sc->alvo_documento }}@if($sc->alvo_uf) · {{ $sc->alvo_uf }}@endif</div>
                            </td>
                            <td class="px-2 py-3">
                                <div class="flex flex-col items-start gap-1">
                                    <span class="whitespace-nowrap inline-flex items-center px-2 py-0.5 rounded text-[10px] font-bold uppercase tracking-wide text-white" style="background-color: {{ $tb['hex'] }}">{{ $tb['label'] }}</span>
                                    @if($sc->participante_id && ($pb = $papelBadge($papeisParticipante[$sc->participante_id] ?? null)))
                                        <span class="whitespace-nowrap inline-flex items-center px-2 py-0.5 rounded text-[10px] font-bold uppercase tracking-wide text-white" style="background-color: {{ $pb['hex'] }}">{{ $pb['label'] }}</span>
                                    @endif
                                </div>
                            </td>
                            <td class="px-2 py-3 whitespace-nowrap text-center">
                                @if($sc->score_total !== null)
                                    <span class="text-lg font-bold font-mono leading-none" style="color: {{ $b['hex'] }}">{{ $sc->score_total }}</span>
                                @else
                                    <span class="text-sm text-gray-400">—</span>
                                @endif
                                <div class="mt-1">
                                    @if(isset($classBadge[$sc->classificacao]))
                                        <span class="whitespace-nowrap inline-flex items-center px-2 py-0.5 rounded text-[10px] font-bold uppercase tracking-wide text-white" style="background-color: {{ $b['hex'] }}">
                                            {{ $b['label'] }}
                                        </span>
                                    @else
                                        <span class="whitespace-nowrap inline-flex items-center px-2 py-0.5 rounded text-[10px] font-bold uppercase tracking-wide text-white" style="background-color: #9ca3af">
                                            Não Avaliado
                                        </span>
                                    @endif
                                </div>
                            </td>
                            <td class="px-2 py-3 whitespace-nowrap text-center">
                                @php $cb = $creditoBadge($sc->score_credito_reforma); @endphp
                                <span class="whitespace-nowrap inline-flex items-center px-2 py-0.5 rounded text-[10px] font-bold uppercase tracking-wide text-white" style="background-color: {{ $cb['hex'] }}">{{ $cb['label'] }}</span>
                            </td>
                            <td class="px-2 py-3 whitespace-nowrap text-center text-sm text-gray-700 font-mono">
                                @if($sc->ultima_consulta_em)
                                    {{ $sc->ultima_consulta_em->format('d/m/Y') }}
                                @else
                                    —
                                @endif
                            </td>
                            <td class="px-2 py-3 whitespace-nowrap text-right text-xs">
                                <button type="button" data-detalhe-url="{{ $detalheUrl }}" data-detalhe-target="{{ $detalheTargetDesktop }}" class="text-blue-600 hover:underline mr-2">Ver detalhes</button>
                                <x-acoes-menu>
                                    @if($sc->participante_id)
                                        <x-acoes-item href="/app/score-fiscal/participante/{{ $sc->participante_id }}" data-link>Página completa</x-acoes-item>
                                    @endif
                                    <x-acoes-item href="/app/consultas" data-link>Reconsultar</x-acoes-item>
                                </x-acoes-menu>
                            </td>
                        </tr>
                        <tr id="{{ $detalheTargetDesktop }}" class="hidden bg-gray-50">
                            <td colspan="6" class="px-3 py-0">
                                <div class="detalhe-content py-3"></div>
                            </td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            {{-- Mobile: cards --}}
            <div class="divide-y divide-gray-100 md:hidden">
                @foreach($consultados as $sc)
                @php
                    $tb = $tipoBadge($sc->alvo_tipo);
                    $b = $classBadge[$sc->classificacao] ?? ['label' => 'Não Avaliado', 'hex' => '#9ca3af'];
                    $cb = $creditoBadge($sc->score_credito_reforma);
                    $detalheId = $sc->participante_id ?: $sc->cliente_id;
                    $detalheUrl = $sc->participante_id
                        ? "/app/score-fiscal/participante/{$sc->participante_id}/detalhe"
                        : "/app/score-fiscal/cliente/{$sc->cliente_id}/detalhe";
                    $detalheTargetMobile = "detalhe-row-m-{$sc->alvo_tipo}-{$detalheId}";
                @endphp
                <div class="px-4 py-3 border-l-4" style="border-left-color: {{ $b['hex'] }}">
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0 flex-1">
                            <p class="text-sm text-gray-900 font-medium leading-snug line-clamp-2">{{ $sc->alvo_nome }}</p>
                            <p class="text-[11px] text-gray-500 font-mono mt-0.5">{{ $sc->alvo_documento }}@if($sc->alvo_uf) · {{ $sc->alvo_uf }}@endif</p>
                        </div>
                        <div class="flex-shrink-0 flex flex-col items-end gap-1">
                            @if($sc->score_total !== null)
                                <span class="text-2xl font-bold font-mono leading-none" style="color: {{ $b['hex'] }}">{{ $sc->score_total }}</span>
                            @else
                                <span class="text-lg text-gray-400 leading-none">—</span>
                            @endif
                            <span class="whitespace-nowrap inline-flex items-center px-2 py-0.5 rounded text-[10px] font-bold uppercase tracking-wide text-white" style="background-color: {{ $b['hex'] }}">{{ $b['label'] }}</span>
                        </div>
                    </div>
                    <div class="flex flex-wrap items-center gap-1.5 mt-2">
                        <span class="whitespace-nowrap inline-flex items-center px-2 py-0.5 rounded text-[10px] font-bold uppercase tracking-wide text-white" style="background-color: {{ $tb['hex'] }}">{{ $tb['label'] }}</span>
                        @if($sc->participante_id && ($pb = $papelBadge($papeisParticipante[$sc->participante_id] ?? null)))
                            <span class="whitespace-nowrap inline-flex items-center px-2 py-0.5 rounded text-[10px] font-bold uppercase tracking-wide text-white" style="background-color: {{ $pb['hex'] }}">{{ $pb['label'] }}</span>
                        @endif
                        <span class="whitespace-nowrap inline-flex items-center px-2 py-0.5 rounded text-[10px] font-bold uppercase tracking-wide text-white" style="background-color: {{ $cb['hex'] }}" title="Crédito IBS/CBS na Reforma">Créd: {{ $cb['label'] }}</span>
                    </div>
                    <div class="mt-3 pt-2 border-t border-gray-100 flex items-center justify-between">
                        <span class="text-[11px] text-gray-400 font-mono">
                            @if($sc->ultima_consulta_em)
                                Consultado em {{ $sc->ultima_consulta_em->format('d/m/Y') }}
                            @else
                                —
                            @endif
                        </span>
                        <div class="flex items-center gap-3 text-xs">
                            <button type="button" data-detalhe-url="{{ $detalheUrl }}" data-detalhe-target="{{ $detalheTargetMobile }}" class="text-blue-600 font-medium hover:underline">Ver detalhes</button>
                            <x-acoes-menu>
                                @if($sc->participante_id)
                                    <x-acoes-item href="/app/score-fiscal/participante/{{ $sc->participante_id }}" data-link>Página completa</x-acoes-item>
                                @endif
                                <x-acoes-item href="/app/consultas" data-link>Reconsultar</x-acoes-item>
                            </x-acoes-menu>
                        </div>
                    </div>
                    <div id="{{ $detalheTargetMobile }}" class="hidden mt-2">
                        <div class="detalhe-content"></div>
                    </div>
                </div>
                @endforeach
            </div>

            @if($consultados->hasPages())
            <div class="border-t border-gray-300 px-4 py-3">
                {{ $consultados->links() }}
            </div>
            @endif

            @else
            <div class="px-6 py-10 text-center">
                <h3 class="text-sm font-semibold text-gray-900 uppercase tracking-wide">Nenhum CNPJ consultado ainda</h3>
                <p class="mt-2 text-xs text-gray-500">O score é calculado automaticamente ao final de cada Consulta de CNPJ.</p>
                <a href="/app/consultas" data-link class="mt-4 inline-flex items-center gap-2 px-3 py-2 rounded bg-gray-800 hover:bg-gray-700 text-white text-xs font-semibold transition">Fazer uma consulta</a>
            </div>
            @endif
        </div>

        {{-- NÃO CONSULTADOS — CNPJs (participantes + clientes) ainda sem score --}}
        <div class="bg-white rounded border border-gray-300 overflow-hidden">
            <div class="bg-gray-50 px-4 py-2 border-b border-gray-200 flex items-center justify-between">
                <span class="text-[10px] font-semibold text-gray-500 uppercase tracking-widest">Não consultados</span>
                <span class="text-[10px] font-semibold text-gray-400 bg-gray-200 px-2 py-0.5 rounded">{{ $naoConsultados->total() ?? 0 }}</span>
            </div>

            @if(($naoConsultados ?? collect())->count() > 0)
            <div class="hidden md:block overflow-x-auto">
                <table class="min-w-full">
                    <thead>
                        <tr class="border-b border-gray-300">
                            <th class="px-3 py-2.5 text-left text-[10px] font-semibold text-gray-400 uppercase tracking-wide bg-gray-50">CNPJ / Razão Social</th>
                            <th class="px-3 py-2.5 text-left text-[10px] font-semibold text-gray-400 uppercase tracking-wide bg-gray-50">Tipo</th>
                            <th class="px-3 py-2.5 text-left text-[10px] font-semibold text-gray-400 uppercase tracking-wide bg-gray-50">UF</th>
                            <th class="px-3 py-2.5 text-right text-[10px] font-semibold text-gray-400 uppercase tracking-wide bg-gray-50">Ações</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @foreach($naoConsultados as $item)
                        @php $tb = $tipoBadge($item->tipo); @endphp
                        <tr class="hover:bg-gray-50/50 transition-colors">
                            <td class="px-3 py-3 max-w-0 w-full">
                                <div class="text-sm text-gray-900 font-medium truncate" title="{{ $item->razao_social ?? 'N/A' }}">{{ $item->razao_social ?? 'N/A' }}</div>
                                <div class="text-[11px] text-gray-500 font-mono truncate">{{ $fmtCnpj($item->documento) }}</div>
                            </td>
                            <td class="px-3 py-3 whitespace-nowrap">
                                <div class="flex flex-wrap items-center gap-1">
                                    <span class="whitespace-nowrap inline-flex items-center px-2 py-0.5 rounded text-[10px] font-bold uppercase tracking-wide text-white" style="background-color: {{ $tb['hex'] }}">{{ $tb['label'] }}</span>
                                    @if($item->tipo === 'participante' && ($pb = $papelBadge($papeisParticipante[$item->id] ?? null)))
                                        <span class="whitespace-nowrap inline-flex items-center px-2 py-0.5 rounded text-[10px] font-bold uppercase tracking-wide text-white" style="background-color: {{ $pb['hex'] }}">{{ $pb['label'] }}</span>
                                    @endif
                                </div>
                            </td>
                            <td class="px-3 py-3 whitespace-nowrap text-sm text-gray-700">{{ $item->uf ?? '—' }}</td>
                            <td class="px-3 py-3 whitespace-nowrap text-right text-xs">
                                <a href="/app/consultas" data-link class="text-gray-600 hover:text-gray-900 hover:underline">Consultar</a>
                            </td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            {{-- Mobile: cards --}}
            <div class="divide-y divide-gray-100 md:hidden">
                @foreach($naoConsultados as $item)
                @php $tb = $tipoBadge($item->tipo); @endphp
                <div class="px-4 py-3 border-l-4" style="border-left-color: #e5e7eb">
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0 flex-1">
                            <p class="text-sm text-gray-900 font-medium leading-snug line-clamp-2">{{ $item->razao_social ?? 'N/A' }}</p>
                            <p class="text-[11px] text-gray-500 font-mono mt-0.5">{{ $fmtCnpj($item->documento) }}@if($item->uf) · {{ $item->uf }}@endif</p>
                        </div>
                        <div class="flex-shrink-0 flex flex-col items-end gap-1">
                            <span class="whitespace-nowrap inline-flex items-center px-2 py-0.5 rounded text-[10px] font-bold uppercase tracking-wide text-white" style="background-color: {{ $tb['hex'] }}">{{ $tb['label'] }}</span>
                            @if($item->tipo === 'participante' && ($pb = $papelBadge($papeisParticipante[$item->id] ?? null)))
                                <span class="whitespace-nowrap inline-flex items-center px-2 py-0.5 rounded text-[10px] font-bold uppercase tracking-wide text-white" style="background-color: {{ $pb['hex'] }}">{{ $pb['label'] }}</span>
                            @endif
                        </div>
                    </div>
                    <div class="mt-3 pt-2 border-t border-gray-100 flex items-center justify-end">
                        <a href="/app/consultas" data-link class="text-xs text-gray-700 font-medium hover:text-gray-900 hover:underline">Consultar agora</a>
                    </div>
                </div>
                @endforeach
            </div>

            @if($naoConsultados->hasPages())
            <div class="border-t border-gray-300 px-4 py-3">
                {{ $naoConsultados->links() }}
            </div>
            @endif

            @else
            <div class="px-6 py-10 text-center">
                <h3 class="text-sm font-semibold text-gray-900 uppercase tracking-wide">Nenhum CNPJ pendente</h3>
                <p class="mt-2 text-xs text-gray-500">Todos os CNPJs cadastrados já foram consultados.</p>
            </div>
            @endif
        </div>

        {{-- CPF — seção própria: não é CNPJ pendente de consulta nem recebe score fiscal. --}}
        <div class="bg-white rounded border border-gray-300 overflow-hidden mt-6">
            <div class="bg-gray-50 px-4 py-2 border-b border-gray-200 flex items-center justify-between">
                <span class="text-[10px] font-semibold text-gray-500 uppercase tracking-widest">Pessoas físicas — risco de crédito</span>
                <span class="text-[10px] font-semibold text-gray-400 bg-gray-200 px-2 py-0.5 rounded">{{ $cpfsSemAvaliacao->total() ?? 0 }}</span>
            </div>

            @if(($cpfsSemAvaliacao ?? collect())->count() > 0)
                <div class="hidden md:block overflow-x-auto">
                    <table class="min-w-full">
                        <thead>
                            <tr class="border-b border-gray-300">
                                <th class="px-3 py-2.5 text-left text-[10px] font-semibold text-gray-400 uppercase tracking-wide bg-gray-50">CPF / Nome</th>
                                <th class="px-3 py-2.5 text-left text-[10px] font-semibold text-gray-400 uppercase tracking-wide bg-gray-50">Papel</th>
                                <th class="px-3 py-2.5 text-center text-[10px] font-semibold text-gray-400 uppercase tracking-wide bg-gray-50">Risco de crédito</th>
                                <th class="px-3 py-2.5 text-right text-[10px] font-semibold text-gray-400 uppercase tracking-wide bg-gray-50">Ações</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @foreach($cpfsSemAvaliacao as $cpf)
                                @php $pb = $papelBadge($papeisParticipante[$cpf->id] ?? null); @endphp
                                <tr class="hover:bg-gray-50/50 transition-colors">
                                    <td class="px-3 py-3 max-w-0 w-full">
                                        <div class="text-sm text-gray-900 font-medium truncate">{{ $cpf->razao_social ?: ($cpf->nome_fantasia ?: 'N/A') }}</div>
                                        <div class="text-[11px] text-gray-500 font-mono">{{ $fmtCnpj($cpf->documento) }}</div>
                                    </td>
                                    <td class="px-3 py-3">@if($pb)<span class="whitespace-nowrap inline-flex items-center px-2 py-0.5 rounded text-[10px] font-bold uppercase tracking-wide text-white" style="background-color: {{ $pb['hex'] }}">{{ $pb['label'] }}</span>@else<span class="text-xs text-gray-400">—</span>@endif</td>
                                    <td class="px-3 py-3 text-center"><span class="whitespace-nowrap inline-flex items-center px-2 py-0.5 rounded text-[10px] font-bold uppercase tracking-wide text-white" style="background-color: #6b7280">Não avaliado</span></td>
                                    <td class="px-3 py-3 text-right"><a href="/app/score-fiscal/participante/{{ $cpf->id }}" data-link class="text-xs text-gray-700 font-medium hover:underline">Ver contexto</a></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="divide-y divide-gray-100 md:hidden">
                    @foreach($cpfsSemAvaliacao as $cpf)
                        @php $pb = $papelBadge($papeisParticipante[$cpf->id] ?? null); @endphp
                        <div class="px-4 py-3 border-l-4" style="border-left-color: var(--ui-text-muted)">
                            <div class="flex items-start justify-between gap-3">
                                <div class="min-w-0"><p class="text-sm text-gray-900 font-medium">{{ $cpf->razao_social ?: ($cpf->nome_fantasia ?: 'N/A') }}</p><p class="text-[11px] text-gray-500 font-mono">{{ $fmtCnpj($cpf->documento) }}</p></div>
                                <span class="whitespace-nowrap inline-flex items-center px-2 py-0.5 rounded text-[10px] font-bold uppercase tracking-wide text-white" style="background-color: #6b7280">Não avaliado</span>
                            </div>
                            <div class="mt-3 pt-2 border-t border-gray-100 flex items-center justify-between">@if($pb)<span class="whitespace-nowrap inline-flex items-center px-2 py-0.5 rounded text-[10px] font-bold uppercase tracking-wide text-white" style="background-color: {{ $pb['hex'] }}">{{ $pb['label'] }}</span>@else<span></span>@endif<a href="/app/score-fiscal/participante/{{ $cpf->id }}" data-link class="text-xs text-gray-700 font-medium hover:underline">Ver contexto</a></div>
                        </div>
                    @endforeach
                </div>
                @if($cpfsSemAvaliacao->hasPages())
                    <div class="border-t border-gray-300 px-4 py-3">{{ $cpfsSemAvaliacao->links() }}</div>
                @endif
            @else
                <div class="px-6 py-8 text-center"><p class="text-xs text-gray-500">Nenhum CPF encontrado neste recorte.</p></div>
            @endif
        </div>

    </div>
</div>

<script src="{{ asset('js/risk-score.js') }}?v={{ filemtime(public_path('js/risk-score.js')) }}"></script>
