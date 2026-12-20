// A área autenticada troca os resultados via SPA e atualiza leituras sem recarregar a página.
(() => {
    const html = document.documentElement;
    const conta = document.currentScript?.dataset.conta;
    if (!conta || html.hasAttribute('data-indicacao-ficha')) return;
    const chave = 'oficialdata:convite-ficha:' + conta;
    const dispensar = () => { html.dataset.indicacaoFicha = 'dispensada'; };

    html.dataset.indicacaoFicha = 'visivel';
    try {
        if (localStorage.getItem(chave) === '1') dispensar();
    } catch { /* Navegação com armazenamento bloqueado. */ }

    document.addEventListener('click', evento => {
        if (!evento.target.closest('[data-dispensar-ficha]')) return;
        dispensar();
        try { localStorage.setItem(chave, '1'); } catch { /* Vale até o próximo carregamento. */ }
    });
    window.addEventListener('storage', evento => {
        if (evento.key === chave && evento.newValue === '1') dispensar();
    });
})();
