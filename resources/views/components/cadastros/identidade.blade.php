@props(['nome', 'documento', 'url', 'tipo', 'subtitulo' => null])
<div data-cadastro-identidade>
    <div class="flex flex-wrap items-center gap-2 min-w-0">
        <a href="{{ $url }}" data-link class="text-base font-semibold text-gray-900 hover:text-gray-600 hover:underline break-words">{{ $nome ?: 'Nome não informado' }}</a>
        <span class="whitespace-nowrap px-2 py-0.5 rounded text-sm font-semibold text-white flex-shrink-0" style="background-color: {{ $tipo === 'PJ' ? '#374151' : '#6b7280' }}">{{ $tipo }}</span>
    </div>
    @if($subtitulo)<div class="text-sm text-gray-500 mt-1">{{ $subtitulo }}</div>@endif
    <div class="text-base font-mono text-gray-700 mt-1">{{ $documento }}</div>
    @if(trim($slot) !== '')<div class="mt-1 flex flex-wrap items-center gap-2 text-sm text-gray-600">{{ $slot }}</div>@endif
</div>
