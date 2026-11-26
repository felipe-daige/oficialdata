@props(['title', 'icon' => null, 'open' => false, 'badge' => null])
@php($menuId = 'sidebar-grupo-'.\Illuminate\Support\Str::slug($title))

{{-- Submenu na camada flutuante: abrir um grupo nunca aumenta a altura do nav. --}}
<div class="sidebar__group" data-sidebar-group {{ $attributes }}>
    <button type="button" @class(['sidebar__group-trigger', 'sidebar__group-trigger--active' => $open]) data-sidebar-group-trigger
            popovertarget="{{ $menuId }}" aria-controls="{{ $menuId }}" aria-expanded="false" title="{{ $title }}">
        <div class="flex items-center gap-3 min-w-0">
            @if($icon){{ $icon }}@endif
            <span class="sidebar__item-label truncate">{{ $title }}</span>
        </div>
        @if($badge)
            <span class="sidebar__item-badge-count" aria-label="Itens na fila de {{ $title }}">{{ $badge }}</span>
        @endif
        <svg width="14" height="14" class="sidebar__group-arrow" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="m9 5 7 7-7 7" />
        </svg>
    </button>
    <div id="{{ $menuId }}" class="sidebar__group-menu sidebar__flyout" popover="auto"
         aria-label="{{ $title }}" style="background-color:#13294c">
        <div class="sidebar__flyout-title">{{ $title }}</div>
        {{ $slot }}
    </div>
</div>
