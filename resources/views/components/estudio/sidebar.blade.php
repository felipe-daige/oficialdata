<button type="button" id="menu" aria-label="Abrir menu" aria-controls="rail" aria-expanded="false"></button>
<button type="button" id="railShade" aria-label="Fechar menu" tabindex="-1"></button>
<aside id="rail" data-alertas="{{ app(\App\Services\Estudio\AlertasEstudio::class)->contagens(auth()->id(), app(\App\Support\AccountContext::class))['tudo'] }}" aria-label="OficialData" {{ \App\Services\Relatorios\RelatorioPedidoService::conhecerLiberado(auth()->user()) ? new \Illuminate\Support\HtmlString('data-conhecer-folha="/css/estudio-conhecer.css?v='.filemtime(public_path('css/estudio-conhecer.css')).'"') : '' }}>
    <button id="brand" title="Expandir menu">
        <img src="/binary_files/logo/oficialdata-simbolo-escuro.svg" alt="OficialData">
        <strong>OficialData</strong>
    </button>
    <button type="button" id="railPin" aria-label="Fixar menu" aria-pressed="false">
        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M9 4h6l1 8 3 3v1H5v-1l3-3zM7 4h10M12 16v5"/></svg>
    </button>
    <div class="studioLinks">
        <nav id="routes" aria-label="Estúdio"></nav>
        <nav class="accountLinks" aria-label="Minha conta">
            @if (!isset($accountContext) || $accountContext->permits('tarefas'))
                <a href="/app/tarefas?estudio=1" title="Tarefas">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="3" width="18" height="18" rx="4"/><path d="m7 12 3 3 7-7"/></svg>
                    <span>Tarefas</span>
                </a>
            @endif
            @if (!isset($accountContext) || $accountContext->canManageTeam())
                <a href="/app/perfil/equipe?estudio=1" title="Equipe">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="9" cy="8" r="4"/><path d="M2 21v-2a7 5 0 0 1 14 0v2M16 5a3 3 0 0 1 0 6m2 4q4 1 4 6"/></svg>
                    <span>Equipe</span>
                </a>
            @endif
            @if (!isset($accountContext) || $accountContext->isOwner())
                <a href="/app/planos?estudio=1" title="Planos e Preços">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="2" y="5" width="20" height="14" rx="3"/><path d="M2 10h20M6 15h4"/></svg>
                    <span>Planos e Preços</span>
                </a>
            @endif
            <a href="/app/dashboard" title="Versão atual" id="back"></a>
        </nav>
    </div>
    <footer>
        @if (!isset($accountContext) || $accountContext->isOwner())
            <x-franquia-consumo variante="estudio" :usuario="auth()->user()->accountOwner()" />
        @endif
        <a class="studioProfile" href="/app/investigacao/estudio#conta" aria-label="Meu perfil" title="Meu perfil">
            <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="7.5" r="3.75"/><path d="M4.5 20a7.5 5 0 0 1 15 0"/></svg>
            <span>Meu perfil</span>
        </a>
        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <button type="submit" id="studioLogout" aria-label="Sair da conta" title="Sair da conta">
                <span>Sair</span>
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M10 4H6a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h4m6-4 4-4-4-4m4 4H9"/></svg>
            </button>
        </form>
    </footer>
</aside>
