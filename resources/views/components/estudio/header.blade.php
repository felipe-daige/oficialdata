<header id="studioHeader">
    <div class="studioBar">
        <nav id="studioHeading" aria-label="Caminho de navegação" aria-live="polite">
            <a class="studioHome" href="/app/investigacao/estudio#inicio">Início</a>
            {{ $slot }}
        </nav>
        <button type="button" id="buscarNoEstudio" aria-label="Buscar nas Pessoas" aria-haspopup="dialog"
            aria-keyshortcuts="Control+k Meta+k" title="Buscar nas Pessoas" hidden></button>
        <div id="studioActions">{{ $actions ?? '' }}</div>
        <button type="button" id="theme" title="Alternar tema" aria-label="Alternar tema"></button>
    </div>
</header>
