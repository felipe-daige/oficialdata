<header id="studioHeader">
    <div class="studioBar">
        <nav id="studioHeading" aria-label="Caminho de navegação" aria-live="polite">
            <a class="studioHome" href="/app/investigacao/estudio#inicio">Início</a>
            {{ $slot }}
        </nav>
        <button type="button" id="buscarNoEstudio" aria-label="Buscar nas Pessoas" aria-haspopup="dialog"
            aria-keyshortcuts="Control+k Meta+k" title="Buscar nas Pessoas" hidden></button>
        <div id="studioActions">{{ $actions ?? '' }}</div>
        <a class="odBotao" id="studioSuporte" href="/app/investigacao/estudio#conta/suporte" aria-label="Suporte">
            <svg viewBox="0 0 24 24" aria-hidden="true">
                <circle cx="12" cy="12" r="9"/>
                <path d="M9 9a3 3 0 1 1 4.5 2.6Q12 12.4 12 14m0 3h.01"/>
            </svg>
            <span>Suporte</span>
            <span class="odContador" data-respondemos="{{ \App\Models\SuporteAtendimento::where('user_id', auth()->id())->where('status', \App\Models\SuporteAtendimento::RESPONDEMOS)->count() }}" hidden></span>
        </a>
        <button type="button" id="theme" title="Alternar tema" aria-label="Alternar tema"></button>
    </div>
</header>
