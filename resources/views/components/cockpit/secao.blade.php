{{-- Bloco do cockpit. `retratil` transforma o cabeçalho em botão de abrir/fechar.

     🔴 O toggle é o MESMO contrato do `x-card-retratil` (leia o comentário de lá): rótulo com
     verbo explícito, rótulo sempre visível, e a seta `.detalhe-chevron` girando 90° para dizer o
     estado. Dois vocabulários de colapso na mesma tela ensinam o usuário a desconfiar dos dois —
     e a classe da seta é procurada por `risk-score.js` e pelo detalhe do lote.

     Sem `retratil` o componente renderiza exatamente como antes: são dezenas de consumidores
     fora do perfil, e nenhum deles pediu para colapsar. --}}
@props([
    'titulo',
    'subtitulo' => null,
    'contagem' => null,
    'bodyClass' => 'p-4 sm:p-5',
    'retratil' => false,
    'aberto' => false,
])
@php
    $secaoId = 'secao-'.bin2hex(random_bytes(6));
@endphp

<section {{ $attributes->merge(['class' => 'bg-white rounded border border-gray-300 overflow-hidden']) }} data-cockpit-secao>
    @if($retratil)
        <button type="button" aria-expanded="{{ $aberto ? 'true' : 'false' }}" aria-controls="{{ $secaoId }}"
                onclick="(function(b){var t=document.getElementById('{{ $secaoId }}');if(!t)return;var h=t.classList.toggle('hidden');b.setAttribute('aria-expanded',h?'false':'true');var c=b.querySelector('.detalhe-chevron');if(c)c.style.transform=h?'':'rotate(90deg)';var l=b.querySelector('[data-toggle-ver]');if(l)l.textContent=h?'Ver detalhes':'Ocultar detalhes'})(this)"
                class="w-full bg-gray-50 px-4 py-3 sm:py-2 border-b border-gray-200 text-left transition-colors hover:bg-gray-100 flex flex-col gap-1 sm:flex-row sm:items-center sm:justify-between">
            <span class="min-w-0">
                <span class="block text-sm font-semibold text-gray-600">{{ $titulo }}</span>
                @if($subtitulo)
                    <span class="block mt-1 text-sm text-gray-500">{{ $subtitulo }}</span>
                @endif
            </span>
            <span class="flex shrink-0 items-center gap-3">
                @if($contagem !== null)
                    <span class="px-2 py-0.5 rounded text-sm font-semibold text-gray-600" style="background-color: var(--ui-surface-strong)">{{ $contagem }}</span>
                @endif
                @isset($acao)
                    {{ $acao }}
                @endisset
                <span class="flex items-center gap-1.5 text-gray-600">
                    <span data-toggle-ver class="text-sm font-semibold whitespace-nowrap">{{ $aberto ? 'Ocultar detalhes' : 'Ver detalhes' }}</span>
                    <svg class="detalhe-chevron w-4 h-4 shrink-0 transition-transform"@if($aberto) style="transform: rotate(90deg)"@endif
                         fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"></path>
                    </svg>
                </span>
            </span>
        </button>
        <div id="{{ $secaoId }}" class="{{ $aberto ? '' : 'hidden ' }}{{ $bodyClass }}">
            {{ $slot }}
        </div>
    @else
        <header class="bg-gray-50 px-4 py-2 border-b border-gray-200 flex flex-col gap-1 sm:flex-row sm:items-center sm:justify-between">
            <div class="min-w-0">
                <p class="text-sm font-semibold text-gray-600">{{ $titulo }}</p>
                @if($subtitulo)
                    <p class="mt-1 text-sm text-gray-500">{{ $subtitulo }}</p>
                @endif
            </div>
            @if($contagem !== null || isset($acao))
                <div class="flex shrink-0 items-center gap-3">
                    @if($contagem !== null)
                        <span class="px-2 py-0.5 rounded text-sm font-semibold text-gray-600" style="background-color: var(--ui-surface-strong)">{{ $contagem }}</span>
                    @endif
                    @isset($acao)
                        {{ $acao }}
                    @endisset
                </div>
            @endif
        </header>
        <div class="{{ $bodyClass }}">
            {{ $slot }}
        </div>
    @endif
</section>
