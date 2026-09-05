@props(['href', 'suffix' => null, 'suffixTitle' => null, 'pill' => null, 'pillUntil' => null, 'lock' => false])

@php
    $pillVisivel = ! $lock && $pill && (! $pillUntil || now()->lte(\Illuminate\Support\Carbon::parse($pillUntil)->endOfDay()));
    $rotulo = trim(strip_tags($slot));
@endphp

<a
    href="{{ $href }}"
    data-link
    data-sidebar-group-item
    @if($lock) title="{{ $rotulo }} — recurso de plano pago" @endif
    @if($suffixTitle) aria-label="{{ $suffixTitle }}" @endif
    {{ $attributes->merge(['class' => 'sidebar__group-menu-item']) }}
>
    <span class="sidebar__group-menu-item-label">{{ $slot }}</span>

    @if($lock)
        {{-- Mesmo cadeado do x-sidebar.item: o destino continua real (a tela abre em paywall),
             então o link não vira botão morto. --}}
        <span style="margin-left:auto; display:inline-flex; align-items:center; justify-content:center; width:16px; height:16px; border-radius:9999px; background-color:rgba(255,255,255,0.16);" aria-label="Recurso de plano pago" data-lock-pill>
            <svg style="width:9px; height:9px; color:#dbe7f8" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/>
            </svg>
        </span>
    @elseif($pillVisivel)
        <span class="sidebar__group-menu-item-pill" style="background-color: var(--ui-tint-green-bg); color: var(--ui-tint-green-text);">{{ $pill }}</span>
    @elseif($suffix)
        <span class="sidebar__group-menu-item-suffix" aria-hidden="true">
            @if($suffix === 'development')
                <svg class="sidebar__group-menu-item-suffix-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M14.7 6.3a1 1 0 010 1.4l-1.8 1.8 3.4 3.4 1.8-1.8a1 1 0 011.4 0l1.1 1.1a1 1 0 010 1.4l-5.9 5.9a2 2 0 01-1 .55l-3.1.78.78-3.1a2 2 0 01.55-1l5.9-5.9a1 1 0 011.4 0m-8.5-8.5a3 3 0 00-4.24 4.24l2.12 2.12-4.95 4.95a1.5 1.5 0 000 2.12l.71.71a1.5 1.5 0 002.12 0l4.95-4.95 2.12 2.12a3 3 0 004.24-4.24L11.7 4.3a3 3 0 00-4.24 0z"></path>
                </svg>
            @else
                {{ $suffix }}
            @endif
        </span>
    @endif

    @if($suffixTitle && ! $pillVisivel)
        <span class="sidebar__group-menu-item-tooltip" role="tooltip">{{ $suffixTitle }}</span>
    @endif
</a>
