<div class="catalogo-eixo catalogo-eixo-categoria mt-3 rounded-lg border border-gray-300 bg-white p-2.5 sm:p-3">
    <div class="flex flex-col gap-2 sm:flex-row sm:items-start sm:gap-3">
        <span class="catalogo-eixo-titulo flex-shrink-0 text-sm font-bold text-gray-600 sm:w-20 sm:pt-2.5">{{ $tituloCategorias }}</span>
        <div id="catalogo-categorias" class="catalogo-chip-scroll -mx-2.5 flex min-w-0 flex-1 flex-nowrap gap-2 overflow-x-auto px-2.5 pb-1 sm:mx-0 sm:flex-wrap sm:overflow-visible sm:px-0 sm:pb-0">
            @foreach(['' => ['label' => 'Todas', 'fontes' => []]] + $gruposFontes as $chaveGrupo => $grupo)
                <button type="button" class="catalogo-chip cat-chip inline-flex flex-shrink-0 grow items-center justify-center gap-1.5 rounded-md border px-3 py-2 text-sm font-semibold transition" data-grupo="{{ $chaveGrupo }}" aria-pressed="{{ $chaveGrupo === '' ? 'true' : 'false' }}">
                    <svg data-categoria-icone class="h-3.5 w-3.5 flex-shrink-0" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="{{ $iconeCategoria($chaveGrupo) }}"/></svg>
                    {{ $grupo['label'] }} <span class="cat-chip-contagem text-sm font-bold opacity-70">{{ $chaveGrupo === '' ? $totalCatalogo : count($grupo['fontes']) }}</span>
                </button>
            @endforeach
            {{-- O espaçador impede que a última linha do filtro tradicional infle os chips. --}}
            <span aria-hidden="true" class="pointer-events-none" style="flex:9999 1 0;height:0"></span>
        </div>
    </div>
</div>
