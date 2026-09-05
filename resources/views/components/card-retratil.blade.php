{{-- Card retrátil DS — padrão canônico de exibição de certidões/fontes (origem: detalhe-blocos,
     commit 2c6c6c5). Colapsado por padrão; o slot `badges` fica no header (status sempre à vista);
     o corpo (slot default) só abre sob demanda. Toggle por onclick inline (DS cache-robusto):
     funciona em qualquer página, sem depender de handler em JS-file.
     Props: titulo, acento (hex — borda esquerda de status), id (auto).
     Slots: badges (header, à direita antes do chevron), subheader (linhas sob o título). --}}
@props(['titulo', 'acento' => null, 'id' => null, 'truncarTitulo' => false, 'aberto' => false])
@php
    $cardId = $id ?? 'ret-'.bin2hex(random_bytes(6));
@endphp
<div {{ $attributes->merge(['class' => 'min-w-0 rounded border border-gray-300 bg-white overflow-hidden']) }}@if($acento) style="border-left: 3px solid {{ $acento }}"@endif>
    <button type="button" aria-expanded="{{ $aberto ? 'true' : 'false' }}" aria-controls="{{ $cardId }}"
            onclick="(function(b){var t=document.getElementById('{{ $cardId }}');if(!t)return;var h=t.classList.toggle('hidden');b.setAttribute('aria-expanded',h?'false':'true');var l=b.querySelector('[data-toggle-ver]');if(l)l.textContent=h?'Ver detalhes':'Ocultar detalhes'})(this)"
            class="w-full min-h-12 flex items-start justify-between gap-3 px-4 py-3 bg-gray-50 hover:bg-gray-100 text-left transition-colors">
        <span class="min-w-0 flex-1">
            <span class="text-sm font-semibold text-gray-900 leading-snug {{ $truncarTitulo ? 'block truncate' : '' }}"@if($truncarTitulo) title="{{ $titulo }}"@endif>{{ $titulo }}</span>
            @isset($subheader)
                <span class="block mt-1">{{ $subheader }}</span>
            @endisset
        </span>
        <span class="flex items-center gap-2.5 shrink-0 pt-0.5">
            @isset($badges){{ $badges }}@endisset
            <span class="flex items-center text-gray-600">
                <span data-toggle-ver class="text-xs font-semibold whitespace-nowrap">{{ $aberto ? 'Ocultar detalhes' : 'Ver detalhes' }}</span>
            </span>
        </span>
    </button>
    <div id="{{ $cardId }}" class="{{ $aberto ? '' : 'hidden ' }}px-4 py-4 space-y-3 border-t border-gray-200">
        {{ $slot }}
    </div>
</div>
