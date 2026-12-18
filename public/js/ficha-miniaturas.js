(() => {
    const movimentoReduzido = matchMedia('(prefers-reduced-motion: reduce)');
    const toque = matchMedia('(hover: none)');
    const gestos = {
        lupa: 'translate(-19px, -5px)',
        placa: 'rotate(4deg)',
        caneta: 'translate(10px, -3px)',
        aviso: 'translateY(-5px)',
        'folha-esquerda': 'translate(-6px, -3px)',
        'folha-direita': 'translate(6px, -3px)',
        folha: 'translateY(-6px)',
        marcador: 'translateY(-7px)',
    };
    const emCurso = new Set();

    function animar(cena) {
        if (movimentoReduzido.matches || !Element.prototype.animate || cena.getAnimations({ subtree: true }).length) return;
        for (const parte of cena.querySelectorAll('[data-gesto]')) {
            const animacao = parte.animate([
                { transform: 'none', easing: 'ease-in-out' },
                { transform: gestos[parte.dataset.gesto], easing: 'ease-in-out' },
                { transform: 'none' },
            ], { duration: 1850, delay: 160 });
            emCurso.add(animacao);
            animacao.onfinish = animacao.oncancel = () => emCurso.delete(animacao);
        }
    }

    movimentoReduzido.addEventListener('change', () => {
        if (movimentoReduzido.matches) emCurso.forEach(animacao => animacao.cancel());
    });
    const observador = toque.matches && window.IntersectionObserver
        ? new IntersectionObserver(entradas => {
            for (const entrada of entradas) {
                if (entrada.intersectionRatio < 0.75) continue;
                animar(entrada.target);
                observador.unobserve(entrada.target);
            }
        }, { threshold: 0.75 })
        : null;

    for (const card of document.querySelectorAll('.rl-card')) {
        const cena = card.querySelector('.rl-card__palco svg');
        if (!cena?.querySelector('[data-gesto]')) continue;
        card.addEventListener('pointerenter', evento => {
            if (evento.pointerType === 'mouse') animar(cena);
        });
        card.addEventListener('focusin', evento => {
            if (evento.target.matches(':focus-visible')) animar(cena);
        });
        observador?.observe(cena);
    }
})();
