{{-- Estado da renovação automática de UMA certidão: botão (com a data em que rodaria), faixa
     "ligada" ou "pausada", ou o motivo de não poder. Usado na aba Vencimentos, no card de resultado
     e devolvido pronto pelos endpoints de ligar/desligar — um desenho só, sem cópia no JS.
     Ações por onclick inline: o card chega por AJAX. Cores pelos tokens do tema (claro e escuro). --}}
@php
    $estado = $estado ?? null;
    // Com apontamento o produto é outro na boca do cliente: acompanhar até regularizar.
    $acompanha = (bool) ($estado['acompanhamento'] ?? false);
@endphp
@if($estado)
    <div data-renovacao-controle="{{ $estado['certidao_id'] }}">
        @if($estado['ativa'])
            <div class="inline-flex max-w-full items-start gap-2 rounded border px-3 py-2 text-sm leading-snug"
                 style="border-color: var(--ui-tint-green-border); background-color: var(--ui-tint-green-bg); color: var(--ui-tint-green-text)">
                <svg class="mt-0.5 h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.25" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 6 9 17l-5-5"/></svg>
                <span>
                    <span class="block whitespace-nowrap font-semibold">{{ $acompanha ? 'Acompanhamento ligado' : 'Renovação automática ligada' }}</span>
                    <span class="block">
                        {{ $acompanha ? 'próxima consulta em' : 'próxima em' }} {{ $estado['proxima'] }} ·
                        <button type="button" class="font-medium underline"
                                onclick="window.renovacaoCertidao && window.renovacaoCertidao.desligar(this, {{ (int) $estado['assinatura_id'] }}, {{ (int) $estado['certidao_id'] }})">Desligar</button>
                    </span>
                </span>
            </div>
        @elseif($estado['pausada'])
            <div class="inline-flex max-w-full items-start gap-2 rounded border px-3 py-2 text-sm leading-snug"
                 style="border-color: var(--ui-tint-amber-border); background-color: var(--ui-tint-amber-bg); color: var(--ui-tint-amber-text)">
                <svg class="mt-0.5 h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.25" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 9v4"/><path d="M12 17h.01"/><path d="M10.3 3.9 1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0Z"/></svg>
                <span>
                    <span class="block font-semibold">{{ $acompanha ? 'Acompanhamento pausado' : 'Renovação pausada' }}: {{ $estado['pausa_motivo'] ?? 'pausada' }}</span>
                    <button type="button"
                            class="mt-1.5 inline-flex min-h-10 items-center gap-1.5 rounded border px-3 py-1.5 text-sm font-semibold hover:underline"
                            style="border-color: var(--ui-tint-action-border); background-color: var(--ui-tint-action-bg); color: var(--ui-action)"
                            onclick="window.renovacaoCertidao && window.renovacaoCertidao.abrir(this, {{ (int) $estado['certidao_id'] }})">
                        <svg class="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 12a9 9 0 1 1-2.64-6.36"/><path d="M21 3v6h-6"/></svg>
                        Religar
                    </button>
                </span>
            </div>
        @elseif($estado['elegivel'])
            <button type="button"
                    class="inline-flex min-h-10 items-center gap-1.5 whitespace-nowrap rounded border px-3 py-1.5 text-sm font-semibold hover:underline"
                    style="border-color: var(--ui-tint-action-border); background-color: var(--ui-tint-action-bg); color: var(--ui-action)"
                    onclick="window.renovacaoCertidao && window.renovacaoCertidao.abrir(this, {{ (int) $estado['certidao_id'] }})">
                <svg class="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 12a9 9 0 1 1-2.64-6.36"/><path d="M21 3v6h-6"/></svg>
                {{ $acompanha ? 'Acompanhar até regularizar' : 'Renovar automaticamente' }}
            </button>
            @if(!empty($estado['prevista']))
                <span class="mt-1 block text-sm text-gray-500">{{ $acompanha ? 'Consultaria em' : 'Renovaria em' }} {{ $estado['prevista'] }}</span>
            @endif
        @else
            <span class="block max-w-xs text-sm text-gray-500">{{ $estado['motivo'] }}</span>
        @endif
    </div>
@endif
