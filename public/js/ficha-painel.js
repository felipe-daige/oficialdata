(() => {
    const painel = document.querySelector('.pedido-painel');
    if (!painel || !painel.showModal) return;
    const links = document.querySelectorAll('.a-docs a');
    function mostrar(link) {
        const nome = link.querySelector('strong').textContent;
        painel.querySelector('h2').textContent = nome;
        const frame = document.createElement('iframe');
        frame.title = nome;
        const destino = new URL(link.href);
        destino.searchParams.set('painel', '1');
        frame.src = destino;
        painel.append(frame);
        painel.showModal();
    }
    for (const link of links) {
        link.addEventListener('click', event => {
            if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
            event.preventDefault();
            history.pushState({ pedido: link.href }, '');
            mostrar(link);
        });
    }
    function voltar() { history.back(); }
    painel.querySelector('button').addEventListener('click', voltar);
    painel.addEventListener('cancel', event => { event.preventDefault(); voltar(); });
    window.addEventListener('popstate', sincronizar);
    function sincronizar() {
        if (painel.open) painel.close();
        painel.querySelector('iframe')?.remove();
        const link = Array.from(links).find(item => item.href === history.state?.pedido);
        if (link) mostrar(link);
    }
    sincronizar();
})();
