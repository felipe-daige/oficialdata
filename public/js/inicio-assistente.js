window.initInicioAssistente = () => {
    const root = document.querySelector('[data-inicio-assistente]');
    if (!root || root.dataset.ready) return;
    root.dataset.ready = '1';
    const input = root.querySelector('textarea');
    if (!input) return;
    // Pilula de uma linha: o campo nasce com a altura do botao e cresce com o texto (teto no CSS).
    const ajustar = () => {
        input.style.height = 'auto';
        input.style.height = `${Math.min(input.scrollHeight, 180)}px`;
    };
    input.addEventListener('input', ajustar);
    if (input.value) ajustar();
    root.querySelectorAll('[data-pedido]').forEach(button => {
        button.addEventListener('click', () => {
            input.value = button.dataset.pedido;
            ajustar();
            input.focus();
        });
    });
};
if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', window.initInicioAssistente);
} else {
    window.initInicioAssistente();
}
