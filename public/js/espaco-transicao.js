(function () {
    'use strict';

    const form = document.getElementById('conectar-api');
    const link = document.querySelector('[data-transicao-destino]');
    if (!form && !link) return;
    document.documentElement.classList.add('transicao-auto');

    // Permite pintar o estado de carregamento antes de iniciar a navegação.
    requestAnimationFrame(function () {
        requestAnimationFrame(function () {
            if (form) HTMLFormElement.prototype.submit.call(form);
            else window.location.replace(link.href);
        });
    });

    setTimeout(function () {
        const status = document.querySelector('[data-transicao-status]');
        if (status) status.textContent = 'Está demorando um pouco. Use Continuar para entrar.';
        document.documentElement.classList.remove('transicao-auto');
    }, 8000);

    // O POST de passagem é de uso único: Voltar não deve reenviá-lo pelo cache.
    window.addEventListener('pageshow', function (event) {
        if (event.persisted) window.location.replace(link ? link.href : new URL('/entrar', form.action).href);
    });
})();
