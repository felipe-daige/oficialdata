/*
 * Tema global da OficialData.
 *
 * O bootstrap que evita o flash de tema fica inline no <head> (partials/theme-head).
 * Este arquivo cuida da interação, persistência e sincronização entre abas.
 */
(function () {
    'use strict';

    const STORAGE_KEY = 'oficialdata-theme';
    const root = document.documentElement;
    const systemTheme = window.matchMedia('(prefers-color-scheme: dark)');

    function savedTheme() {
        try {
            const value = window.localStorage.getItem(STORAGE_KEY);
            return value === 'light' || value === 'dark' ? value : null;
        } catch (_) {
            return null;
        }
    }

    function resolvedTheme() {
        return savedTheme() || (systemTheme.matches ? 'dark' : 'light');
    }

    function updateControls(theme) {
        const next = theme === 'dark' ? 'light' : 'dark';
        const label = next === 'dark' ? 'Ativar modo escuro' : 'Ativar modo claro';

        document.querySelectorAll('[data-theme-toggle]').forEach((button) => {
            button.setAttribute('aria-label', label);
            button.setAttribute('title', label);
            button.setAttribute('aria-pressed', theme === 'dark' ? 'true' : 'false');
        });
    }

    // `[data-tema-escuro]` (resources/css/dark-theme.css): atributo de presença só no escuro, que
    // deixa o tema claro descartar de graça as regras de `[style*=]`. Espelha toda troca de
    // `data-theme`, venha deste arquivo ou de quem mais a fizer.
    function espelharEscuro() {
        root.toggleAttribute('data-tema-escuro', root.dataset.theme === 'dark');
    }
    espelharEscuro();
    new MutationObserver(espelharEscuro).observe(root, { attributes: true, attributeFilter: ['data-theme'] });

    function applyTheme(theme, persist, announce) {
        const previous = root.dataset.theme;
        root.dataset.theme = theme;
        root.style.colorScheme = theme;
        root.dataset.themePreference = persist ? theme : (savedTheme() || 'system');

        if (persist) {
            try { window.localStorage.setItem(STORAGE_KEY, theme); } catch (_) {}
        }

        updateControls(theme);

        if (announce && previous !== theme) {
            window.dispatchEvent(new CustomEvent('oficialdata:themechange', {
                detail: { theme, preference: root.dataset.themePreference },
            }));
        }
    }

    function toggle() {
        applyTheme(root.dataset.theme === 'dark' ? 'light' : 'dark', true, true);
    }

    document.addEventListener('click', (event) => {
        const button = event.target.closest('[data-theme-toggle]');
        if (!button) return;
        toggle();
    });

    document.addEventListener('DOMContentLoaded', () => {
        updateControls(resolvedTheme());

        // A navegação autenticada troca apenas o #app. Controles inseridos por uma
        // navegação SPA também precisam nascer com o mesmo estado acessível.
        new MutationObserver((mutations) => {
            const hasNewToggle = mutations.some(({ addedNodes }) => Array.from(addedNodes).some((node) => (
                node.nodeType === Node.ELEMENT_NODE
                && (node.matches?.('[data-theme-toggle]') || node.querySelector?.('[data-theme-toggle]'))
            )));

            if (hasNewToggle) updateControls(root.dataset.theme || resolvedTheme());
        }).observe(document.body, { childList: true, subtree: true });
    });

    systemTheme.addEventListener?.('change', () => {
        if (!savedTheme()) applyTheme(resolvedTheme(), false, true);
    });

    window.addEventListener('storage', (event) => {
        if (event.key === STORAGE_KEY) applyTheme(resolvedTheme(), false, true);
    });

    window.OficialDataTheme = {
        current: () => root.dataset.theme || resolvedTheme(),
        set: (theme) => {
            if (theme === 'light' || theme === 'dark') applyTheme(theme, true, true);
        },
        toggle,
    };

    updateControls(root.dataset.theme || resolvedTheme());
})();
