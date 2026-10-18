(function () {
    'use strict';
    if (window.initCndMultiUf) { window.initCndMultiUf(); return; }
    let current = null;
    function init() {
        const root = document.getElementById('cnd-multiuf-painel');
        if (!root || (root === current && root.dataset.initialized === '1')) return;
        window._cleanupFunctions?.cndMultiUf?.();
        current = root; root.dataset.initialized = '1';
        const abort = new AbortController();
        let timer, busy = false, closed = false;
        const content = root.querySelector('[data-cnd-conteudo]');
        const note = root.querySelector('[data-cnd-conexao]');
        let html = content.innerHTML;
        async function poll() {
            if (closed || busy || !root.isConnected || root.dataset.pendente !== '1') return;
            if (document.hidden) { timer = setTimeout(poll, 3000); return; }
            busy = true;
            try {
                const res = await fetch(root.dataset.url, { signal: abort.signal, credentials: 'same-origin', headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
                if ([401, 403, 404].includes(res.status)) { root.dataset.pendente = '0'; throw new Error('acesso'); }
                if (!res.ok) throw new Error('rede');
                const data = await res.json();
                if (closed || !root.isConnected) return;
                if (!data.success || typeof data.html !== 'string') throw new Error('rede');
                if (data.html !== html) {
                    const focused = content.contains(document.activeElement) ? document.activeElement.closest('a')?.getAttribute('href') : null;
                    html = data.html; content.innerHTML = html;
                    if (focused) Array.from(content.querySelectorAll('a')).find(a => a.getAttribute('href') === focused)?.focus({ preventScroll: true });
                }
                root.dataset.pendente = data.pendente ? '1' : '0';
                note.textContent = '';
            } catch (e) {
                if (!closed && e.name !== 'AbortError') note.textContent = root.dataset.pendente === '1'
                    ? 'Conexão interrompida. Tentando atualizar os estados novamente…' : 'Não foi possível atualizar. Reabra a consulta para continuar.';
            } finally {
                busy = false;
                if (!closed && root.isConnected && root.dataset.pendente === '1') timer = setTimeout(poll, 3000);
            }
        }
        const resume = () => { clearTimeout(timer); poll(); };
        document.addEventListener('visibilitychange', resume);
        window._cleanupFunctions = window._cleanupFunctions || {};
        window._cleanupFunctions.cndMultiUf = () => { closed = true; clearTimeout(timer); abort.abort(); document.removeEventListener('visibilitychange', resume); root.dataset.initialized = '0'; };
        poll();
    }
    window.initCndMultiUf = init;
    document.addEventListener('spa:navegou', init);
    window.addEventListener('pageshow', init);
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init); else init();
})();
