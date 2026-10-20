(function () {
    'use strict';
    if (window.initEsperaDocumentos) { window.initEsperaDocumentos(); return; }
    let currentRoot = null;
    function init() {
        const root = document.getElementById('espera-documentos');
        if (!root || (root === currentRoot && root.dataset.initialized === '1')) return;
        window._cleanupFunctions?.esperaDocumentos?.();
        currentRoot = root;
        root.dataset.initialized = '1';
        const abort = new AbortController();
        let timer = null, closed = false, polling = false, failures = 0, finished = false;
        const content = root.querySelector('[data-espera-conteudo]');
        const status = root.querySelector('[data-espera-conexao]');
        function cleanup() {
            closed = true; clearTimeout(timer); abort.abort();
            document.removeEventListener('visibilitychange', onVisible);
            window.removeEventListener('pagehide', cleanup);
            delete root.dataset.initialized;
            if (currentRoot === root) currentRoot = null;
        }
        function schedule() { if (!closed && !finished) timer = setTimeout(poll, Math.min(120000, 30000 * (failures + 1))); }
        function onVisible() { if (!document.hidden && !closed) { clearTimeout(timer); poll(); } }
        async function poll() {
            if (closed || polling || finished) return;
            if (!root.isConnected) { cleanup(); return; }
            if (document.hidden) { schedule(); return; }
            polling = true;
            try {
                const url = new URL(root.dataset.url, location.href);
                url.searchParams.set('espera_documentos', '1');
                const response = await fetch(url, {signal:abort.signal, credentials:'same-origin', cache:'no-store', headers:{Accept:'application/json','X-Requested-With':'XMLHttpRequest'}});
                if (closed || !root.isConnected) return;
                if ([401,403,404].includes(response.status)) {
                    status.textContent = 'A sessão ou o acesso mudou. Reabra esta consulta pelo histórico.';
                    cleanup(); return;
                }
                if (!response.ok) throw new Error('Acompanhamento indisponível');
                const data = await response.json();
                if (!data.success || !data.espera_documentos || typeof data.html !== 'string') throw new Error('Resposta incompleta');
                if (closed || !root.isConnected) return;
                failures = 0; status.textContent = '';
                const snapshot = data.espera_documentos;
                // Foco × faixa compacta também decide se a mesa nasce recolhida: mudou, recarrega.
                const mudouLayout = snapshot.total > 0 && 'compacta' in snapshot && root.dataset.compacta !== undefined
                    && (snapshot.compacta ? '1' : '0') !== root.dataset.compacta;
                if (snapshot.total === 0 || mudouLayout) {
                    finished = true;
                    status.textContent = mudouLayout ? 'Atualizando os resultados…' : 'A espera terminou. Atualizando os resultados…';
                    // Uma única navegação, inclusive para falha terminal: o resultado informa o desfecho.
                    const url = root.dataset.detailUrl;
                    // A entrega mudou no servidor. Não restaurar HTML de espera guardado antes dela.
                    document.dispatchEvent(new CustomEvent('spa:conteudo-atualizado', {detail:{prefixo:'/app/consulta'}}));
                    cleanup();
                    if (window.navigateTo) window.navigateTo(url, {updateHistory:false});
                    else location.assign(url);
                    return;
                }
                if (root.dataset.assinatura !== snapshot.assinatura) {
                    const open = [...content.querySelectorAll('details[open]')].map(el => el.closest('[data-espera-id]').dataset.esperaId);
                    const focused = document.activeElement?.closest('[data-espera-id]')?.dataset.esperaId;
                    const focusTag = document.activeElement?.tagName;
                    content.innerHTML = data.html;
                    for (const card of content.querySelectorAll('[data-espera-id]')) {
                        if (open.includes(card.dataset.esperaId)) card.querySelector('details').open = true;
                        if (card.dataset.esperaId === focused) card.querySelector(focusTag === 'SUMMARY' ? 'summary' : 'a')?.focus({preventScroll:true});
                    }
                    root.dataset.assinatura = snapshot.assinatura;
                }
            } catch (error) {
                if (!closed && error.name !== 'AbortError') {
                    failures++;
                    status.textContent = 'Não foi possível atualizar agora. O pedido continua em acompanhamento; tentaremos novamente.';
                }
            } finally { polling = false; schedule(); }
        }
        window._cleanupFunctions = window._cleanupFunctions || {};
        window._cleanupFunctions.esperaDocumentos = cleanup;
        document.addEventListener('visibilitychange', onVisible);
        window.addEventListener('pagehide', cleanup, {once:true});
        poll();
    }
    window.initEsperaDocumentos = init;
    // Snapshots do histórico podem vir sem scripts, mas com data-initialized do DOM anterior.
    document.addEventListener('spa:navegou', init);
    window.addEventListener('pageshow', event => { if (event.persisted) init(); });
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init, {once:true});
    else init();
})();
