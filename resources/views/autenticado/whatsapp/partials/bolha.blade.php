@php
    $minha = $m->direcao === 'enviada';
    // Metadados vêm do `payload` — nenhuma ida à Evolution para desenhar a thread.
    $midia = \App\Http\Controllers\Dashboard\WhatsappController::midiaDe($m);
@endphp
<div class="flex {{ $minha ? 'justify-end' : 'justify-start' }}">
    <div class="max-w-[75%] rounded-lg px-3 py-2 text-sm {{ $minha ? 'text-white' : 'bg-gray-100 text-gray-900' }}"
         @if($minha) style="background-color:#15803d" @endif>
        @if($midia)
            @include('autenticado.whatsapp.partials.midia', ['midia' => $midia, 'minha' => $minha])
        @elseif($m->tipo !== 'text')
            <p class="italic {{ $minha ? 'text-white/80' : 'text-gray-500' }} text-sm mb-0.5">[{{ $m->tipo }}]</p>
        @endif
        @if(filled($m->corpo) || ! $midia)
            <p class="whitespace-pre-wrap break-words">{{ $m->corpo ?: '-' }}</p>
        @endif
        <p class="text-sm mt-0.5 {{ $minha ? 'text-white/70' : 'text-gray-400' }}">{{ $m->created_at->timezone('America/Sao_Paulo')->format('d/m H:i') }}</p>
    </div>
</div>
