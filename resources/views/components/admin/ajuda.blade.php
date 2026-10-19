@props(['titulo' => 'Como funciona'])

<details {{ $attributes->class(['admin-help']) }}>
    <summary aria-label="{{ $titulo }}" title="{{ $titulo }}">
        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
            <circle cx="12" cy="12" r="9" />
            <path stroke-linecap="round" d="M9.8 9a2.2 2.2 0 1 1 3.6 1.7c-.9.6-1.4 1.1-1.4 2.3M12 16.5h.01" />
        </svg>
        <span>{{ $titulo }}</span>
    </summary>
    <div class="admin-help__content">{{ $slot }}</div>
</details>
