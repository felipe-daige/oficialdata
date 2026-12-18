(() => {
    const card = document.querySelector('.rl-compra')?.closest('.rl-card');
    if (!card || !window.IntersectionObserver || !matchMedia('(hover: none) and (prefers-reduced-motion: no-preference)').matches) return;

    const observer = new IntersectionObserver(([entry]) => {
        if (entry.isIntersecting) {
            card.classList.add('rl-visivel');
            observer.disconnect();
        }
    }, { threshold: 0.6 });
    observer.observe(card.querySelector('.rl-compra'));
})();
