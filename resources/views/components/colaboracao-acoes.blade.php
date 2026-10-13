@props(['tipo', 'id'])
@if(isset($accountContext) && $accountContext->permits('tarefas') && $id)
    @php($colabQuery = ['origem_tipo' => $tipo, 'origem_id' => $id])
    <div {{ $attributes->class(['flex flex-wrap items-center gap-2']) }}>
        @unless($accountContext->isReadOnly())
            <a href="/app/tarefas/nova?{{ http_build_query($colabQuery + ['tipo' => 'conversa']) }}" data-link class="auth-control inline-flex items-center justify-center rounded border px-3 text-sm font-medium" style="border-color:var(--ui-border-soft);background-color:var(--ui-surface);color:var(--ui-text)">Conversar com a equipe</a>
            <a href="/app/tarefas/nova?{{ http_build_query($colabQuery + ['tipo' => 'tarefa']) }}" data-link class="auth-control inline-flex items-center justify-center rounded border px-3 text-sm font-medium" style="border-color:var(--ui-border-soft);background-color:var(--ui-surface);color:var(--ui-text)">Criar tarefa</a>
        @endunless
        <a href="/app/tarefas?{{ http_build_query($colabQuery + ['aba' => 'equipe', 'status' => 'todas']) }}" data-link class="auth-control inline-flex items-center justify-center rounded px-3 text-sm font-medium" style="color:var(--ui-text-muted)">Ver tarefas e conversas</a>
    </div>
@endif
