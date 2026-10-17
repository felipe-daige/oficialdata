(() => {
    'use strict';
    const root = document.querySelector('[data-home-planos]');
    if (!root || root.hasAttribute('data-planos-ready')) return;
    const tablist = root.querySelector('[data-planos-abas]');
    if (!tablist) return;
    const tabs = Array.from(tablist.querySelectorAll('[data-plano-aba]'));
    const panels = Array.from(root.querySelectorAll('[data-plano-painel]'));

    function select(tab) {
        tabs.forEach(button => {
            const active = button === tab;
            button.setAttribute('aria-selected', String(active));
            button.tabIndex = active ? 0 : -1;
        });
        panels.forEach(panel => {
            const active = panel.dataset.planoPainel === tab.dataset.planoAba;
            panel.hidden = !active;
            panel.inert = !active;
            panel.tabIndex = active ? 0 : -1;
        });
    }

    tablist.setAttribute('role', 'tablist');
    tabs.forEach((tab, index) => {
        tab.setAttribute('role', 'tab');
        const panel = document.getElementById(tab.getAttribute('aria-controls'));
        panel.setAttribute('role', 'tabpanel');
        panel.setAttribute('aria-labelledby', tab.id);
        tab.addEventListener('click', () => select(tab));
        tab.addEventListener('keydown', event => {
            let target;
            if (event.key === 'ArrowRight') target = tabs[(index + 1) % tabs.length];
            if (event.key === 'ArrowLeft') target = tabs[(index + tabs.length - 1) % tabs.length];
            if (event.key === 'Home') target = tabs[0];
            if (event.key === 'End') target = tabs[tabs.length - 1];
            if (!target) return;
            event.preventDefault();
            select(target);
            target.focus();
        });
    });
    root.setAttribute('data-planos-ready', '');
    select(tabs[0]);
    tablist.hidden = false;
})();
