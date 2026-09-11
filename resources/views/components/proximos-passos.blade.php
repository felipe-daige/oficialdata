@props([
    'titulo' => 'Próximos passos',
    'descricao' => null,
    'rotuloPerigo' => 'Ação permanente',
])

{{-- Barra responsiva para decisões de uma tela de detalhe/resultado.
     Celular: uma ação por linha. Tablet: grade 2 × 2. Desktop largo: fila horizontal.
     Ações destrutivas vivem no slot `perigo`, separadas das ações de continuidade. --}}
<section
    {{ $attributes->merge(['class' => 'rounded-lg border border-gray-200 bg-white p-3 shadow-sm sm:p-4']) }}
    data-proximos-passos
>
    <div class="flex flex-col gap-3 xl:flex-row xl:items-center xl:justify-between">
        <div class="min-w-0">
            <h2 class="text-sm font-semibold text-gray-900">{{ $titulo }}</h2>
            @if($descricao)
                <p class="mt-0.5 text-sm leading-relaxed text-gray-500">{{ $descricao }}</p>
            @endif
        </div>

        <div class="grid w-full grid-cols-1 gap-2 sm:grid-cols-2 xl:w-auto xl:grid-flow-col xl:grid-cols-none" data-proximos-passos-acoes>
            {{ $slot }}
        </div>
    </div>

    @isset($perigo)
        <div class="mt-3 flex flex-col gap-2 border-t border-gray-200 pt-3 sm:flex-row sm:items-center sm:justify-between">
            <p class="text-sm font-medium text-gray-500">{{ $rotuloPerigo }}</p>
            <div class="w-full sm:w-auto" data-proximos-passos-perigo>
                {{ $perigo }}
            </div>
        </div>
    @endisset
</section>
