<header id="studioHeader">
    <div class="studioBar">
        <div id="studioHeading" aria-live="polite">{{ $slot }}</div>
        <div id="studioActions">{{ $actions ?? '' }}</div>
        <button type="button" id="theme" title="Alternar tema" aria-label="Alternar tema"></button>
    </div>
</header>
