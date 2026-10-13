(() => {
    const video = document.querySelector('[data-processos-video]');
    if (!video) return;
    const mobile = window.matchMedia('(max-width: 700px)');
    const sources = video.querySelectorAll('source');
    const update = () => {
        video.pause();
        video.poster = mobile.matches ? video.dataset.posterMobile : video.dataset.posterDesktop;
        video.src = sources[mobile.matches ? 0 : 1].src;
        video.load();
    };
    update();
    mobile.addEventListener('change', update);
})();
