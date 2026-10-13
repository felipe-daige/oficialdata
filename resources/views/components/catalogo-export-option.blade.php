@props([
    'format' => 'pdf',
    'path',
    'descricao' => null,
    'modalId' => 'modal-exportar-catalogo',
    'overlay' => 'download-overlay-catalogo',
])

@php
    // Modal compartilhado e bloqueio de repetição gerenciados por window.Downloads.
    $labels = ['pdf' => 'PDF', 'xlsx' => 'Planilha Excel (.xlsx)', 'csv' => 'Planilha CSV (.csv)'];
    $label = $labels[$format] ?? strtoupper((string) $format);

    $diferencas = [
        'pdf' => 'Documento pronto para ler, imprimir e enviar ao cliente. Não é editável.',
        'xlsx' => 'Abre no Excel/Google Sheets já formatado, com abas e valores numéricos — dá para somar, filtrar e pivotar.',
        'csv' => 'ZIP com uma tabela por arquivo, texto puro. Universal: abre em qualquer sistema.',
    ];
    $diferenca = $diferencas[$format] ?? null;

    $tintas = ['pdf' => '#b91c1c', 'xlsx' => '#047857', 'csv' => '#1d4ed8'];
    $tinta = $tintas[$format] ?? '#374151';

    $icones = [
        'pdf' => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M14 3v4a1 1 0 001 1h4M9 13h6M9 17h4"/>'
            .'<path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M19 8.5V19a2 2 0 01-2 2H7a2 2 0 01-2-2V5a2 2 0 012-2h6.5L19 8.5z"/>',
        'xlsx' => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M4 5a2 2 0 012-2h12a2 2 0 012 2v14a2 2 0 01-2 2H6a2 2 0 01-2-2V5z"/>'
            .'<path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M4 9h16M4 15h16M10 3v18"/>',
        'csv' => '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M4 5a2 2 0 012-2h12a2 2 0 012 2v14a2 2 0 01-2 2H6a2 2 0 01-2-2V5z"/>'
            .'<path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M8 8h8M8 12h8M8 16h5"/>',
    ];
    $iconePath = $icones[$format] ?? $icones['pdf'];

    // JS: fecha o modal, monta a URL a partir de location.search (limpa page/download_token
    // antigos); o gerenciador compartilha modal, iframe e sinal por requisição.
    $js = "(function(btn){"
        . "document.getElementById('".addslashes($modalId)."').classList.add('hidden');"
        . "var sp=new URLSearchParams(window.location.search);"
        . "sp.delete('page');sp.delete('download_token');"
        . "var u='".addslashes($path)."?'+sp.toString();"
        . "window.Downloads.download(u,{button:btn});"
        . "})(this)";

    $icon = '<svg class="w-5 h-5 shrink-0" fill="none" stroke="'.$tinta.'" viewBox="0 0 24 24" aria-hidden="true">'.$iconePath.'</svg>';
@endphp

<button type="button" data-export-option="{{ $format }}" onclick="{{ $js }}"
    {{ $attributes->merge(['class' => 'flex w-full items-start gap-3 rounded border border-gray-300 px-4 py-3 text-left transition-colors hover:bg-gray-50']) }}>
    <span class="mt-0.5 shrink-0">{!! $icon !!}</span>
    <span class="min-w-0">
        <span class="block text-sm font-semibold text-gray-900">{{ $label }}</span>
        @if ($descricao)
            <span class="block text-sm text-gray-600">{{ $descricao }}</span>
        @endif
        @if ($diferenca)
            <span class="mt-0.5 block text-sm leading-snug text-gray-500">{{ $diferenca }}</span>
        @endif
    </span>
</button>
