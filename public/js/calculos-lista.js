(function () {
    'use strict';
    window.initCalculosLista = function () {
        const lista = document.getElementById('calculos-lista');
        const modal = document.getElementById('modal-excluir-calculo');
        if (!lista || !modal || modal.dataset.excluirInit) return;
        modal.dataset.excluirInit = '1';
        const cancelar = modal.querySelector('[data-excluir-cancelar]');
        const confirmar = modal.querySelector('[data-excluir-confirmar]');
        let formulario = null;
        let origem = null;
        let enviando = false;
        const fechar = () => {
            if (enviando) return;
            window.modalPainel(modal.id, false);
            formulario = null;
            if (origem?.isConnected) origem.focus();
        };
        window.fecharExclusaoCalculo = fechar;
        lista.addEventListener('submit', event => {
            const form = event.target.closest('[data-excluir-calculo]');
            if (!form) return;
            event.preventDefault();
            if (enviando) return;
            formulario = form;
            origem = event.submitter || form.querySelector('button');
            const rascunho = form.dataset.rascunho === '1';
            modal.querySelector('#modal-excluir-calculo-titulo').textContent = rascunho ? 'Excluir rascunho?' : 'Excluir cálculo?';
            modal.querySelector('[data-excluir-descricao]').textContent = rascunho
                ? 'O preenchimento deste rascunho será apagado.'
                : 'Este cálculo e seus lançamentos serão apagados.';
            modal.querySelector('[data-excluir-tipo]').textContent = (rascunho ? 'Rascunho' : 'Cálculo salvo') + ' · ' + form.dataset.tipo;
            modal.querySelector('[data-excluir-nome]').textContent = form.dataset.titulo;
            confirmar.textContent = rascunho ? 'Excluir rascunho' : 'Excluir cálculo';
            window.modalPainel(modal.id, true);
            cancelar.focus();
        });
        cancelar.addEventListener('click', fechar);
        confirmar.addEventListener('click', () => {
            if (!formulario || enviando) return;
            enviando = true;
            modal.querySelectorAll('button').forEach(button => { button.disabled = true; });
            confirmar.textContent = 'Excluindo…';
            HTMLFormElement.prototype.submit.call(formulario);
        });
        modal.addEventListener('keydown', event => {
            if (event.key === 'Escape') { event.preventDefault(); event.stopPropagation(); fechar(); }
            if (event.key !== 'Tab' || enviando) return;
            const botoes = [...modal.querySelectorAll('button:not(:disabled)')];
            const primeiro = botoes[0], ultimo = botoes[botoes.length - 1];
            if (event.shiftKey && document.activeElement === primeiro) { event.preventDefault(); ultimo.focus(); }
            else if (!event.shiftKey && document.activeElement === ultimo) { event.preventDefault(); primeiro.focus(); }
        });
    };
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', window.initCalculosLista);
    else window.initCalculosLista();
})();
