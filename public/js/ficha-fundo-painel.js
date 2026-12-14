// O navegador direciona eventos do backdrop ao próprio dialog.
(() => {
    let origem;
    function fundo(event) {
        const painel = event.target;
        if (!(painel instanceof HTMLDialogElement) || !painel.matches('.pedido-painel[open]')) return null;
        const caixa = painel.getBoundingClientRect();
        return event.clientX < caixa.left || event.clientX >= caixa.right ||
            event.clientY < caixa.top || event.clientY >= caixa.bottom ? painel : null;
    }
    document.addEventListener('pointerdown', event => { origem = fundo(event); });
    document.addEventListener('click', event => {
        const painel = fundo(event);
        if (painel && painel === origem) painel.dispatchEvent(new Event('cancel', { cancelable: true }));
        origem = null;
    });
})();
