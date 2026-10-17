// Altura real do rodapé: reserva de rolagem e foco visível, inclusive após resize/avisos.
(function () {
    'use strict';
    window.initConsultaBarra = function () {
        var raiz = document.querySelector('#consulta-alvos, #consulta-fontes-container[data-fluxo-alvos="1"]');
        if (!raiz || raiz._barraConsulta) return;
        raiz._barraConsulta = true;
        var barra = raiz.querySelector('#ca-barra-mob, #etapas-barra');
        if (!barra) return;
        var documento = document.documentElement;
        function medir() {
            var altura = barra.hidden ? 0 : Math.ceil(barra.getBoundingClientRect().height) + 36;
            raiz.style.setProperty('--consulta-barra-reserva', altura + 'px');
            documento.style.setProperty('--consulta-barra-reserva', altura + 'px');
        }
        function focoVisivel(e) {
            if (barra.contains(e.target) || e.target.closest('[role="dialog"],dialog,.cfa-relacao')) return;
            var alvo = e.target.closest('label.fonte-opt') || e.target;
            var r = alvo.getBoundingClientRect(), limite = barra.getBoundingClientRect().top - 16;
            if (!barra.hidden && r.bottom > limite && r.top < innerHeight) {
                window.scrollBy({ top: r.bottom - limite, behavior: 'instant' });
            }
        }
        var observer = new ResizeObserver(medir);
        observer.observe(barra);
        raiz.addEventListener('focusin', focoVisivel);
        medir();
        window._cleanupFunctions = window._cleanupFunctions || {};
        window._cleanupFunctions.consultaBarra = function () {
            observer.disconnect();
            raiz.removeEventListener('focusin', focoVisivel);
            documento.style.removeProperty('--consulta-barra-reserva');
        };
    };
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', window.initConsultaBarra);
    else window.initConsultaBarra();
})();
