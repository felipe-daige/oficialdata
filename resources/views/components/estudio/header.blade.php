@props(['tema' => 'theme'])
<header {{ $attributes }}>
    {{ $slot }}
    <button type="button" id="{{ $tema }}" class="round" data-act="theme" data-a="theme" title="Alternar tema" aria-label="Alternar tema"></button>
</header>
