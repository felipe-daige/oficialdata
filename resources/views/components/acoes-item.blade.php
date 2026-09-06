@props([
    'href' => null,
    'variant' => 'default',
    'icon' => null,
    'disabled' => false,  // item inerte (feature ainda não disponível)
    'badge' => null,       // pílula à direita (ex.: "Em breve")
])

@php
    // Design system DANFE: cor por style inline (Tailwind v4 cor → oklch quebra em alguns browsers).
    $cor = $variant === 'danger' ? 'var(--ui-tint-red-text)' : 'var(--ui-text-soft)';
    $hover = $variant === 'danger' ? 'var(--ui-tint-red-bg)' : 'var(--ui-surface-muted)';
    $base = 'flex w-full min-h-[44px] items-center gap-2 whitespace-normal [overflow-wrap:anywhere] px-3 py-2 text-left text-sm transition-colors';
@endphp

@if ($disabled)
    {{-- inerte: sem data-acoes-item (não navega) — o clique só fecha o menu via handler do painel --}}
    <div role="menuitem" aria-disabled="true"
        class="{{ $base }} cursor-not-allowed select-none" style="color: var(--ui-text-faint);">
        @if ($icon)
            <span class="shrink-0 text-gray-300">{!! $icon !!}</span>
        @endif
        <span>{{ $slot }}</span>
        @if ($badge)
            <span class="ml-auto shrink-0 rounded-full bg-gray-100 px-2 py-0.5 text-sm font-medium text-gray-500">{{ $badge }}</span>
        @endif
    </div>
@elseif ($href)
    <a href="{{ $href }}" role="menuitem" data-acoes-item
        class="{{ $base }}" style="color: {{ $cor }};"
        onmouseover="this.style.backgroundColor = '{{ $hover }}'" onmouseout="this.style.backgroundColor=''"
        {{ $attributes }}>
        @if ($icon)
            <span class="shrink-0 text-gray-500">{!! $icon !!}</span>
        @endif
        <span>{{ $slot }}</span>
    </a>
@else
    <button type="button" role="menuitem" data-acoes-item
        class="{{ $base }}" style="color: {{ $cor }};"
        onmouseover="this.style.backgroundColor='{{ $hover }}'" onmouseout="this.style.backgroundColor=''"
        {{ $attributes }}>
        @if ($icon)
            <span class="shrink-0 text-gray-500">{!! $icon !!}</span>
        @endif
        <span>{{ $slot }}</span>
    </button>
@endif
