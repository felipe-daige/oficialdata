@props(['class' => '', 'label' => false])

@php($temaLiberado = \App\Support\Marca::requisicaoNoHostApi() || (bool) (auth()->user()?->is_admin))

@if($temaLiberado)
    <button type="button"
            data-theme-toggle
            aria-label="Alternar tema"
            aria-pressed="false"
            title="Alternar tema"
            {{ $attributes->class(['theme-toggle', $class]) }}>
        <svg class="theme-toggle__moon" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M21 12.8A8.5 8.5 0 1111.2 3a6.6 6.6 0 009.8 9.8z"></path>
        </svg>
        <svg class="theme-toggle__sun" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
            <circle cx="12" cy="12" r="3.5" stroke-width="1.8"></circle>
            <path stroke-linecap="round" stroke-width="1.8" d="M12 2v2M12 20v2M4.93 4.93l1.42 1.42M17.65 17.65l1.42 1.42M2 12h2M20 12h2M4.93 19.07l1.42-1.42M17.65 6.35l1.42-1.42"></path>
        </svg>
        @if($label)
            <span class="theme-toggle__label">Tema</span>
        @endif
    </button>
@else
    {{-- Fora do host da API e do perfil admin: mesmo lugar na tela, sem função. Nada de
         data-theme-toggle — theme.js ignora este botão, e theme-head.blade.php já trava
         data-theme="light" antes da pintura. --}}
    <button type="button"
            disabled
            aria-label="Modo escuro — em breve"
            title="Modo escuro — em breve"
            style="opacity:.5;cursor:not-allowed"
            {{ $attributes->class(['theme-toggle', $class]) }}>
        <svg class="theme-toggle__moon" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M21 12.8A8.5 8.5 0 1111.2 3a6.6 6.6 0 009.8 9.8z"></path>
        </svg>
        @if($label)
            <span class="theme-toggle__label">Em breve</span>
        @endif
    </button>
@endif
