@props(['nome' => 'documento'])
<svg {{ $attributes->merge(['class' => 'pe-icone']) }} viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
    @switch($nome)
        @case('empresa') <path d="M4 21V3h12v18M16 9h4v12M2 21h20M8 7h4M8 11h4M8 15h4M9 21v-3h2v3" /> @break
        @case('pessoa') <circle cx="12" cy="8" r="4" /><path d="M4 21v-2a8 8 0 0 1 16 0v2" /> @break
        @case('alerta') <circle cx="12" cy="12" r="9" /><path d="M12 7v6m0 4h.01" /> @break
        @case('check') <circle cx="12" cy="12" r="9" /><path d="m8 12 3 3 5-6" /> @break
        @case('relogio') <circle cx="12" cy="12" r="9" /><path d="M12 7v5l3 2" /> @break
        @case('seta') <path d="M4 12h16m-6-6 6 6-6 6" /> @break
        @case('voltar') <path d="M20 12H4m6-6-6 6 6 6" /> @break
        @case('editar') <path d="m15 5 4 4M4 20l5-1L20 8a3 3 0 0 0-4-4L5 15l-1 5Zm9 0h8" /> @break
        @case('buscar') <circle cx="10" cy="10" r="7" /><path d="m15 15 6 6" /> @break
        @case('externo') <path d="M14 3h7v7m0-7L10 14M10 3H3v18h18v-7" /> @break
        @case('grafico') <path d="M4 20V10m7 10V4m7 16v-7M2 22h20" /> @break
        @case('mais') <circle cx="12" cy="5" r="1" /><circle cx="12" cy="12" r="1" /><circle cx="12" cy="19" r="1" /> @break
        @default <path d="M14 2H5v20h14V7l-5-5Zm0 0v6h5M8 12h8M8 16h8" />
    @endswitch
</svg>
