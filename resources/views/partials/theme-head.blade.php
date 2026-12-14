{{--
    Tema antes da primeira pintura. O script é intencionalmente inline e vem antes do CSS:
    carregar a preferência depois do bundle produziria um clarão branco no modo escuro.

    Claro e escuro estão disponíveis para todos, inclusive visitantes, em qualquer host.
    Sem preferência salva, acompanha o tema do sistema operacional.
--}}
<meta name="color-scheme" content="light dark">
<script>
    (function () {
        var root = document.documentElement;
        var theme = null;
        var saved = null;
        try {
            saved = window.localStorage.getItem('oficialdata-theme');
            if (saved === 'light' || saved === 'dark') theme = saved;
        } catch (_) {}
        theme = theme || (window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light');
        root.dataset.theme = theme;
        // Presença só no escuro: ver `[data-tema-escuro]` em resources/css/dark-theme.css.
        if (theme === 'dark') root.setAttribute('data-tema-escuro', ''); else root.removeAttribute('data-tema-escuro');
        root.dataset.themePreference = saved || 'system';
        root.style.colorScheme = theme;
    })();
</script>
<script src="{{ $themeScriptUrl ?? asset('js/theme.js') }}?v={{ filemtime(public_path('js/theme.js')) }}" defer></script>
<style>
    html[data-theme-reveal]::view-transition { pointer-events: none; }
    html[data-theme-reveal]::view-transition-old(root),
    html[data-theme-reveal]::view-transition-new(root) {
        animation: none;
        mix-blend-mode: normal;
    }
    @media (prefers-reduced-motion: no-preference) {
        html[data-theme-reveal]::view-transition-new(root) {
            animation: od-theme-reveal 400ms cubic-bezier(.22, .61, .36, 1) both;
        }
    }
    @keyframes od-theme-reveal {
        from { clip-path: circle(0 at var(--theme-origin)); }
        to { clip-path: circle(var(--theme-radius) at var(--theme-origin)); }
    }
</style>
