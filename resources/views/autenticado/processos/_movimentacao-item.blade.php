@php
    /**
     * Uma linha de movimentação. Compartilhada pela listagem (destaque) e pela timeline (todas).
     *
     * Cores por tier vêm inline: Tailwind v4 compila cor para oklch() e badge não renderiza em
     * todos os browsers (regra dura do design system). Os hex saem da paleta de
     * docs/plataforma/design-system/README.md — âmbar de atenção #b45309, código #4338ca, inativo #9ca3af.
     */
    $cores = [
        'CRITICO' => ['bg' => '#b45309', 'label' => 'Prazo/Decisão'],
        'RELEVANTE' => ['bg' => '#4338ca', 'label' => 'Andamento'],
        'RUIDO' => ['bg' => '#9ca3af', 'label' => 'Interno'],
    ];
    $tier = $mov->tier ?? 'RELEVANTE';
    $cor = $cores[$tier] ?? $cores['RELEVANTE'];
    $nova = $mov->notificada_em === null;
@endphp

<div class="py-2 {{ $nova ? 'pl-2.5 -ml-2.5' : '' }}"
     @if($nova) style="border-left: 3px solid var(--ui-tint-amber-border)" @endif>
    {{-- Data, tier e prazo numa linha só; o texto abaixo ocupa a largura toda. Antes a data
         ficava numa coluna fixa e o texto quebrava embaixo do badge, criando um bloco torto. --}}
    <div class="flex items-center gap-2 flex-wrap mb-1">
        <span class="text-[11px] font-mono text-gray-500">{{ $mov->data?->format('d/m/y') }}</span>

        <span class="px-2 py-0.5 rounded text-[10px] font-bold uppercase tracking-wide text-white"
              style="background-color: {{ $cor['bg'] }}">{{ $cor['label'] }}</span>

        @if($nova)
            <span class="text-[10px] font-bold uppercase tracking-wide" style="color: var(--ui-tint-amber-text)">Nova</span>
        @endif

        {{-- A data de publicação é FUTURA e é quando o prazo começa a correr: o valor está em
             avisar antes, não depois. Sem `uppercase` de propósito — é frase, não rótulo. --}}
        @if($mov->prazo_inicio_em)
            <span class="px-2 py-0.5 rounded text-[10px] font-semibold text-white"
                  style="background-color: #b45309">
                Prazo a partir de {{ $mov->prazo_inicio_em->format('d/m/Y') }}
            </span>
        @endif
    </div>

    {{-- O teor do ato vem inteiro na resposta e às vezes passa de 300 palavras (decisão completa).
         Sem o corte, uma única movimentação domina a tela e enterra as demais. `<details>` mantém
         o texto inteiro acessível a um clique, sem JS. --}}
    @if(mb_strlen($mov->texto) > 260)
        <details class="group">
            <summary class="text-sm text-gray-700 leading-snug break-words cursor-pointer list-none">
                <span class="group-open:hidden">{{ mb_substr($mov->texto, 0, 260) }}…</span>
                <span class="hidden group-open:inline">{{ $mov->texto }}</span>
                <span class="block mt-0.5 text-[11px] font-semibold text-gray-600 hover:text-gray-900 hover:underline">
                    <span class="group-open:hidden">Ler o teor completo</span>
                    <span class="hidden group-open:inline">Recolher</span>
                </span>
            </summary>
        </details>
    @else
        <p class="text-sm text-gray-700 leading-snug break-words">{{ $mov->texto }}</p>
    @endif
</div>
