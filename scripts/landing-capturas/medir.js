// Devolve o retângulo de cada card do dashboard, para o recorte da captura sair MEDIDO e não
// digitado à mão — as três visões têm a mesma estrutura de página (coluna principal de 605px e
// linha inteira de 920px em viewport 1240), então medir é o que garante os três banners da landing
// no mesmo recorte. Ver docs/produtos/landing/handoff-banners.md.
(() => {
    const cards = [...document.querySelectorAll('#dashboard-shell div.bg-white.rounded.border')];
    return cards.map((el) => {
        const b = el.getBoundingClientRect();
        return {
            t: (el.textContent || '').trim().slice(0, 34).replace(/\s+/g, ' '),
            x: Math.round(b.x), y: Math.round(b.y + scrollY),
            w: Math.round(b.width), h: Math.round(b.height),
        };
    }).filter((c) => c.w > 250 && c.h > 80);
})()
