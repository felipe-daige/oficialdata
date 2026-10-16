{{-- Header compartilhado: plano e cotas visíveis, saldo e ações. docs/plataforma/topbar.md --}}
<header class="topbar" data-topbar>
    <div class="topbar__contexto">
        @include('autenticado.partials.topbar-plano-conteudo', ['planoNome' => $topbarPlano ?? 'Gratuito'])
    </div>
    @if(\App\Support\Marca::temHostApi())
        <form method="POST" action="{{ \App\Support\Marca::url('/app/espacos') }}" class="topbar__troca-espaco">
            @csrf
            <input type="hidden" name="espaco" value="api">
            <button type="submit" class="topbar__espaco-api" aria-label="Trocar para o espaço API">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m8 8-4 4 4 4m8-8 4 4-4 4m-3-10-2 20"/></svg>
                Espaço API
                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M7 17 17 7M7 7h10v10"/></svg>
            </button>
        </form>
        <style>
            .topbar__troca-espaco { flex: 0 0 auto; margin: 0 12px 0 0; }
            .topbar__espaco-api { display: inline-flex; align-items: center; justify-content: center; gap: 9px; min-height: 44px; padding: 9px 14px; border: 1px solid var(--ui-border); border-radius: 7px; color: var(--ui-action); background: var(--ui-surface); font: 600 14px/1.4 var(--font-sans); cursor: pointer; white-space: nowrap; }
            .topbar__espaco-api:hover { background: var(--ui-tint-action-bg); border-color: var(--ui-action); }
            .topbar__espaco-api:focus-visible { outline: 2px solid var(--ui-action); outline-offset: 3px; }
            @media (max-width: 767px) { .topbar__troca-espaco { display: none; } }
        </style>
    @endif
    @include('autenticado.partials.topbar-acoes')
    @include('autenticado.partials.aviso-cadastro')
</header>
