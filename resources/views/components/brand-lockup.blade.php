@props([
    'href' => null,
    'size' => 'md',
    'tone' => 'default',
    'name' => null,
    'tagline' => null,
    'markClass' => '',
    'copyClass' => '',
    'nameClass' => '',
    'taglineClass' => '',
])

@php
    $brandName = $name ?: \App\Support\Marca::nome();
    $classes = 'brand-lockup brand-lockup--'.$size.' brand-lockup--'.$tone;
    // Símbolo do Pingo do i em SVG embutido: o bloco segue `color` (tinta sobre fundo claro,
    // claro sobre fundo escuro), a haste do i é vazada e o pingo vem de --marca-pingo-cor.
    // As dimensões evitam salto enquanto o CSS do Vite carrega; o CSS continua autoritativo.
    $imageSize = match ($size) {
        'xs' => 32,
        'sm' => 36,
        'lg' => 48,
        default => 42,
    };
@endphp

@if($href)
    <a href="{{ $href }}" {{ $attributes->class($classes) }}>
        <span class="brand-lockup__mark {{ $markClass }}" aria-hidden="true">
            <svg viewBox="4 4 40 40" width="{{ $imageSize }}" height="{{ $imageSize }}" focusable="false"><path fill="currentColor" fill-rule="evenodd" d="M14 4H34A10 10 0 0 1 44 14V34A10 10 0 0 1 34 44H14A10 10 0 0 1 4 34V14A10 10 0 0 1 14 4ZM19.5 21H28.5V38H19.5Z"/><circle cx="24" cy="13.5" r="5" fill="var(--marca-pingo-cor, #BD7B00)"/></svg>
        </span>
        <span class="brand-lockup__copy {{ $copyClass }}">
            <span class="brand-lockup__name {{ $nameClass }}">{{ $brandName }}</span>
            @if($tagline)<span class="brand-lockup__tagline {{ $taglineClass }}">{{ $tagline }}</span>@endif
        </span>
    </a>
@else
    <span {{ $attributes->class($classes) }}>
        <span class="brand-lockup__mark {{ $markClass }}" aria-hidden="true">
            <svg viewBox="4 4 40 40" width="{{ $imageSize }}" height="{{ $imageSize }}" focusable="false"><path fill="currentColor" fill-rule="evenodd" d="M14 4H34A10 10 0 0 1 44 14V34A10 10 0 0 1 34 44H14A10 10 0 0 1 4 34V14A10 10 0 0 1 14 4ZM19.5 21H28.5V38H19.5Z"/><circle cx="24" cy="13.5" r="5" fill="var(--marca-pingo-cor, #BD7B00)"/></svg>
        </span>
        <span class="brand-lockup__copy {{ $copyClass }}">
            <span class="brand-lockup__name {{ $nameClass }}">{{ $brandName }}</span>
            @if($tagline)<span class="brand-lockup__tagline {{ $taglineClass }}">{{ $tagline }}</span>@endif
        </span>
    </span>
@endif
