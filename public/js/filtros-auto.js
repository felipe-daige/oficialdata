(() => {
    if (window.__filtrosAuto) return;
    window.__filtrosAuto = true;
    let timer, controller, versao = 0, renderizando = false;
    const seletor = 'form[data-filtros-auto]';
    const texto = field => field.matches('input:not([type]), input[type="text"], input[type="search"]');

    function cancelar() {
        clearTimeout(timer);
        controller?.abort();
        ++versao;
    }
    function avisar(form, mensagem) {
        let aviso = form.querySelector('[data-filtros-aviso]');
        if (!aviso) {
            aviso = document.createElement('p');
            aviso.dataset.filtrosAviso = '';
            aviso.setAttribute('role', 'status');
            aviso.style.cssText = 'flex-basis:100%;grid-column:1/-1;font-size:14px;color:var(--ui-text-soft);margin:8px 0 0';
            form.append(aviso);
        }
        aviso.textContent = mensagem;
    }
    async function buscar(form, destino) {
        cancelar();
        const inicioData = form.elements.namedItem('data_inicio');
        const fimData = form.elements.namedItem('data_fim');
        if (fimData) fimData.setCustomValidity(!destino && inicioData?.value && fimData.value && fimData.value < inicioData.value
            ? 'A data final deve ser igual ou posterior à data inicial.' : '');
        if (!form.isConnected || (!destino && !form.reportValidity())) return;
        const atual = versao;
        const url = destino || new URL(form.action);
        if (!destino) {
            url.search = '';
            for (const [nome, valor] of new FormData(form)) {
                if (nome !== 'page' && typeof valor === 'string' && valor.trim()) url.searchParams.append(nome, valor.trim());
            }
        }
        if (!window.navigateTo) { window.location.assign(url); return; }
        controller = new AbortController();
        form.setAttribute('aria-busy', 'true');
        avisar(form, 'Atualizando resultados…');
        try {
            const response = await fetch(url, {
                headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'text/html' },
                signal: controller.signal,
            });
            if (!response.ok || response.redirected) throw new Error('Resposta inválida');
            const html = await response.text();
            const doc = new DOMParser().parseFromString(html, 'text/html');
            if (!doc.querySelector(seletor)) throw new Error('Resposta inválida');
            if (atual !== versao || !form.isConnected) return;
            const foco = form.contains(document.activeElement) ? document.activeElement : null;
            const nome = foco?.name, inicio = foco?.selectionStart, fim = foco?.selectionEnd;
            renderizando = true;
            await window.navigateTo(url.toString(), { historyHtml: html, updateHistory: false, restoreScroll: window.scrollY });
            renderizando = false;
            const novoForm = document.querySelector(seletor);
            if (novoForm && new URL(novoForm.action).pathname === url.pathname) {
                avisar(novoForm, 'Resultados atualizados.');
                const campo = nome ? novoForm.elements.namedItem(nome) : null;
                campo?.focus({ preventScroll: true });
                if (campo && inicio !== null && inicio !== undefined && texto(campo)) campo.setSelectionRange(inicio, fim);
            }
        } catch (error) {
            renderizando = false;
            if (error.name !== 'AbortError' && atual === versao && form.isConnected) {
                avisar(form, 'Não foi possível atualizar. Tente novamente no botão Filtrar.');
            }
        } finally {
            form.removeAttribute('aria-busy');
        }
    }
    document.addEventListener('input', event => {
        const form = event.target.closest(seletor);
        if (!form || !texto(event.target)) return;
        cancelar();
        if (!event.isComposing) timer = setTimeout(() => buscar(form), 350);
    });
    document.addEventListener('compositionend', event => {
        const form = event.target.closest(seletor);
        if (form) { cancelar(); timer = setTimeout(() => buscar(form), 350); }
    });
    // Captura antes dos handlers antigos que submetiam selects com recarga completa.
    document.addEventListener('change', event => {
        const form = event.target.closest(seletor);
        if (!form || texto(event.target)) return;
        event.stopImmediatePropagation();
        buscar(form);
    }, true);
    document.addEventListener('submit', event => {
        if (!event.target.matches(seletor)) return;
        event.preventDefault();
        event.stopImmediatePropagation();
        buscar(event.target);
    }, true);
    document.addEventListener('click', event => {
        const link = event.target.closest('a[href]');
        const form = document.querySelector(seletor);
        if (!form || !link || event.button || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey || link.target === '_blank') return;
        const url = new URL(link.href);
        if (url.origin !== location.origin || url.pathname !== new URL(form.action).pathname || url.hash) return;
        // Somente limpar e paginação; exportação e ações de domínio ficam com suas telas.
        if (url.search && !url.searchParams.has('page')) return;
        event.preventDefault();
        event.stopImmediatePropagation();
        buscar(form, url);
    }, true);
    document.addEventListener('spa:navegacao-local', () => { if (!renderizando) cancelar(); });
    window.addEventListener('popstate', cancelar);
    window.addEventListener('pagehide', cancelar);
})();
