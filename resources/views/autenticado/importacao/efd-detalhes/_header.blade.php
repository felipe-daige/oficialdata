{{-- Header --}}
@php
    $isSped = false;
    $spedPeriodo = '';
    $spedHash = '';
    if ($importacao->filename && str_contains($importacao->filename, '|')) {
        $parts = explode('|', $importacao->filename);
        if (count($parts) >= 3) {
            $isSped = true;
            $spedPeriodo = trim($parts[1]);
            $rawHash = trim($parts[2]);
            $spedHash = str_replace('.txt', '', $rawHash);
        }
    }

    $isPisCofins = $importacao->tipo_efd === 'efd-contrib' || str_contains(strtolower($importacao->tipo_efd ?? ''), 'pis');
    $tipoLabel = $isPisCofins ? 'EFD PIS/COFINS' : 'EFD ICMS/IPI';
    $mostrarNovaImportacao = ! ($emProcessamento ?? in_array($importacao->status, ['processando', 'pendente'], true));
@endphp

<div class="mb-4 sm:mb-6 flex flex-col gap-3 lg:flex-row lg:items-start lg:justify-between">
    <div class="min-w-0">
        <a href="/app/importacao/efd" data-link id="btn-voltar-topo" class="inline-flex items-center gap-2 text-xs text-gray-600 hover:text-gray-900 hover:underline mb-3">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/>
            </svg>
            Voltar para importações
        </a>
        <h1 class="text-lg sm:text-xl font-bold text-gray-900 uppercase tracking-wide">
            Detalhe da Importação {{ $tipoLabel }}
        </h1>
        <p class="text-xs text-gray-500 mt-1">Acompanhe o processamento do arquivo SPED e consulte o resultado consolidado da extração fiscal nesta página.</p>
    </div>

    <div class="flex flex-wrap items-center gap-2 lg:justify-end">
            @if($isSped && $spedPeriodo)
                <span class="whitespace-nowrap px-2 py-0.5 rounded text-[10px] font-bold uppercase tracking-wide text-white" style="background-color: #374151">
                    {{ $spedPeriodo }}
                </span>
            @endif
            <span class="whitespace-nowrap px-2 py-0.5 rounded text-[10px] font-bold uppercase tracking-wide text-white" style="{{ $tipoStyle }}">
                {{ $tipoLabel }}
            </span>
            <span class="whitespace-nowrap px-2 py-0.5 rounded text-[10px] font-bold uppercase tracking-wide text-white" style="{{ $badgeStyle }}">
                {{ $badgeLabel }}
            </span>
    </div>
</div>

@if($mostrarNovaImportacao || ! $emProcessamento)
    <x-proximos-passos
        class="mb-4"
        titulo="Ações da importação"
        descricao="Inicie outro arquivo, exporte este resultado ou gerencie a importação."
        data-efd-importacao-acoes
    >
        @if($mostrarNovaImportacao)
            <a href="/app/importacao/efd" data-link
               class="auth-control inline-flex w-full items-center justify-center gap-2 whitespace-nowrap rounded font-semibold text-white transition-opacity hover:opacity-90 xl:w-auto"
               style="background-color: var(--ui-action)">
                <svg class="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 5v14m-7-7h14" />
                </svg>
                <span>Nova importação</span>
            </a>
        @endif

        @if(! $emProcessamento)
            <button type="button" data-exportar-planilha
                    class="auth-control inline-flex w-full items-center justify-center gap-2 whitespace-nowrap rounded border bg-white font-medium transition-colors hover:bg-gray-50 xl:w-auto"
                    style="border-color: var(--ui-tint-action-border); color: var(--ui-action)">
                <svg class="h-4 w-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 16.5v2.25A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75V16.5M16.5 12 12 16.5m0 0L7.5 12m4.5 4.5V3" />
                </svg>
                <span>Exportar planilha</span>
            </button>

            <x-slot:perigo>
                <button type="button"
                        data-excluir-importacao="{{ $importacao->id }}"
                        data-filename="{{ $importacao->filename }}"
                        data-redirect="/app/importacao/historico"
                        class="auth-control inline-flex w-full items-center justify-center gap-2 whitespace-nowrap rounded border border-red-300 bg-white font-medium text-red-600 transition-colors hover:bg-red-50 sm:w-auto">
                    <svg class="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M3 6h18M8 6V4h8v2m-9 0 1 14h8l1-14M10 10v6m4-6v6" />
                    </svg>
                    <span>Excluir importação</span>
                </button>
            </x-slot:perigo>
        @endif
    </x-proximos-passos>
@endif
