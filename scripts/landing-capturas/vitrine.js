(() => {
    const todos = [...document.querySelectorAll('div, section')];
    const alvo = todos.find((e) => /^Todas as consultas/i.test((e.textContent || '').trim().slice(0, 25))
        && e.getBoundingClientRect().height > 300);
    if (!alvo) return 'sem bloco de catálogo';
    const b = alvo.getBoundingClientRect();
    return [Math.round(b.x), Math.round(b.y + scrollY), Math.round(b.width), Math.round(b.height)].join(',');
})()
