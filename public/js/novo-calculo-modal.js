// Seletor de calculadora do botão "Novo cálculo".
// Ver resources/views/autenticado/partials/modal-novo-calculo.blade.php.
//
// JS puro, sem framework nem build — mesmo padrão dos demais bundles de página
// (public/js/*.js + window.init<Pagina> chamado pelo SPA em resources/js/spa.js).

(function () {
    'use strict';

    window.initNovoCalculoModal = function initNovoCalculoModal() {
        const modal = document.getElementById('modal-novo-calculo');
        if (!modal) return;
        // O SPA dedupa o <script src>, mas chama o init a cada navegação; sem
        // esta trava os listeners empilhariam e um clique abriria/fecharia N vezes.
        if (modal.dataset.modalInit === '1') return;
        modal.dataset.modalInit = '1';

        // O botão que abre vive fora do modal e é re-renderizado a cada troca de
        // tela do SPA, então a escuta é delegada no document — não no botão.
        // Abrir/fechar passam pelo componente `x-modal-painel`: ele trava o scroll do corpo e
        // centraliza sobre a área de conteúdo (a sidebar desloca o centro da janela no desktop).
        const abrir = () => {
            window.modalPainel('modal-novo-calculo', true);
            const primeiro = modal.querySelector('a[href]');
            if (primeiro) primeiro.focus();
        };

        const fechar = () => window.modalPainel('modal-novo-calculo', false);

        // O X da faixa chama esta função por nome (o componente monta o `onclick`).
        window.fecharNovoCalculo = fechar;

        document.addEventListener('click', (ev) => {
            // O modal pode ter sido removido do DOM por uma navegação SPA; sem
            // esta guarda o listener sobreviveria mexendo num nó órfão.
            if (!document.body.contains(modal)) return;

            if (ev.target.closest('[data-abrir-novo-calculo]')) {
                ev.preventDefault();
                abrir();
                return;
            }

            if (ev.target.closest('[data-fechar-novo-calculo]')) {
                ev.preventDefault();
                fechar();
                return;
            }

            // Clique num dos cards navega (data-link, tratado pelo SPA): fecha
            // para o modal não reaparecer sobre a tela de destino.
            if (ev.target.closest('#modal-novo-calculo a[href]')) {
                fechar();
            }
        });

        // Esc fica com o componente (listener único e global); aqui ele empilhava um por init.
    };

    // Primeira carga (hit direto na URL): o SPA só chama o init nas NAVEGAÇÕES,
    // então sem este boot o arquivo definia a função e nunca a executava — o
    // botão não abria nada até o usuário navegar para outra tela e voltar.
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', window.initNovoCalculoModal);
    } else {
        window.initNovoCalculoModal();
    }
})();
