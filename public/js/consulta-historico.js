(() => {
    const inicializados = new WeakSet();
    window.initConsultaHistorico = function () {
        const root = document.getElementById('consultas-historico-container');
        if (!root || inicializados.has(root)) return;
        inicializados.add(root);
        const form = root.querySelector('form');
        const aviso = root.querySelector('[data-historico-aviso]');
        const resultados = root.querySelector('[data-historico-resultados]');
        let timer, controller, sequencia = 0;

        async function buscar(url) {
            clearTimeout(timer);
            controller?.abort();
            const atual = ++sequencia;
            controller = new AbortController();
            url ||= new URL(form.action);
            if (!url.search) {
                for (const [chave, valor] of new FormData(form)) {
                    if (valor.trim()) url.searchParams.set(chave, valor.trim());
                }
            }
            if (!form.reportValidity()) return;
            aviso.textContent = 'Buscando consultas…';
            resultados.setAttribute('aria-busy', 'true');
            try {
                const response = await fetch(url, {
                    headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'text/html' },
                    signal: controller.signal,
                });
                if (!response.ok || response.redirected) throw new Error('Resposta inválida');
                const doc = new DOMParser().parseFromString(await response.text(), 'text/html');
                const novaLista = doc.querySelector('[data-historico-resultados]');
                const contagem = doc.querySelector('[data-historico-contagem]');
                if (!novaLista || !contagem) throw new Error('Resposta inválida');
                if (atual !== sequencia || !root.isConnected) return;
                resultados.innerHTML = novaLista.innerHTML;
                root.querySelector('[data-historico-contagem]').textContent = contagem.textContent;
                const badge = root.querySelector('.hc-filtros .bg-gray-200');
                if (badge) badge.remove();
                aviso.textContent = contagem.textContent.trim();
                history.replaceState(history.state, '', url.pathname + url.search);
            } catch (error) {
                if (error.name !== 'AbortError' && atual === sequencia && root.isConnected) {
                    aviso.textContent = 'Não foi possível atualizar. Tente novamente em Buscar consultas.';
                }
            } finally {
                if (atual === sequencia) resultados.removeAttribute('aria-busy');
            }
        }
        form.addEventListener('submit', event => { event.preventDefault(); buscar(); });
        form.addEventListener('input', event => {
            if (event.target.name !== 'busca' || event.isComposing) return;
            clearTimeout(timer);
            controller?.abort();
            ++sequencia;
            timer = setTimeout(() => buscar(), 350);
        });
        form.addEventListener('change', event => {
            if (event.target.name !== 'busca') buscar();
        });
        root.addEventListener('click', event => {
            const link = event.target.closest('a[href]');
            if (!link || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
            const url = new URL(link.href);
            if (url.pathname !== '/app/consulta/historico') return;
            event.preventDefault();
            event.stopPropagation();
            if (!url.search) {
                for (const field of form.querySelectorAll('input, select')) field.value = '';
            }
            buscar(url);
        });
    };
    window.initConsultaHistorico();
})();
