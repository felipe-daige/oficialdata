(() => {
    const blocos = () => [...document.querySelectorAll('#dashboard-shell > div > div > div')];
    blocos().forEach((el) => {
        if (/^4\s*dias|Expira em|Per[íi]odo de teste/i.test((el.textContent || '').trim().slice(0, 40))) el.style.display = 'none';
    });
    const rect = (regex) => {
        const el = blocos().find((e) => regex.test((e.textContent || '').trim().slice(0, 40)));
        if (!el) return null;
        const b = el.getBoundingClientRect();
        return { x: b.x, y: b.y + scrollY, w: b.width, h: b.height };
    };
    const a = rect(/Resumo processual/i);
    const b = rect(/Movimenta[çc][õo]es relevantes/i);
    if (!a) return 'sem resumo';
    const fim = b ? b.y + b.h : a.y + 600;
    return [Math.round(a.x), Math.round(a.y), Math.round(a.w), Math.round(fim - a.y)].join(',');
})()
