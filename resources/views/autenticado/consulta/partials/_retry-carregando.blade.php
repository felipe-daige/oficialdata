{{-- Estado de carregamento do modal de reconsulta: spinner + esqueleto com a forma do card que vem,
     para a caixa não pular de tamanho quando o conteúdo chega. --}}
<div class="p-4 sm:p-5 space-y-4" role="status">
    <div class="flex items-center justify-center gap-3 py-3">
        <span class="inline-block w-5 h-5 rounded-full animate-spin"
              style="border: 2px solid var(--ui-border-soft); border-top-color: var(--ui-action)"></span>
        <span class="text-sm text-gray-600">Carregando fontes com falha…</span>
    </div>
    <div class="animate-pulse space-y-3" aria-hidden="true">
        <div class="h-12 rounded bg-gray-100"></div>
        <div class="rounded border border-gray-200 overflow-hidden">
            <div class="flex justify-between gap-3 px-3 py-3 bg-gray-50">
                <div class="h-3.5 rounded bg-gray-200" style="width: 40%"></div>
                <div class="h-3.5 w-16 rounded bg-gray-200"></div>
            </div>
            <div class="px-3 py-3"><div class="h-3 rounded bg-gray-100" style="width: 60%"></div></div>
        </div>
    </div>
    <span class="sr-only">Carregando</span>
</div>
