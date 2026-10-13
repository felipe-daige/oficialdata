/* Detalhes dos relatórios: delegação persistente para DOM inicial e navegação SPA. */
(function () {
    if (window._relatoriosConteudoInstalado) return;
    window._relatoriosConteudoInstalado = true;

    function preparar(modal) {
        if (modal._conteudoEstado) return modal._conteudoEstado;
        var estado = { gatilho: null, overflowAnterior: null, iniciouFora: false };
        modal._conteudoEstado = estado;

        function fora(ev) {
            var caixa = modal.getBoundingClientRect();
            return ev.clientX < caixa.left || ev.clientX > caixa.right || ev.clientY < caixa.top || ev.clientY > caixa.bottom;
        }

        estado.restaurar = function () {
            if (estado.overflowAnterior !== null) {
                document.body.style.overflow = estado.overflowAnterior;
                estado.overflowAnterior = null;
            }
            if (estado.gatilho && estado.gatilho.isConnected) estado.gatilho.focus({ preventScroll: true });
            estado.gatilho = null;
        };
        modal.addEventListener('pointerdown', function (ev) { estado.iniciouFora = ev.target === modal && fora(ev); });
        modal.addEventListener('keydown', function (ev) {
            if (ev.key !== 'Tab') return;
            var focaveis = modal.querySelectorAll('button:not(:disabled), [tabindex="0"]');
            var primeiro = focaveis[0];
            var ultimo = focaveis[focaveis.length - 1];
            if (ev.shiftKey && document.activeElement === primeiro) {
                ev.preventDefault();
                ultimo.focus();
            } else if (!ev.shiftKey && document.activeElement === ultimo) {
                ev.preventDefault();
                primeiro.focus();
            }
        });
        modal.addEventListener('click', function (ev) {
            if (ev.target.closest('[data-rel-conteudo-fechar]') || (estado.iniciouFora && ev.target === modal && fora(ev))) modal.close();
            estado.iniciouFora = false;
        });
        modal.addEventListener('close', estado.restaurar);
        return estado;
    }

    document.addEventListener('click', function (ev) {
        var botao = ev.target.closest('[data-rel-conteudo]');
        if (!botao) return;
        var raiz = botao.closest('#relatorios-container');
        if (!raiz) return;
        var modal = raiz.querySelector('#rel-conteudo-modal');
        var modelo = raiz.querySelector('#rel-conteudo-' + botao.dataset.relConteudo);
        if (!modal || !modelo || modal.open) return;
        var estado = preparar(modal);
        estado.gatilho = botao;
        modal.querySelector('#rel-conteudo-titulo').textContent = modelo.dataset.titulo;
        var corpo = modal.querySelector('#rel-conteudo-corpo');
        corpo.replaceChildren(modelo.content.cloneNode(true));
        estado.overflowAnterior = document.body.style.overflow;
        document.body.style.overflow = 'hidden';
        modal.showModal();
        corpo.scrollTop = 0;

        // Registrado a cada abertura: o SPA limpa o registro ao trocar a página.
        window._cleanupFunctions = window._cleanupFunctions || {};
        window._cleanupFunctions.relatoriosConteudo = function () {
            estado.gatilho = null;
            if (modal.open) modal.close();
            estado.restaurar();
        };
    });
})();
