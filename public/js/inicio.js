/**
 * Interações progressivas da home OficialData.
 * A página continua completa sem JavaScript: o script adiciona somente a entrada suave dos blocos.
 */
(function () {
    'use strict';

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
        initFeatureDeck(home);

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
