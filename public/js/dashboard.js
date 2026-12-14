// public/js/dashboard.js
// Tela inicial (entrega 2 da navegação, 10/12/2026). Exposto como window.initDashboard(): o spa.js
// chama a função a cada navegação para /app/dashboard (e na carga inicial). Arquivo externo é
// deduplicado pelo SPA e não roda de novo nas voltas, por isso nada de IIFE que liga sozinho.
(function () {
    window.initDashboard = function () {
        var form = document.querySelector('[data-inicio-busca]');
        if (!form || form.dataset.ligado) return;
        form.dataset.ligado = '1';
        // O servidor reconhece o formato (App\Support\BuscaInicio) e redireciona; a navegação do
        // SPA é um fetch que segue o redirect. Sem SPA, o GET do formulário faz o mesmo.
        form.addEventListener('submit', function (evento) {
            if (typeof window.navigateTo !== 'function') return;
            evento.preventDefault();
            var termo = form.querySelector('input[name="q"]').value.trim();
            window.navigateTo(form.getAttribute('action') + (termo ? '?q=' + encodeURIComponent(termo) : ''));
        });
    };
})();
