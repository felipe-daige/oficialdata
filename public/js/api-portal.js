(function () {
    'use strict';
    // Guarda a origem também nos atalhos do menu/Ctrl+K, sem alterar a navegação do portal.
    function prepararRecarga(event) {
        const link = event.target.closest('a[href]');
        if (!link) return;
        const destino = new URL(link.href, window.location.origin);
        const origem = new URL(window.location.href);
        if (destino.origin === origem.origin && destino.pathname === '/saldo'
            && !destino.searchParams.has('return_to')
            && /^\/(?:catalogo(?:\/[a-z0-9-]+)?|tokens|chamadas|webhook|suporte)?$/.test(origem.pathname)) {
            destino.searchParams.set('return_to', origem.pathname + origem.search + origem.hash);
            link.href = destino.href;
        }
    }
    document.addEventListener('click', prepararRecarga, true);
    document.addEventListener('auxclick', prepararRecarga, true);
    document.addEventListener('click', async function (event) {
        const button = event.target.closest('[data-portal-copy]');
        if (!button) return;
        const content = document.getElementById(button.dataset.portalCopy);
        if (!content) return;
        const label = button.textContent;
        try {
            await navigator.clipboard.writeText(content.textContent);
            button.textContent = 'Copiado';
        } catch (_) {
            const area = document.createElement('textarea');
            area.value = content.textContent;
            area.style.position = 'fixed';
            area.style.opacity = '0';
            document.body.appendChild(area);
            area.select();
            const copied = document.execCommand('copy');
            area.remove();
            button.textContent = copied ? 'Copiado' : 'Selecione e copie o código';
            button.focus();
        }
        setTimeout(function () { button.textContent = label; }, 2000);
    });
    document.addEventListener('input', function (event) {
        if (event.target.id !== 'portal-palette-busca') return;
        const term = event.target.value.toLocaleLowerCase('pt-BR');
        document.querySelectorAll('#portal-palette .portal-nav>a').forEach(link => {
            link.hidden = !link.textContent.toLocaleLowerCase('pt-BR').includes(term);
        });
    });
    document.addEventListener('keydown', function (event) {
        if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 'k') {
            event.preventDefault();
            const palette = document.getElementById('portal-palette');
            if (palette && typeof palette.showModal === 'function') {
                palette.showModal();
                const input = document.getElementById('portal-palette-busca');
                input.value = '';
                palette.querySelectorAll('.portal-nav>a').forEach(link => { link.hidden = false; });
                input.focus();
                return;
            }
            const nav = document.querySelector('.portal-sidebar .sidebar__nav');
            if (matchMedia('(max-width: 767px)').matches) {
                document.getElementById('sidebar-open-btn')?.click();
            } else { nav?.querySelector('a')?.focus(); }
        }
        if (event.key === 'Escape') {
            const palette = document.getElementById('portal-palette');
            if (palette?.open) { palette.close(); event.preventDefault(); return; }
            if (document.querySelector('.sidebar--open')) {
                window.closeSidebarDrawer?.();
                document.getElementById('sidebar-open-btn')?.focus();
            }
        }
    });
})();
