// Downloads nativos preservam sessão, streaming e o gerenciador de arquivos do navegador.
if (!window.Downloads) {
    let ativo = null;
    // A folha animada do layout (x-arquivo-andamento, 15/12/2026): `baixar` no download; quem envia arquivos pede
    // `enviar` com o próprio texto (Meus Arquivos). Sem o modelo na página, a roda de antes.
    // `janela: false` é para quem mostra o andamento por conta própria (o modal "Gerar relatório"): a trava e o
    // botão ocupado continuam, só a janela global não abre.
    function begin(button, { modo = 'baixar', titulo = 'Preparando download…', texto = 'Aguarde enquanto o arquivo é gerado.', janela = true } = {}) {
        if (ativo) return null;
        const disabled = button?.disabled;
        const busy = button?.getAttribute('aria-busy');
        if (button) { button.setAttribute('aria-busy', 'true'); if ('disabled' in button) button.disabled = true; }
        const soltar = () => {
            ativo = null;
            if (button) {
                if ('disabled' in button) button.disabled = disabled;
                if (busy === null) button.removeAttribute('aria-busy'); else button.setAttribute('aria-busy', busy);
            }
        };
        if (!janela) {
            ativo = true;
            let solto = false;
            return () => { if (!solto) { solto = true; soltar(); } };
        }
        const anterior = document.activeElement;
        const modal = document.createElement('dialog');
        modal.className = 'download-progress';
        modal.setAttribute('aria-labelledby', 'download-progress-title');
        modal.innerHTML = '<div class="download-progress-content"><span class="download-progress-spinner" aria-hidden="true"></span><div role="status"><strong id="download-progress-title"></strong><p></p></div></div>';
        modal.querySelector('#download-progress-title').textContent = titulo;
        modal.querySelector('p').textContent = texto;
        const modelo = document.querySelector('template[data-arquivo-andamento-modelo]');
        const folha = modelo?.content.firstElementChild?.cloneNode(true);
        if (folha) {
            folha.dataset.modo = modo;
            modal.querySelector('.download-progress-spinner').replaceWith(folha);
        }
        document.body.appendChild(modal);
        modal.addEventListener('cancel', event => event.preventDefault());
        ativo = modal;
        modal.showModal();
        let encerrado = false;
        return () => {
            if (encerrado) return;
            encerrado = true;
            modal.close(); modal.remove();
            soltar();
            if (anterior?.isConnected) anterior.focus({ preventScroll: true });
        };
    }
    // onAviso (resposta da fila) e onErro tomam o lugar do toast quando a tela mostra o desfecho por conta própria.
    function native(url, { button, form, onDone, onAviso, onErro, janela = true } = {}) {
        const parsed = new URL(url, location.href);
        if (parsed.origin !== location.origin) return false;
        const done = begin(button, { janela });
        if (!done) return false;
        const token = 'd' + crypto.randomUUID().replaceAll('-', '');
        const cookie = 'od_download_' + token;
        const frame = document.createElement('iframe');
        frame.name = token; frame.hidden = true;
        let poll, timeout, finished = false;
        const finish = (error, aviso) => {
            if (finished) return;
            finished = true;
            clearInterval(poll); clearTimeout(timeout);
            document.cookie = cookie + '=; path=/; max-age=0';
            done();
            // A resposta pode ainda estar sendo transferida para o disco.
            setTimeout(() => frame.remove(), 60000);
            if (error && onErro) onErro(error);
            else if (!error && aviso && onAviso) onAviso(aviso);
            else if (error || aviso) {
                if (window.showToast) window.showToast(error || aviso, error ? 'error' : 'info');
                else window.alert(error || aviso);
            } else onDone?.();
        };
        frame.addEventListener('load', () => {
            try {
                const doc = frame.contentDocument;
                // Arquivo grande vai para a fila: a resposta avisa onde ele vai estar.
                const aviso = doc?.querySelector('[data-aviso-download]')?.textContent.trim();
                if (aviso) finish(null, aviso);
                else if (doc?.location.href !== 'about:blank' && doc?.body?.textContent.trim()) {
                    finish('Não foi possível baixar o arquivo. Confira sua sessão e tente novamente.');
                }
            } catch { finish('Não foi possível baixar o arquivo. Tente novamente.'); }
        });
        document.body.appendChild(frame);
        poll = setInterval(() => {
            if (document.cookie.split('; ').some(item => item.startsWith(cookie + '='))) finish();
        }, 200);
        timeout = setTimeout(() => finish('O download demorou mais que o esperado. Tente novamente.'), 260000);
        try {
            if (form) {
                form.target = token;
                const input = document.createElement('input');
                input.type = 'hidden'; input.name = 'download_token'; input.value = token;
                form.appendChild(input);
                HTMLFormElement.prototype.submit.call(form);
                input.remove();
            } else {
                parsed.searchParams.set('download_token', token);
                frame.src = parsed.href;
            }
        } catch { finish('Não foi possível iniciar o download. Tente novamente.'); }
        return true;
    }
    window.Downloads = { begin, download: native, form: (form, options) => native(form.action, { ...options, form }) };
    document.addEventListener('click', event => {
        const link = event.target.closest?.('a[href]');
        if (!link || event.defaultPrevented || event.button !== 0) return;
        const url = new URL(link.href, location.href);
        if (url.origin !== location.origin || !/^https?:$/.test(url.protocol)) return;
        if (url.searchParams.has('preview') || link.id === 'preview-arquivo-abrir') return;
        const download = link.hasAttribute('data-download') || /(?:\.pdf|\/pdf|exportar-pdf|\/baixar|\/download|\/comprovante)(?:$|\/)/i.test(url.pathname)
            || url.searchParams.get('formato') === 'pdf';
        if (!download) return;
        event.preventDefault(); event.stopImmediatePropagation();
        native(url.href, { button: link });
    }, true);
    document.addEventListener('submit', event => {
        const form = event.target;
        if (!/pdf(?:$|\?)/i.test(form.action)) return;
        event.preventDefault();
        window.Downloads.form(form, { button: event.submitter });
    }, true);
}
