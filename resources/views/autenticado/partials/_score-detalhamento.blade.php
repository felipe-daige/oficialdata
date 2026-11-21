{{-- Score de Risco por eixos (13/11/2026). Espera $detalhamento = RiskScoreService::detalharEixos()
     (já na ordem da visão do ator), $scoreTotal, $classificacao e, opcionais, $cobertura e $aFavor.
     O pior eixo define o risco; eixo sem fonte consultada aparece "Não consultado", nunca limpo.
     Regra: docs/produtos/score-risco/score-risco-eixos.md. --}}
@php
    $comHeadline = $comHeadline ?? true;
    $detalhamento = $detalhamento ?? [];
    $scoreTotal = $scoreTotal ?? null;
    $classificacao = $classificacao ?? 'nao_avaliado';
    $cobertura = $cobertura ?? [];
    $aFavor = array_values(array_filter((array) ($aFavor ?? ($cobertura['a_favor'] ?? []))));
    $temAvaliada = collect($detalhamento)->contains(fn ($l) => $l['avaliado'] ?? false);
    $riskScoreService = app(\App\Services\RiskScoreService::class);
    $headlineHex = $riskScoreService->getCorClassificacao($classificacao);
    $classLabel = $riskScoreService->getLabelClassificacao($classificacao);
    $falta = (string) ($cobertura['falta'] ?? '');
    $cobertos = count((array) ($cobertura['eixos_cobertos'] ?? []));
@endphp

@if($scoreTotal === null && ! $temAvaliada)
    <div class="text-center py-8">
        <h4 class="text-lg font-semibold text-gray-900">Score não calculado</h4>
        <p class="mt-2 text-sm leading-relaxed text-gray-500">Faça uma consulta deste documento para calcular o risco.</p>
        <a href="/app/consultas" data-link class="mt-4 inline-flex min-h-10 items-center gap-2 px-3 py-2 rounded text-white text-sm font-semibold transition" style="background-color: #1e4679">Nova consulta</a>
    </div>
@else
    @if($comHeadline)
        <div class="mb-4 space-y-2 border-b border-gray-200 pb-4" data-test="score-headline-total">
            <div class="flex flex-wrap items-center gap-3">
                @if($scoreTotal !== null && $classificacao !== 'inconclusivo')
                    <div class="text-3xl font-bold font-mono" style="color: {{ $headlineHex }}">{{ $scoreTotal }}</div>
                @endif
                <span class="whitespace-nowrap inline-flex items-center px-2 py-1 rounded text-sm font-semibold text-white" style="background-color: {{ $headlineHex }}">{{ $classLabel }}</span>
                <span class="text-sm leading-relaxed text-gray-500">{{ $cobertos }} de {{ count(\App\Services\Risco\Eixo::TODOS) - 1 }} eixos cobertos além do cadastral</span>
            </div>
            @if($falta !== '')
                <p class="text-sm leading-relaxed text-gray-600">{{ $falta }}</p>
            @endif
            <p class="text-sm leading-relaxed text-gray-500">O pior eixo define o risco. Fonte não consultada não conta como limpa.</p>
        </div>
    @endif

    <div class="divide-y divide-gray-200">
        @foreach($detalhamento as $eixo => $item)
            <div class="py-3" data-eixo="{{ $eixo }}">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <span class="text-base leading-relaxed font-medium text-gray-700">{{ $item['label'] }}</span>
                    <div class="flex items-center gap-2">
                        @if($item['avaliado'])
                            @if(($item['score'] ?? 0) > 0)
                                <span class="text-sm font-bold font-mono" style="color: {{ $item['hex'] }}">{{ $item['score'] }}</span>
                            @endif
                            <span class="whitespace-nowrap inline-flex items-center px-2 py-0.5 rounded text-sm font-semibold text-white" style="background-color: {{ $item['hex'] }}">{{ $item['rotulo'] }}</span>
                        @else
                            <span class="whitespace-nowrap inline-flex items-center px-2 py-0.5 rounded text-sm font-semibold text-gray-600 border border-dashed border-gray-300">Não consultado</span>
                        @endif
                    </div>
                </div>
                @if(! empty($item['motivos']))
                    <ul class="mt-1 text-sm leading-relaxed text-gray-700 list-disc pl-5">
                        @foreach(array_slice($item['motivos'], 0, 3) as $motivo)
                            <li>{{ $motivo }}</li>
                        @endforeach
                        @if(count($item['motivos']) > 3)
                            <li class="text-gray-500">e mais {{ count($item['motivos']) - 3 }}</li>
                        @endif
                    </ul>
                @endif
                @if($item['avaliado'] || $item['cobertura_texto'] !== 'Não consultado')
                    <p class="mt-1 text-sm leading-relaxed text-gray-500">{{ $item['cobertura_texto'] }}</p>
                @endif
            </div>
        @endforeach
    </div>

    @if($aFavor !== [])
        <div class="mt-4 rounded border px-3 py-2 text-sm leading-relaxed" style="border-color: var(--ui-tint-green-border, #a7f3d0); background-color: var(--ui-tint-green-bg, #ecfdf5); color: var(--ui-tint-green-text, #065f46)" data-test="score-a-favor">
            <strong>Achado a favor:</strong> {{ implode(' · ', $aFavor) }}. Não altera o risco.
        </div>
    @endif
@endif
