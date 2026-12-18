(() => {
    const form = document.querySelector('[data-pessoa-form]');
    const { documento, nascimento } = form.elements;
    if (documento) {
        const ajustar = () => {
            const pj = window.FichaMascaras.normalizarDocumento(documento.value).length === 14;
            nascimento.disabled = pj;
            nascimento.parentElement.hidden = pj;
        };
        documento.addEventListener('input', ajustar);
        ajustar();
    }

    form.addEventListener('input', ({ target }) => {
        if (!target.matches('input[aria-describedby]')) return;
        target.removeAttribute('aria-invalid');
        document.getElementById('erro-' + target.name).textContent = '';
    });

    const botao = form.querySelector('button');
    const rotulo = botao.textContent;
    const falha = form.querySelector('[data-falha]');
    form.addEventListener('submit', async evento => {
        evento.preventDefault();
        if (botao.disabled) return;
        botao.disabled = true;
        botao.textContent = 'Salvando...';
        falha.textContent = '';
        try {
            const resposta = await fetch(form.action, {
                method: 'POST', body: new FormData(form), headers: { Accept: 'application/json' },
            });
            const dados = await resposta.json();
            if (resposta.ok && dados.url) {
                window.top.location.assign(dados.url);
                return;
            }
            if (resposta.status !== 422) throw new Error();
            for (const campo of form.querySelectorAll('input[aria-describedby]')) {
                const erro = dados.errors[campo.name]?.[0] || '';
                document.getElementById('erro-' + campo.name).textContent = erro;
                campo.setAttribute('aria-invalid', String(!!erro));
            }
            form.querySelector('[aria-invalid="true"]')?.focus();
        } catch {
            falha.textContent = 'Não foi possível salvar. Tente novamente.';
        }
        botao.disabled = false;
        botao.textContent = rotulo;
    });
})();
