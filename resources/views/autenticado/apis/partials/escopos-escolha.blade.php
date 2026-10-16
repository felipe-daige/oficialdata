@php
    /**
     * Caixas de escolha das APIs de um token — a MESMA na emissão e na edição (2026-10-16).
     *
     * `data-escopos-grupo` delimita o "Marcar todas"/"Limpar" e o eco de contagem: com o modal de
     * edição de cada token na página, um seletor solto no documento marcaria os de todos.
     *
     * @var array<string, array<string, mixed>> $escoposDisponiveis
     * @var array<string, array{0: string, 1: string, 2: string}> $seloEstado
     * @var list<string> $marcados
     */
@endphp
<div data-escopos-grupo>
<div class="grid gap-2 sm:grid-cols-2">
    @foreach ($escoposDisponiveis as $chave => $meta)
        @php [$rotulo, $cor, $fundo] = $seloEstado[$meta['estado']] ?? ['—', '#374151', '#f3f4f6']; @endphp
        {{-- O card inteiro é o alvo de clique e o checkbox vive escondido: aparece
             o RESULTADO da escolha (borda navy + fundo claro + selo). O `@supports`
             devolve o checkbox onde `:has()` não existir. --}}
        <label class="api-escopo relative flex flex-col gap-1.5 border rounded px-3 py-2.5 cursor-pointer border-gray-200 hover:bg-gray-50">
            <input type="checkbox" name="escopos[]" value="{{ $chave }}" class="api-escopo__check"
                   @checked(in_array($chave, $marcados, true))>
            <span class="api-escopo__selo" aria-hidden="true">
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="#ffffff"
                     stroke-width="3" stroke-linecap="round" stroke-linejoin="round" class="w-2.5 h-2.5"><path d="m4.5 12.5 5 5 10-11"/></svg>
            </span>
            <span class="flex items-start justify-between gap-2">
                <span class="text-sm font-semibold text-gray-900 leading-snug">{{ $meta['nome'] }}</span>
                <span class="text-sm font-semibold px-1.5 py-0.5 rounded shrink-0"
                      style="color: {{ $cor }}; background-color: {{ $fundo }};">{{ $rotulo }}</span>
            </span>
            <span class="block text-sm font-mono text-gray-500 break-words">{{ $chave }}</span>
            @if ($meta['sensivel'] ?? false)
                <span class="block text-sm font-semibold" style="color: var(--ui-tint-amber-text);">
                    Exige <code class="font-mono">finalidade</code> em cada chamada
                </span>
            @endif
        </label>
    @endforeach
</div>
<div class="flex flex-wrap items-center gap-2 mt-2">
    <button type="button" data-escopos-acao="todos" class="tk-link" style="color: var(--ui-action);">Marcar todas</button>
    <span style="color: var(--ui-text-faint);">·</span>
    <button type="button" data-escopos-acao="nenhum" class="tk-link" style="color: var(--ui-action);">Limpar</button>
    <span class="tk-nota" data-escopos-eco></span>
</div>
</div>
