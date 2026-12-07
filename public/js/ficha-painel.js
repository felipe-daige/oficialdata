(() => {
    const painel = document.querySelector('[data-form-painel]');
    if (!painel || !painel.showModal) return;
    const links = document.querySelectorAll('.a-docs a, [data-relatorio]');
    const detalhe = document.querySelector('[data-doc-detalhe]');
    const desktop = window.matchMedia('(min-width: 1000px)');
    function selecionar(link) {
        const resumo = document.getElementById(link.dataset.resumo);
        detalhe.replaceChildren(resumo.content.cloneNode(true));
        links.forEach(item => item.removeAttribute('aria-current'));
        link.setAttribute('aria-current', 'true');
        detalhe.querySelector('[data-solicitar]').addEventListener('click', () => {
            history.pushState({ pedido: link.href, formulario: true }, '');
            mostrar(link, true);
        });
    }
    if (detalhe && links.length) selecionar(document.querySelector('[data-resumo="resumo-inteiro-teor"]') || links[0]);
    function mostrar(link, formulario = false) {
        const nome = link.dataset.relatorio !== undefined ? 'Novo relatório' : link.querySelector('strong').textContent;
        painel.querySelector('h2').textContent = nome;
        const frame = document.createElement('iframe');
        frame.title = nome;
        const destino = new URL(link.href);
        destino.searchParams.set('painel', '1');
        frame.src = destino;
        const resumo = document.getElementById(link.dataset.resumo);
        if (resumo && !formulario) {
            const conteudo = resumo.content.cloneNode(true);
            conteudo.querySelector('[data-solicitar]').addEventListener('click', () => {
                painel.querySelector('.a-doc-resumo').replaceWith(frame);
                frame.focus();
            });
            painel.append(conteudo);
            link.setAttribute('aria-expanded', 'true');
        } else {
            painel.append(frame);
        }
        painel.showModal();
    }
    for (const link of links) {
        link.addEventListener('click', event => {
            if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
            event.preventDefault();
            if (detalhe && desktop.matches) {
                selecionar(link);
                return;
            }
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
        painel.querySelector('iframe, .a-doc-resumo')?.remove();
        links.forEach(link => link.removeAttribute('aria-expanded'));
        const link = Array.from(links).find(item => item.href === history.state?.pedido);
        if (link) mostrar(link, history.state.formulario);
    }
    sincronizar();
})();
