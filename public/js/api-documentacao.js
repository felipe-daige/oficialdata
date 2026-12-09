(() => {
    const root = document.querySelector('[data-api-referencia]');
    if (!root || root.dataset.inicializado) return;
    root.dataset.inicializado = '1';
    const input = root.querySelector('#api-ref-busca');
    const buttons = [...root.querySelectorAll('[data-api-filtro]')];
    const categorias = [...root.querySelectorAll('button[data-api-categoria]')];
    const cards = [...root.querySelectorAll('[data-api-card]')];
    const normalize = value => value.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();
    const search = new Map(cards.map(card => [card, normalize(card.dataset.apiBusca)]));
    let filter = 'todos';
    let categoria = '';
    const resultados = root.querySelector('.api-ref-resultados');
    const nav = root.querySelector('.api-ref-filtros');
    const reduzir = () => window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    /*
     * Transição ao trocar categoria ou disponibilidade (23/11/2026). A lista encolhe de uma vez e,
     * quem estava rolado lá embaixo, ficava olhando o rodapé. Agora: se o topo da lista saiu de
     * vista, a página sobe suave até ele (alinhado ao topo da lateral fixa), e os cards que ficam
     * entram com fade e leve subida, em cascata nos primeiros. A busca não passa por aqui: animar
     * a cada tecla pisca a grade.
     *
     * 🔴 A altura da lista fica SEGURA até a rolagem acabar. Sem isso, a lista encolhida fazia o
     * navegador limitar o scrollY à nova altura na hora (10544 → 3648 medido), e a rolagem suave
     * partia desse tranco.
     */
    const DESLIZE = 480;
    let soltarAltura = null;
    function segurarAltura() {
        soltarAltura?.();
        resultados.style.minHeight = `${resultados.offsetHeight}px`;
        let timer;
        const soltar = () => {
            clearTimeout(timer);
            window.removeEventListener('scrollend', soltar);
            resultados.style.minHeight = '';
            soltarAltura = null;
        };
        soltarAltura = soltar;
        return { soltar, aoFimDaRolagem: () => { window.addEventListener('scrollend', soltar, { once: true }); timer = setTimeout(soltar, 1500); } };
    }
    function transicao(altura) {
        const linha = parseFloat(getComputedStyle(nav).top) || 90;
        const topo = resultados.getBoundingClientRect().top;
        if (topo < linha - 1 && !reduzir()) {
            // Deslize CURTO: vindo de milhares de px abaixo, a rolagem suave inteira levava mais de
            // 1 s. Salta sem animação até 480px do destino (a lista nova já está entrando com fade,
            // então o salto não se vê como tranco) e desliza só o resto. `instant`, não `auto`: o
            // estilo da doc põe `html { scroll-behavior: smooth }`, e `auto` herdaria o suave.
            const destino = topo + window.scrollY - linha;
            if (window.scrollY - destino > DESLIZE) window.scrollTo({ top: destino + DESLIZE, behavior: 'instant' });
            window.scrollTo({ top: destino, behavior: 'smooth' });
            altura.aoFimDaRolagem();
        } else {
            if (topo < linha - 1) window.scrollTo({ top: topo + window.scrollY - linha, behavior: 'instant' });
            altura.soltar();
        }
        if (reduzir()) return;
        const visiveis = [...root.querySelectorAll('[data-api-grupo]:not([hidden]) > h2, [data-api-card]:not([hidden])')];
        visiveis.slice(0, 24).forEach((el, i) => el.animate(
            [{ opacity: 0, transform: 'translateY(8px)' }, { opacity: 1, transform: 'none' }],
            { duration: 260, delay: Math.min(i, 12) * 22, easing: 'cubic-bezier(.2,.7,.3,1)', fill: 'backwards' },
        ));
    }
    function update() {
        const terms = normalize(input.value).trim().split(/\s+/).filter(Boolean);
        let count = 0;
        cards.forEach(card => {
            card.hidden = (filter !== 'todos' && card.dataset.apiEstado !== filter)
                || (categoria !== '' && card.dataset.apiCategoria !== categoria)
                || !terms.every(term => search.get(card).includes(term));
            if (!card.hidden) count++;
        });
        root.querySelectorAll('[data-api-subgrupo]').forEach(sub => {
            sub.hidden = ![...sub.querySelectorAll('[data-api-card]')].some(card => !card.hidden);
        });
        root.querySelectorAll('[data-api-grupo]').forEach(group => {
            group.hidden = ![...group.querySelectorAll('[data-api-card]')].some(card => !card.hidden);
        });
        buttons.forEach(button => button.setAttribute('aria-pressed', String(button.dataset.apiFiltro === filter)));
        categorias.forEach(button => button.setAttribute('aria-pressed', String(button.dataset.apiCategoria === categoria)));
        root.querySelector('[data-api-contagem]').textContent = `${count} ${count === 1 ? 'fonte encontrada' : 'fontes encontradas'}`;
        root.querySelector('.api-ref-vazio').hidden = count !== 0;
    }
    buttons.forEach(button => button.addEventListener('click', () => { const altura = segurarAltura(); filter = button.dataset.apiFiltro; update(); transicao(altura); }));
    categorias.forEach(button => button.addEventListener('click', () => { const altura = segurarAltura(); categoria = button.dataset.apiCategoria; update(); transicao(altura); }));
    input.addEventListener('input', update);
    root.querySelector('[data-api-limpar]').addEventListener('click', () => { input.value = ''; filter = 'todos'; categoria = ''; update(); input.focus(); });
    root.querySelector('.api-ref-filtros').hidden = false;
    root.querySelector('.api-ref-busca').hidden = false;
    update();
})();
