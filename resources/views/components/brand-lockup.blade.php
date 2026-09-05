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
    // Dimensões intrínsecas evitam que o PNG de 512 px ocupe a tela enquanto o CSS do Vite
    // ainda carrega (ou durante uma troca de bundle). O CSS continua autoritativo e pode
    // sobrescrever estes atributos nas variantes/customizações do lockup.
    $imageSize = match ($size) {
        'xs' => 26,
        'sm' => 30,
        'lg' => 40,
        default => 36,
    };
@endphp

@if($href)
    <a href="{{ $href }}" {{ $attributes->class($classes) }}>
        <span class="brand-lockup__mark {{ $markClass }}" aria-hidden="true">
            <img src="{{ asset('binary_files/logo/oficialdata-symbol-white.png') }}" alt="" width="{{ $imageSize }}" height="{{ $imageSize }}" decoding="async" fetchpriority="high" data-motion-critico>
        </span>
        <span class="brand-lockup__copy {{ $copyClass }}">
            <span class="brand-lockup__name {{ $nameClass }}">{{ $brandName }}</span>
            @if($tagline)<span class="brand-lockup__tagline {{ $taglineClass }}">{{ $tagline }}</span>@endif
        </span>
    </a>
@else
    <span {{ $attributes->class($classes) }}>
        <span class="brand-lockup__mark {{ $markClass }}" aria-hidden="true">
            <img src="{{ asset('binary_files/logo/oficialdata-symbol-white.png') }}" alt="" width="{{ $imageSize }}" height="{{ $imageSize }}" decoding="async" fetchpriority="high" data-motion-critico>
        </span>
        <span class="brand-lockup__copy {{ $copyClass }}">
            <span class="brand-lockup__name {{ $nameClass }}">{{ $brandName }}</span>
            @if($tagline)<span class="brand-lockup__tagline {{ $taglineClass }}">{{ $tagline }}</span>@endif
        </span>
    </span>
@endif
