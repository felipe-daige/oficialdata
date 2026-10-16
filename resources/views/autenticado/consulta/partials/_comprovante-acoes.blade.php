@php
    $comprovantes = collect($comprovantes ?? []);
    $posicao = $posicao ?? 'resultado-final';
    $ehExpansao = $posicao === 'expansao';
    $ehResultadoFinal = $posicao === 'resultado-final';
@endphp

@if($comprovantes->isNotEmpty())
    <div @class([
        'flex w-full flex-col gap-2',
        'mb-4 border-b border-gray-200 pb-4 sm:flex-row sm:items-center sm:gap-3' => $ehExpansao,
        'mt-4 border-t border-gray-200 pt-4 sm:flex-row sm:items-center sm:gap-3' => $ehResultadoFinal,
    ])
         aria-label="Comprovantes da consulta"
         data-comprovante-posicao="{{ $posicao }}">
        @if($ehExpansao || $ehResultadoFinal)
            <div class="min-w-0">
                <p class="text-sm font-semibold text-gray-900">Comprovante dos resultados exibidos</p>
            </div>
        @endif

        <div @class([
            'flex w-full flex-col gap-2',
            'sm:w-auto sm:shrink-0' => $ehExpansao || $ehResultadoFinal,
        ])>
            @foreach($comprovantes as $comprovante)
                @php
                    $comprovantePath = parse_url($comprovante['comprovante_url'], PHP_URL_PATH) ?: '';
                    $comprovanteLocal = str_starts_with($comprovantePath, '/app/consulta/resultado/');
                    $rotuloComprovante = $comprovantes->count() === 1
                        ? 'Ver comprovante oficial'
                        : 'Ver comprovante — '.$comprovante['titulo'];
                @endphp
                <a href="{{ $comprovante['comprovante_url'] }}{{ $comprovanteLocal ? '?preview=1' : '' }}"
                   target="_blank" rel="noopener noreferrer"
                   @if($comprovanteLocal)
                       data-preview-url="{{ $comprovante['comprovante_url'] }}?preview=1"
                       data-download-url="{{ $comprovante['comprovante_url'] }}"
                       data-preview-nome="{{ $comprovante['titulo'] }}"
                       onclick="return window.abrirPreviewArquivo ? window.abrirPreviewArquivo(event, this) : true"
                   @endif
                   class="auth-control inline-flex w-full items-center justify-center gap-2 rounded px-4 text-center font-semibold text-white transition-opacity hover:opacity-90 sm:w-auto sm:max-w-sm"
                   style="background-color:var(--ui-action)">
                    <svg class="h-4 w-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/>
                    </svg>
                    {{ $rotuloComprovante }}
                </a>
                @if($comprovanteLocal)
                    @include('autenticado.consulta.partials._matricula-copia-leitura', [
                        'fonteMatricula' => basename($comprovantePath),
                        'urlMatricula' => $comprovante['comprovante_url'],
                    ])
                @endif
            @endforeach
        </div>
    </div>
@endif
