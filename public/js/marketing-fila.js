// Troca de lead sem recarregar a fila. A lista é longa e rolada; recarregar a página a cada
// clique jogava o operador de volta ao topo — o mesmo motivo do `[data-spa-list]` da paginação.
//
// 🔴 Função nomeada (não IIFE) porque precisa rebindar depois da 1ª navegação do SPA. `spa.js`
// deduplica scripts externos por PATH (`_scriptsCarregados`) e, quando o path já foi carregado,
// só reexecuta o que está declarado em `data-spa-init` no `<script>` — nunca o arquivo inteiro de
// novo (ver `resources/js/spa.js`, função `executarScripts`). Sem isto, sair de `/app/marketing`
// e voltar deixava o clique cair no `[data-link]` genérico: swap completo do `#app`, perdendo a
// posição de rolagem da fila — exatamente o que este arquivo existe para evitar, em silêncio.
function initMarketingFila() {
    'use strict';

    function trocarLead(event) {
        const link = event.target.closest('[data-mkt-lead]');
        if (!link) return;

        event.preventDefault();
        // 🔴 A âncora também leva `data-link` (fallback: se este script não tivesse carregado, o
        // SPA ainda navegaria em vez de um reload cru do navegador). Sem `stopPropagation` o
        // clique continua subindo até o listener global de `[data-link]` em `spa.js`, que faria
        // um swap completo do `#app` por cima deste — undoing exatamente o que este arquivo existe
        // para evitar (perder a posição de rolagem da fila).
        event.stopPropagation();

        const painel = document.getElementById('mkt-painel');
        if (!painel) return;

        painel.setAttribute('aria-busy', 'true');

        fetch(link.href, { headers: { 'X-Requested-With': 'XMLHttpRequest' } })
            .then((r) => {
                if (!r.ok) throw new Error('HTTP ' + r.status);
                return r.text();
            })
            .then((html) => {
                const doc = new DOMParser().parseFromString(html, 'text/html');
                const novo = doc.getElementById('mkt-painel');
                if (novo) painel.innerHTML = novo.innerHTML;

                document.querySelectorAll('[data-mkt-lead]').forEach((a) => {
                    a.removeAttribute('style');
                    a.removeAttribute('aria-current');
                    a.classList.remove('bg-gray-50');
                });
                link.style.boxShadow = 'inset 3px 0 0 #0b1f3a';
                link.setAttribute('aria-current', 'true');
                link.classList.add('bg-gray-50');

                window.history.pushState({}, '', link.href);
            })
            .catch((erro) => {
                // Silêncio aqui viraria "cliquei e não aconteceu nada", indistinguível de bug.
                console.error('marketing-fila: falha ao trocar de lead', erro);
                window.location.href = link.href;
            })
            .finally(() => painel.removeAttribute('aria-busy'));
    }

    const fila = document.getElementById('mkt-fila');
    if (!fila) return;

    // Delegado: as linhas são substituídas quando o filtro muda, e listener por linha vazaria.
    fila.addEventListener('click', trocarLead);

    // 🔴 Objeto chaveado por NOME, nunca array: é a forma que `spa.js` espera em toda a base
    // (`Object.values(window._cleanupFunctions)` na limpeza, depois reset para `{}`) — `.push()`
    // quebraria com TypeError no primeiro cleanup que outro script registrasse depois deste.
    window._cleanupFunctions = window._cleanupFunctions || {};
    window._cleanupFunctions.marketingFila = function () {
        fila.removeEventListener('click', trocarLead);
    };
}

window.initMarketingFila = initMarketingFila;
initMarketingFila();
