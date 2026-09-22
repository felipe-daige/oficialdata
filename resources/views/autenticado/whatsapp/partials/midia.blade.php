{{--
    Anexo dentro da bolha. 🔴 Tem GÊMEO em `public/js/whatsapp.js` (`renderMidia`), porque a
    thread é redesenhada no cliente ao trocar de conversa e ao chegar mensagem pelo SSE — mudou a
    marcação aqui, mude lá. Mesmo acordo da topbar.

    Nada aqui busca binário: a miniatura é o `jpegThumbnail` que o WhatsApp embute no payload, e a
    URL só é chamada quando o agente clica (ver WhatsappController::midia()).
--}}
@php
    $rotulo = $midia['nome'];
    $tamanho = $midia['tamanho'] ? \Illuminate\Support\Number::fileSize($midia['tamanho'], 1) : null;
    $duracao = $midia['duracao'] ? sprintf('%d:%02d', intdiv($midia['duracao'], 60), $midia['duracao'] % 60) : null;
    $secundario = $minha ? 'text-white/70' : 'text-gray-500';
@endphp

@if(in_array($midia['tipo'], ['image', 'video', 'sticker'], true))
    <a href="{{ $midia['url'] }}" target="_blank" rel="noopener" class="block mb-1" title="Abrir {{ $rotulo }}">
        @if($midia['miniatura'])
            <img src="{{ $midia['miniatura'] }}" alt="{{ $rotulo }}" class="rounded max-h-48 w-auto">
        @else
            {{-- Sem miniatura no payload: caixa clicável, e não um <img> apontando pra rota —
                 apontar traria o original inteiro só pra desenhar a bolha. --}}
            <span class="flex items-center gap-2 rounded px-2 py-3 {{ $minha ? 'bg-white/15' : 'bg-white' }}">
                <span aria-hidden="true">{{ $midia['tipo'] === 'video' ? '🎬' : '🖼️' }}</span>
                <span class="font-semibold">Abrir {{ $midia['tipo'] === 'video' ? 'vídeo' : 'imagem' }}</span>
            </span>
        @endif
    </a>
    @if($midia['tipo'] === 'video' && $duracao)
        <p class="text-sm {{ $secundario }} mb-0.5">🎬 {{ $duracao }}</p>
    @endif

@elseif($midia['tipo'] === 'audio')
    {{-- O <audio> nasce SEM src: montá-lo com a URL faria o navegador buscar o arquivo ao pintar
         a thread, e uma conversa com 26 áudios baixaria os 26. O JS injeta o src no play. --}}
    <div class="wa-audio mb-1" data-midia-url="{{ $midia['url'] }}">
        <button type="button" class="wa-audio-play flex items-center gap-2 rounded px-2.5 py-1.5 font-semibold cursor-pointer border-0 {{ $minha ? 'bg-white/15 text-white' : 'bg-white text-gray-900' }}">
            <span aria-hidden="true">▶</span>
            <span>Ouvir{{ $duracao ? ' · '.$duracao : '' }}</span>
        </button>
    </div>

@else
    <a href="{{ $midia['url'] }}" class="flex items-center gap-2 rounded px-2.5 py-2 mb-1 no-underline {{ $minha ? 'bg-white/15 text-white' : 'bg-white text-gray-900' }}"
       title="Baixar {{ $rotulo }}">
        <span aria-hidden="true">📄</span>
        <span class="min-w-0">
            <span class="block font-semibold truncate">{{ $rotulo }}</span>
            @if($tamanho)
                <span class="block text-sm {{ $secundario }}">{{ $tamanho }}</span>
            @endif
        </span>
    </a>
@endif
