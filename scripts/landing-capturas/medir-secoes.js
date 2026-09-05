// Retângulo de cada <section> da home, para recortar uma seção específica sem contar pixels na mão.
(() => {
    return [...document.querySelectorAll('main section, body > section')].map((s, i) => {
        const b = s.getBoundingClientRect();
        const titulo = s.querySelector('h2, h1');
        return {
            i,
            t: (titulo ? titulo.textContent : (s.className || '')).trim().slice(0, 40).replace(/\s+/g, ' '),
            y: Math.round(b.y + scrollY),
            h: Math.round(b.height),
        };
    });
})()
