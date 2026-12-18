(() => {
    const movimentoReduzido = matchMedia('(prefers-reduced-motion: reduce)');
    const toque = matchMedia('(hover: none)');
    const gestos = {
        lupa: 'translate(-19px, -5px)',
        caneta: 'translate(10px, -3px)',
        aviso: 'translateY(-5px)',
        'folha-esquerda': 'translate(-6px, -3px)',
        'folha-direita': 'translate(6px, -3px)',
        folha: 'translateY(-6px)',
        marcador: 'translateY(-7px)',
    };
    const emCurso = new Set();

    // Os dois tirantes têm 17 unidades. A placa acompanha as pontas enquanto os apoios ficam fixos.
    function balancoDaPlaca(gesto) {
        return [[0, 0], [.26, 16], [.54, -8], [.76, 3.5], [.91, -1], [1, 0]].map(([offset, graus]) => {
            const angulo = graus * Math.PI / 180;
            const x = Math.sin(angulo);
            const y = Math.cos(angulo);
            const transform = gesto === 'tirantes'
                ? `matrix(1, 0, ${x}, ${y}, 0, 0)`
                : `translate(${17 * x}px, ${17 * (y - 1)}px)`;
            return { offset, transform, easing: 'ease-in-out' };
        });
    }

    function animar(cena) {
        if (movimentoReduzido.matches || !Element.prototype.animate || cena.getAnimations({ subtree: true }).length) return;
        for (const parte of cena.querySelectorAll('[data-gesto]')) {
            const gesto = parte.dataset.gesto;
            const placaSuspensa = gesto === 'placa' || gesto === 'tirantes';
            const quadros = placaSuspensa ? balancoDaPlaca(gesto) : [
                { transform: 'none', easing: 'ease-in-out' },
                { transform: gestos[gesto], easing: 'ease-in-out' },
                { transform: 'none' },
            ];
            const animacao = parte.animate(quadros, { duration: placaSuspensa ? 2300 : 1850, delay: 160 });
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
