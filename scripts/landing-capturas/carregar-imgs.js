(async () => {
    document.querySelectorAll('.od-reveal').forEach((e) => {
        e.classList.add('is-visible');
        e.style.opacity = 1;
        e.style.transform = 'none';
    });
    const imgs = [...document.querySelectorAll('img[loading="lazy"]')];
    imgs.forEach((i) => { i.loading = 'eager'; i.src = i.src; });
    await Promise.all(imgs.map((i) => (i.complete ? Promise.resolve() : new Promise((r) => {
        i.addEventListener('load', r, { once: true });
        i.addEventListener('error', r, { once: true });
    }))));
    return 'imgs=' + imgs.length + ' ok=' + imgs.filter((i) => i.naturalWidth > 0).length;
})()
