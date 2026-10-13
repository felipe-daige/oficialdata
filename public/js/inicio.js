/**
 * Interações progressivas da home OficialData.
 * A página continua completa sem JavaScript: o script adiciona somente a entrada suave dos blocos.
 */
(function () {
    'use strict';

    function initDemonstrations(home) {
        const root = home.querySelector('[data-demos]');
        if (!root || root.dataset.demosReady === 'true') return;
        const tabs = Array.from(root.querySelectorAll('[data-demo-tab]'));
        const panels = Array.from(root.querySelectorAll('[data-demo-panel]'));
        root.dataset.demosReady = 'true';
        const mobileVideo = window.matchMedia('(max-width: 640px)');
        const responsiveVideos = Array.from(root.querySelectorAll('[data-video-responsive]'));
        function updateVideoFormat(reload = false) {
            responsiveVideos.forEach((video) => {
                video.poster = mobileVideo.matches ? video.dataset.posterMobile : video.dataset.posterDesktop;
                video.width = mobileVideo.matches ? 1080 : 1920;
                video.height = mobileVideo.matches ? 1920 : 1080;
                video.style.aspectRatio = mobileVideo.matches ? '9 / 16' : '16 / 9';
                if (reload) { video.pause(); video.load(); }
            });
        }
        updateVideoFormat();
        mobileVideo.addEventListener('change', () => updateVideoFormat(true));
        const rail = root.querySelector('[data-demo-tabs]');
        rail.setAttribute('role', 'tablist');
        const updateRail = () => rail.parentElement.classList.toggle('is-at-end',
            rail.scrollLeft + rail.clientWidth >= rail.scrollWidth - 2);
        rail.addEventListener('scroll', updateRail, { passive: true });
        window.addEventListener('resize', updateRail);
        updateRail();
        tabs.forEach((tab) => {
            tab.setAttribute('role', 'tab');
            tab.setAttribute('aria-controls', 'demo-' + tab.dataset.demoTab);
        });
        panels.forEach((panel) => {
            panel.setAttribute('role', 'tabpanel');
            panel.tabIndex = 0;
        });
        const previews = panels.map((panel) => panel.querySelector('.od-preview__window')).filter(Boolean);
        const medias = panels.map((panel) => panel.querySelector('.od-demo__media:not(.od-demo__media--video)')).filter(Boolean);
        let equalizeFrame = null;
        function equalizePreviews() {
            if (!root.isConnected) return;
            const hidden = panels.map((panel) => panel.hidden);
            panels.forEach((panel) => { panel.hidden = false; });
            previews.forEach((preview) => { preview.style.minHeight = ''; });
            medias.forEach((media) => { media.style.minHeight = ''; });

            if (previews.length) {
                const previewHeight = Math.ceil(Math.max(...previews.map((preview) => preview.getBoundingClientRect().height)));
                previews.forEach((preview) => { preview.style.minHeight = `${previewHeight}px`; });
            }
            const mediaHeight = Math.ceil(Math.max(...medias.map((media) => media.getBoundingClientRect().height)));
            medias.forEach((media) => { media.style.minHeight = `${mediaHeight}px`; });
            panels.forEach((panel, index) => { panel.hidden = hidden[index]; });
        }
        function scheduleEqualization() {
            if (equalizeFrame !== null) window.cancelAnimationFrame(equalizeFrame);
            equalizeFrame = window.requestAnimationFrame(() => {
                equalizeFrame = null;
                equalizePreviews();
            });
        }
        function select(index, focus = false) {
            tabs.forEach((tab, i) => {
                tab.setAttribute('aria-selected', String(i === index));
                tab.tabIndex = i === index ? 0 : -1;
                panels[i].hidden = i !== index;
                if (i !== index) panels[i].querySelectorAll('video').forEach((video) => video.pause());
            });
            if (focus) {
                tabs[index].focus({ preventScroll: true });
                const rail = tabs[index].parentElement;
                rail.scrollLeft = tabs[index].offsetLeft - rail.offsetLeft - (rail.clientWidth - tabs[index].offsetWidth) / 2;
            }
        }
        tabs.forEach((tab, index) => {
            tab.addEventListener('click', (event) => {
                event.preventDefault();
                select(index);
            });
            tab.addEventListener('keydown', (event) => {
                if (!['ArrowLeft', 'ArrowRight', 'Home', 'End'].includes(event.key)) return;
                event.preventDefault();
                const next = event.key === 'Home' ? 0 : event.key === 'End' ? tabs.length - 1
                    : (index + (event.key === 'ArrowRight' ? 1 : -1) + tabs.length) % tabs.length;
                select(next, true);
            });
        });
        const hashIndex = panels.findIndex((panel) => '#' + panel.id === window.location.hash);
        equalizePreviews();
        select(hashIndex >= 0 ? hashIndex : 0);
        window.addEventListener('resize', scheduleEqualization);
        if (document.fonts) document.fonts.ready.then(scheduleEqualization);
    }

    function initFeatureDeck(home) {
        const deck = home.querySelector('[data-feature-deck]');

        if (!deck || deck.dataset.deckReady === 'true') {
            return;
        }

        const cards = Array.from(deck.querySelectorAll('[data-deck-card]'));
        const triggers = Array.from(deck.querySelectorAll('[data-deck-trigger]'));
        const pauseControl = deck.querySelector('[data-deck-pause]');
        const pauseLabel = pauseControl?.querySelector('[data-deck-pause-label]');
        const pauseIcon = pauseControl?.querySelector('[data-deck-pause-icon] path');
        const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

        if (cards.length < 2 || cards.length !== triggers.length) {
            return;
        }

        deck.dataset.deckReady = 'true';
        deck.dataset.deckMotion = reducedMotion ? 'reduced' : 'auto';

        let current = Math.max(0, cards.findIndex((card) => card.dataset.deckPosition === 'active'));
        let timer = null;
        let userPaused = reducedMotion;
        let interactionPaused = false;

        function stopTimer() {
            if (timer !== null) {
                window.clearInterval(timer);
                timer = null;
            }
        }

        function render(index) {
            current = (index + cards.length) % cards.length;

            cards.forEach((card, cardIndex) => {
                const offset = (cardIndex - current + cards.length) % cards.length;
                const position = offset === 0 ? 'active' : (offset === 1 ? 'next' : 'back');

                card.dataset.deckPosition = position;
                card.setAttribute('aria-hidden', offset === 0 ? 'false' : 'true');
            });

            triggers.forEach((trigger, triggerIndex) => {
                const selected = triggerIndex === current;
                trigger.setAttribute('aria-selected', selected ? 'true' : 'false');
                trigger.tabIndex = selected ? 0 : -1;
            });
        }

        function syncPauseControl() {
            if (!pauseControl) {
                return;
            }

            if (reducedMotion) {
                pauseControl.hidden = true;
                return;
            }

            pauseControl.hidden = false;
            pauseControl.setAttribute('aria-pressed', userPaused ? 'true' : 'false');
            pauseControl.setAttribute(
                'aria-label',
                userPaused ? 'Continuar troca automática dos recursos' : 'Pausar troca automática dos recursos',
            );

            if (pauseLabel) {
                pauseLabel.textContent = userPaused ? 'Continuar' : 'Pausar';
            }

            if (pauseIcon) {
                pauseIcon.setAttribute('d', userPaused ? 'M8 5v14l11-7-11-7Z' : 'M8 5v14M16 5v14');
            }
        }

        function schedule() {
            stopTimer();

            if (reducedMotion || userPaused || interactionPaused || document.hidden) {
                return;
            }

            timer = window.setInterval(() => render(current + 1), 4800);
        }

        function select(index) {
            render(index);
            userPaused = true;
            syncPauseControl();
            stopTimer();
        }

        triggers.forEach((trigger, index) => {
            trigger.addEventListener('click', () => select(index));
            trigger.addEventListener('keydown', (event) => {
                const keys = ['ArrowLeft', 'ArrowRight', 'Home', 'End'];
                if (!keys.includes(event.key)) {
                    return;
                }

                event.preventDefault();

                const targetIndex = event.key === 'Home'
                    ? 0
                    : event.key === 'End'
                        ? cards.length - 1
                        : index + (event.key === 'ArrowRight' ? 1 : -1);
                const normalizedIndex = (targetIndex + cards.length) % cards.length;

                select(normalizedIndex);
                triggers[normalizedIndex].focus();
            });
        });

        if (pauseControl) {
            pauseControl.addEventListener('click', () => {
                userPaused = !userPaused;
                syncPauseControl();
                schedule();
            });
        }

        deck.addEventListener('mouseenter', () => {
            interactionPaused = true;
            stopTimer();
        });

        deck.addEventListener('mouseleave', () => {
            interactionPaused = false;
            schedule();
        });

        deck.addEventListener('focusin', () => {
            interactionPaused = true;
            stopTimer();
        });

        deck.addEventListener('focusout', () => {
            window.setTimeout(() => {
                if (deck.contains(document.activeElement)) {
                    return;
                }

                interactionPaused = false;
                schedule();
            }, 0);
        });

        document.addEventListener('visibilitychange', schedule);

        render(current);
        syncPauseControl();
        schedule();
    }

    function initInicio() {
        const home = document.querySelector('.od-home');

        if (!home || home.dataset.inicioReady === 'true') {
            return;
        }

        home.dataset.inicioReady = 'true';
        initDemonstrations(home);
        initFeatureDeck(home);

        const flow = home.querySelector('[data-flow]');
        if (flow) {
            const lines = flow.querySelector('.od-tool-map__lines');
            const hub = flow.querySelector('.od-tool-map__hub');
            const drawConnections = () => {
                const bounds = flow.getBoundingClientRect();
                const center = hub.getBoundingClientRect();
                const x = center.left + center.width / 2 - bounds.left;
                const y = center.top + center.height / 2 - bounds.top;
                lines.setAttribute('viewBox', `0 0 ${bounds.width} ${bounds.height}`);
                flow.querySelectorAll('.od-tool-map__group').forEach((group) => {
                    const slug = Array.from(group.classList).find((name) => name.startsWith('od-tool-map__group--')).replace('od-tool-map__group--', '');
                    const card = group.querySelector('.od-tool-map__card').getBoundingClientRect();
                    const targetX = (card.left < center.left ? card.right : card.left) - bounds.left;
                    const targetY = card.top + card.height / 2 - bounds.top;
                    const bendX = (x + targetX) / 2;
                    const path = `M${x} ${y} C${bendX} ${y} ${bendX} ${targetY} ${targetX} ${targetY}`;
                    lines.querySelector(`.od-tool-map__track--${slug}`).setAttribute('d', path);
                    lines.querySelector(`.od-tool-map__pulse--${slug}`).style.offsetPath = `path('${path}')`;
                });
            };
            drawConnections();
            if ('ResizeObserver' in window) {
                const connections = new ResizeObserver(drawConnections);
                connections.observe(flow);
                connections.observe(hub);
                flow.querySelectorAll('.od-tool-map__group').forEach((group) => connections.observe(group));
            } else {
                window.addEventListener('resize', drawConnections);
            }
            flow.classList.add('is-ready');
        }

        const items = Array.from(home.querySelectorAll('.od-reveal'));
        if (!items.length || window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
            items.forEach((item) => item.classList.add('od-reveal--visible'));
            return;
        }

        document.documentElement.classList.add('od-js');

        if (!('IntersectionObserver' in window)) {
            items.forEach((item) => item.classList.add('od-reveal--visible'));
            return;
        }

        const observer = new IntersectionObserver((entries) => {
            entries.forEach((entry) => {
                if (!entry.isIntersecting) {
                    return;
                }

                entry.target.classList.add('od-reveal--visible');
                observer.unobserve(entry.target);
            });
        }, {
            rootMargin: '0px 0px -8% 0px',
            threshold: 0.08,
        });

        items.forEach((item, index) => {
            item.style.transitionDelay = `${Math.min(index % 3, 2) * 70}ms`;
            observer.observe(item);
        });
    }

    window.initInicio = initInicio;

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initInicio, { once: true });
    } else {
        initInicio();
    }

    document.addEventListener('contentLoaded', initInicio);
})();
