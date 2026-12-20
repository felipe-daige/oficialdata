// O menu móvel e a devolução de foco ao fechar ficam no layout.js, inclusive na API.
(() => {
    const menus = document.querySelectorAll('.lp-header-menu');
    const fecharMenus = () => menus.forEach(menu => { menu.open = false; });

    document.addEventListener('click', event => {
        const atual = event.target.closest('.lp-header-menu');
        for (const menu of menus) {
            if (menu.open && (menu !== atual || event.target.closest('a'))) menu.open = false;
        }
    });
    document.addEventListener('focusin', event => {
        for (const menu of menus) {
            if (menu.open && !menu.contains(event.target)) menu.open = false;
        }
    });
    document.addEventListener('keydown', event => {
        if (event.key !== 'Escape') return;
        const aberto = document.querySelector('.lp-header-menu[open]');
        if (aberto) {
            aberto.open = false;
            aberto.querySelector('summary').focus({ preventScroll: true });
        }
    });
    window.matchMedia('(max-width: 1023px)').addEventListener('change', fecharMenus);

    // O HTML já oferece todos os links caso o JavaScript esteja indisponível.
    const compacto = window.matchMedia('(max-width: 759px)');
    for (const botao of document.querySelectorAll('.od-rodape__grupo button')) {
        const titulo = botao.previousElementSibling;
        const lista = document.getElementById(botao.getAttribute('aria-controls'));
        const expandir = aberto => {
            botao.setAttribute('aria-expanded', String(aberto));
            lista.hidden = !aberto;
        };
        const ajustar = () => {
            titulo.hidden = compacto.matches;
            botao.hidden = !compacto.matches;
            expandir(!compacto.matches || lista.contains(document.activeElement));
        };
        botao.addEventListener('click', () => expandir(lista.hidden));
        compacto.addEventListener('change', ajustar);
        ajustar();
    }
})();
