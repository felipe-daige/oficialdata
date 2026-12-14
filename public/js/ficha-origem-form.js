(function () {
    'use strict';

    // Vale para POST nativo (inclusive Google) e para os fetches que constroem FormData.
    document.addEventListener('formdata', (evento) => {
        if (!evento.target.querySelector('[data-ficha-origem]')) return;

        try {
            const salva = localStorage.getItem('ficha_origem');
            const em = Date.parse(JSON.parse(salva)?.em);
            const idade = Date.now() - em;
            const umMes = 30 * 24 * 60 * 60 * 1000;
            if (idade >= 0 && idade < umMes) {
                evento.formData.set('origem_utm', salva);
            }
        } catch {
            // A origem é opcional e pode estar ausente ou ilegível.
        }
    }, true);
})();
