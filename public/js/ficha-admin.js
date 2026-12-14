document.querySelectorAll('[data-acao-admin]').forEach((form) => {
    const botao = form.querySelector('button[type="submit"]');

    form.addEventListener('submit', (evento) => {
        if (botao.disabled) {
            evento.preventDefault();
            return;
        }
        botao.disabled = true;
    });
    window.addEventListener('pageshow', () => { botao.disabled = false; });
});

if (navigator.clipboard) {
    document.querySelectorAll('[data-copiar]').forEach((botao) => {
        botao.hidden = false;
        botao.addEventListener('click', async () => {
            const retorno = botao.parentElement.querySelector('[role="status"]');
            try {
                await navigator.clipboard.writeText(botao.dataset.copiar);
                retorno.textContent = 'Copiado';
            } catch {
                retorno.textContent = 'Selecione o protocolo para copiar.';
            }
        });
    });
}
