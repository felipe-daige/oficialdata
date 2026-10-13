{{-- /app/matricula/leituras/{id} — página da leitura da matrícula (docs/produtos/leitura-matricula.md).
     O conteúdo é o mesmo card que aparece no resultado da consulta. --}}
<div class="mx-auto max-w-4xl px-4 py-6 sm:px-6">
    <h1 class="text-2xl font-bold" style="color: var(--ui-text)">Leitura da matrícula</h1>
    @if($leitura->resultado?->consulta_lote_id)
        <p class="mt-1 text-sm" style="color: var(--ui-text-muted)">
            Do resultado da <a href="{{ route('app.consulta.lote.show', $leitura->resultado->consulta_lote_id) }}" data-link style="color: var(--ui-action)">consulta #{{ $leitura->resultado->consulta_lote_id }}</a>.
        </p>
    @endif
    @include('autenticado.consulta.partials._leitura-matricula', ['leitura' => $leitura])
</div>
