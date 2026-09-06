{{-- Card canônico de Cliente/Participante no detalhe de documento fiscal.
     O corpo usa <x-dados-tabela>; todos os chamadores devem enviar o mesmo contrato de campos
     quando as entidades forem comparadas lado a lado. --}}
@props([
    'titulo',
    'nome',
    'href' => null,
    'descricao' => null,
    'campos' => [],
    'situacao' => null,
    'situacaoHex' => '#9ca3af',
    'papel' => null,
    'papelHex' => '#1d4ed8',
])
@php
    $situacaoLabel = trim((string) $situacao) ?: 'Situação não informada';
@endphp

<article {{ $attributes->merge(['class' => 'h-full bg-white rounded border border-gray-300 overflow-hidden flex flex-col']) }} data-parte-operacao-card>
    <div class="bg-gray-50 px-4 py-3 border-b border-gray-200 flex flex-wrap items-center justify-between gap-2">
        <span class="text-sm font-semibold text-gray-500">{{ $titulo }}</span>
        @if($papel)
            <span class="whitespace-nowrap px-2 py-0.5 rounded text-sm font-semibold text-white"
                  style="background-color: {{ $papelHex }}">{{ $papel }}</span>
        @endif
    </div>

    <div class="p-4 flex-1">
        @if($href)
            <a href="{{ $href }}" data-link
               class="block text-lg font-semibold leading-relaxed text-gray-900 [overflow-wrap:anywhere] hover:text-gray-600 hover:underline">
                {{ $nome ?: '—' }}
            </a>
        @else
            <p class="text-lg font-semibold leading-relaxed text-gray-900 [overflow-wrap:anywhere]">
                {{ $nome ?: '—' }}
            </p>
        @endif

        <p class="mt-1 text-sm leading-relaxed text-gray-500 [overflow-wrap:anywhere]">
            {{ $descricao ?: 'Nome fantasia não informado' }}
        </p>

        <div class="mt-3 flex flex-wrap items-center">
            <span class="px-2 py-1 rounded text-sm font-semibold text-white [overflow-wrap:anywhere]"
                  style="background-color: {{ $situacaoHex }}">{{ $situacaoLabel }}</span>
        </div>

        <x-dados-tabela :campos="$campos" class="mt-4" />
    </div>

    <div class="min-h-[44px] border-t border-gray-200 bg-gray-50 px-4 py-3 flex items-center justify-end">
        @if($href)
            <a href="{{ $href }}" data-link class="text-sm font-semibold text-gray-600 hover:text-gray-900 hover:underline">
                Abrir cadastro completo →
            </a>
        @else
            <span class="text-sm font-medium text-gray-500">Perfil cadastral não disponível</span>
        @endif
    </div>
</article>
