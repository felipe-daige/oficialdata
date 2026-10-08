{{-- Comprovantes das consultas que um relatório rodou. Já vão anexados ao PDF; ficam aqui para quem
     quiser um deles avulso. Monta: App\Services\Arquivos\AgrupadorRelatorios. --}}
@php($filhosRel = $arquivo['relatorio']['filhos'] ?? [])
@if($filhosRel !== [])
    <details class="mt-1 text-sm">
        <summary class="cursor-pointer select-none font-medium text-gray-600 hover:text-gray-900">
            {{ count($filhosRel) }} {{ count($filhosRel) === 1 ? 'certidão ou comprovante' : 'certidões e comprovantes' }} deste relatório
        </summary>
        <ul class="mt-1 space-y-1 border-l-2 border-gray-200 pl-3">
            @foreach($filhosRel as $filho)
                <li class="flex min-w-0 items-center gap-2">
                    @if($filho['previewavel'])
                        <a href="{{ route('app.arquivos.preview', $filho['id']) }}" target="_blank" rel="noopener"
                           data-preview-url="{{ route('app.arquivos.preview', $filho['id']) }}"
                           data-preview-nome="{{ $filho['nome'] }}"
                           data-download-url="{{ route('app.arquivos.download', $filho['id']) }}"
                           onclick="return window.abrirPreviewArquivo ? window.abrirPreviewArquivo(event, this) : true"
                           class="min-w-0 flex-1 truncate hover:underline" style="color: var(--ui-action)" title="{{ $filho['origem_ref'] ?? $filho['nome'] }}">{{ $filho['origem_ref'] ?? $filho['nome'] }}</a>
                    @else
                        <span class="min-w-0 flex-1 truncate text-gray-700" title="{{ $filho['nome'] }}">{{ $filho['origem_ref'] ?? $filho['nome'] }}</span>
                    @endif
                    <span class="shrink-0 text-gray-500">{{ $filho['tamanho_formatado'] }}</span>
                    <a href="{{ route('app.arquivos.download', $filho['id']) }}" class="shrink-0 font-medium text-gray-600 hover:text-gray-900 hover:underline" aria-label="Baixar {{ $filho['nome'] }}">Baixar</a>
                </li>
            @endforeach
        </ul>
    </details>
@endif
