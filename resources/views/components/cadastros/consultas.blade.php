@props(['registro'])
<div data-cadastro-consultas>

@php
    $atencao = $registro->consulta_atencao ?? [];
    $alertas = array_filter([
        ($atencao['atencao'] ?? 0) ? $atencao['atencao'].' para revisar' : null,
        ($atencao['vencidas'] ?? 0) ? $atencao['vencidas'].($atencao['vencidas'] === 1 ? ' certidão vencida' : ' certidões vencidas') : null,
        ($atencao['falha'] ?? 0) ? $atencao['falha'].' com falha' : null,
        ($atencao['indeterminado'] ?? 0) ? $atencao['indeterminado'].' sem conclusão' : null,
    ]);
@endphp
@if($alertas)
    <div class="mb-1 text-sm font-semibold" style="color: var(--ui-tint-amber-text, #92400e)">{{ implode(' · ', $alertas) }}</div>
@endif
<div class="text-sm font-semibold text-gray-900">{{ $registro->consulta_status_label }}</div>
<div class="text-sm text-gray-500 mt-1">{{ $registro->consulta_status_meta }}</div>
@if(count($registro->certidoes_badges ?? []))
    <details class="mt-2 text-sm">
        <summary class="cursor-pointer font-semibold text-gray-700 py-1">{{ count($registro->certidoes_badges) }} {{ count($registro->certidoes_badges) === 1 ? 'fonte consultada' : 'fontes consultadas' }} · Ver detalhes</summary>
        <p class="mt-2 text-sm text-gray-500">Último retorno de cada fonte. Fontes não consultadas não estão avaliadas.</p>
        <ul class="mt-2 space-y-2">
            @foreach($registro->certidoes_badges as $b)
                <li class="border-t border-gray-200 py-2">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="font-medium text-gray-900">{{ $b['titulo'] }}</span>
                        <span class="rounded px-2 py-0.5 text-sm font-semibold text-white" style="background-color: {{ $b['hex'] }}">{{ $b['label'] }}</span>
                        @if($b['vencida'] ?? false)
                            <span class="rounded px-2 py-0.5 text-sm font-semibold text-white" style="background-color: #92400e">Certidão vencida</span>
                        @endif
                    </div>
                    <div class="mt-1 text-sm text-gray-500">
                        @if($b['consultado_em'] ?? null)Consultada em {{ $b['consultado_em'] }}@endif
                        @if($b['valida_ate'] ?? null) · Validade: {{ $b['valida_ate'] }}@endif
                    </div>
                    @if($b['lote_id'] ?? null)
                        <a href="/app/consulta/lote/{{ $b['lote_id'] }}" data-link class="inline-flex py-1 text-sm font-semibold text-gray-700 hover:underline">Ver resultado</a>
                    @endif
                </li>
            @endforeach
        </ul>
    </details>
@endif

</div>
