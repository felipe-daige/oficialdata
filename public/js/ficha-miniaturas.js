(() => {
    const movimentoReduzido = matchMedia('(prefers-reduced-motion: reduce)');
    const toque = matchMedia('(hover: none)');
    const gestos = {
        lupa: [
            [.28, 'translate(-30px, -12px)'],
            [.52, 'translate(-36px, 7px)'],
            [.8, 'translate(0, 0)'],
        ],
        caneta: [
            [.18, 'translate(-13px, -7px)'],
            [.31, 'translate(-9px, -1px)'],
            [.43, 'translate(-5px, -8px)'],
            [.55, 'translate(0, -3px)'],
            [.72, 'translate(13px, -10px)'],
        ],
        aviso: [
            [.24, 'translateY(-9px) rotate(-9deg)'],
            [.39, 'translateY(-9px) rotate(7deg)'],
            [.53, 'translateY(-8px) rotate(-4deg)'],
            [.66, 'translateY(-7px) rotate(2deg)'],
        ],
        'folha-esquerda': [[.32, 'translate(-10px, -4px) rotate(-6deg)'], [.62, 'translate(-8px, -3px) rotate(-4deg)']],
        'folha-direita': [[.4, 'translate(10px, -4px) rotate(6deg)'], [.68, 'translate(8px, -3px) rotate(4deg)']],
        folha: [[.24, 'none'], [.54, 'translateY(-10px) rotate(3deg)'], [.76, 'translateY(-7px)']],
        marcador: [
            [.12, 'scale(1.08, .9)'],
            [.36, 'translateY(-19px) scale(.97, 1.04)'],
            [.58, 'scale(1.12, .87)'],
            [.73, 'translateY(-6px)'],
            [.88, 'scale(1.04, .96)'],
        ],
    };
    const emCurso = new Set();

    // Os dois tirantes têm 17 unidades. A placa acompanha as pontas enquanto os apoios ficam fixos.
    function balancoDaPlaca(gesto) {
        const extremos = [[0, 0], [.21, 28], [.48, -12], [.71, 6], [.89, -2], [1, 0]];
        // Amostrar o arco evita que o navegador interpole a matriz e a translação por caminhos distintos.
        return Array.from({ length: 121 }, (_, i) => {
            const offset = i / 120;
            const indice = extremos.findIndex(([t]) => t >= offset);
            const [fim, ate] = extremos[indice];
            const [inicio, de] = extremos[indice - 1] ?? [0, 0];
            const fase = fim ? (offset - inicio) / (fim - inicio) : 0;
            const graus = de + (ate - de) * (1 - Math.cos(Math.PI * fase)) / 2;
            const angulo = graus * Math.PI / 180;
            const x = Math.sin(angulo);
            const y = Math.cos(angulo);
            const transform = gesto === 'tirantes'
                ? `matrix(1, 0, ${x}, ${y}, 0, 0)`
                : `translate(${17 * x}px, ${17 * (y - 1)}px)`;
            return { offset, transform };
        });
    }

    function executar(elemento, quadros, duration) {
        const animacao = elemento.animate(quadros, { duration, delay: 160 });
        emCurso.add(animacao);
        animacao.onfinish = animacao.oncancel = () => emCurso.delete(animacao);
    }

    function animar(cena) {
        if (movimentoReduzido.matches || !Element.prototype.animate || cena.getAnimations({ subtree: true }).length) return;
        for (const parte of cena.querySelectorAll('[data-gesto]')) {
            const gesto = parte.dataset.gesto;
            const placaSuspensa = gesto === 'placa' || gesto === 'tirantes';
            const quadros = placaSuspensa ? balancoDaPlaca(gesto) : [
                { transform: 'none', easing: 'ease-in-out' },
                ...gestos[gesto].map(([offset, transform]) => ({ offset, transform, easing: 'ease-in-out' })),
                { transform: 'none' },
            ];
            executar(parte, quadros, placaSuspensa ? 2300 : 1850);
            if (gesto === 'lupa') {
                const check = parte.querySelector('.check');
                const tamanho = check.getTotalLength();
                executar(check, [0, 1, 1, 0].map((fracao, i) => ({
                    offset: [0, .16, .72, 1][i],
                    strokeDasharray: String(tamanho),
                    strokeDashoffset: String(fracao * tamanho),
                })), 1850);
            }
            if (gesto === 'placa') {
                executar(parte.querySelector('text'), [
                    { transform: 'none', easing: 'ease-out' },
                    { transform: 'scale(1.12)', offset: .35, easing: 'ease-in-out' },
                    { transform: 'none' },
                ], 1000);
            }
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
