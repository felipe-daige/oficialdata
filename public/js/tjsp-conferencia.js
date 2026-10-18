(() => {
    if (window._tjspConferenciaAtiva) return;
    window._tjspConferenciaAtiva = true;
    document.addEventListener('click', async (evento) => {
        const botao = evento.target.closest('[data-tjsp-decisao]');
        if (!botao || botao.disabled) return;
        const item = botao.closest('[data-tjsp-vinculo]');
        const botoes = item.querySelectorAll('button');
        const feedback = item.querySelector('[data-tjsp-feedback]');
        botoes.forEach((b) => { b.disabled = true; });
        feedback.textContent = 'Registrando sua decisão…';
        try {
            const resposta = await fetch('/app/processos/' + botao.dataset.processo + '/conferencia', {
                method: 'POST',
                headers: {'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || ''},
                body: JSON.stringify({resposta: botao.dataset.tjspDecisao, vinculo_documento_id: Number(botao.dataset.vinculo)}),
            });
            if (resposta.status === 419 || resposta.status === 401) {
                throw new Error('Sua sessão expirou. Recarregue a página antes de confirmar.');
            }
            const dados = await resposta.json().catch(() => ({}));
            if (!resposta.ok || dados.ok !== true || Number(dados.vinculo_documento_id) !== Number(botao.dataset.vinculo)) {
                throw new Error(dados.erro || 'Não foi possível registrar. Tente novamente.');
            }
            item.querySelector('[data-tjsp-identidade]').textContent = dados.nivel === 'confirmado' ? 'Identidade confirmada' : 'Vínculo descartado';
            feedback.textContent = 'Decisão registrada para este documento.';
        } catch (erro) {
            feedback.textContent = erro.message || 'Falha de comunicação. Tente novamente.';
        } finally {
            botoes.forEach((b) => { b.disabled = false; });
        }
    });
})();
