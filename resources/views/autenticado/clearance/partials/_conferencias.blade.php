@php
    // Confronto campo-a-campo Declarado × SEFAZ, exibido SEMPRE (confira ou não) para auditoria.
    // Cores por veredito — hex inline (regra dura do design system: nunca classe Tailwind de cor).
    $conf = $conferencias ?? [];
    $meta = [
        'confere' => ['hex' => '#047857', 'icon' => '✓', 'label' => 'confere'],
        'difere' => ['hex' => '#dc2626', 'icon' => '✕', 'label' => 'difere'],
        'indeterminado' => ['hex' => '#6b7280', 'icon' => '~', 'label' => 'indeterminado'],
        'sem_dado' => ['hex' => '#9ca3af', 'icon' => '–', 'label' => 'sem dado'],
    ];
@endphp
@if(!empty($conf))
    <div class="grid gap-2 sm:grid-cols-2 lg:grid-cols-4">
        @foreach($conf as $c)
            @php $m = $meta[$c['status']] ?? $meta['indeterminado']; @endphp
            <div class="rounded border border-gray-200 bg-white px-2.5 py-2">
                <div class="flex items-center justify-between gap-2">
                    <span class="text-sm font-semibold text-gray-600">{{ $c['campo'] }}</span>
                    <span class="inline-flex items-center gap-1 text-sm font-semibold text-white px-1.5 py-0.5 rounded" style="background-color: {{ $m['hex'] }}">{{ $m['icon'] }} {{ $m['label'] }}</span>
                </div>
                <p class="mt-1 text-sm text-gray-700 leading-snug"><span class="text-gray-500">Declarado:</span> {{ $c['declarado'] }}</p>
                <p class="text-sm text-gray-700 leading-snug"><span class="text-gray-500">SEFAZ:</span> {{ $c['sefaz'] }}</p>
                @if(!empty($c['nota']))
                    <p class="mt-0.5 text-sm italic text-gray-500 leading-snug">{{ $c['nota'] }}</p>
                @endif
            </div>
        @endforeach
    </div>
@endif
