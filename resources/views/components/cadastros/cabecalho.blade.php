@props(['titulo', 'singular', 'novoUrl'])
<div class="flex flex-wrap items-start justify-between gap-4 mb-4">
    <div class="max-w-2xl">
        <p class="text-base font-semibold text-gray-900 mb-1">Cadastros</p>
        <h1 class="text-xl sm:text-2xl font-bold text-gray-900">{{ $titulo }}</h1>
        <p class="text-sm text-gray-500 mt-1">Identificação, contatos e consultas dos seus {{ mb_strtolower($titulo) }} em um só lugar.</p>
    </div>
    <a href="{{ $novoUrl }}" data-link class="inline-flex min-h-[44px] min-w-0 items-center justify-center gap-1.5 rounded bg-gray-800 px-3 py-2 text-sm font-medium text-white transition hover:bg-gray-700 sm:gap-2 sm:px-4">
        <svg class="w-4 h-4 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
        <span class="sm:hidden">Novo</span><span class="hidden sm:inline">Novo {{ $singular }}</span>
    </a>
</div>
