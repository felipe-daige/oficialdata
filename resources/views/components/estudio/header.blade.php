<header id="studioHeader">
    <div class="studioBar">
        <nav id="studioHeading" aria-label="Caminho de navegação" aria-live="polite">
            <a class="studioHome" href="/app/investigacao/estudio#inicio">Início</a>
            {{ $slot }}
        </nav>
        <div id="studioActions">{{ $actions ?? '' }}</div>
        <button type="button" id="theme" title="Alternar tema" aria-label="Alternar tema"></button>
    </div>
</header>
