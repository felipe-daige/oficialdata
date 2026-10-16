(function () {
    'use strict';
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
            const nav = document.querySelector('.portal-sidebar .portal-nav');
            if (matchMedia('(max-width: 800px)').matches) {
                const details = document.querySelector('.portal-mobile-menu');
                if (details) { details.open = true; details.querySelector('a')?.focus(); }
            } else { nav?.querySelector('a')?.focus(); }
        }
        if (event.key === 'Escape') {
            const palette = document.getElementById('portal-palette');
            if (palette?.open) { palette.close(); event.preventDefault(); return; }
            const details = document.querySelector('.portal-mobile-menu[open]');
            if (details) { details.open = false; details.querySelector('summary').focus(); }
        }
    });
})();
