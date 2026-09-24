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

    /** Abaixo de `lg` fila e painel se revezam; em `lg+` convivem lado a lado. */
    function noMobile() {
        return window.matchMedia('(max-width: 1023px)').matches;
    }

    /**
     * Qual painel ocupa a tela no MOBILE: a fila ou a ficha do lead.
     *
     * 🔴 `max-lg:hidden`, nunca `hidden` cru — `hidden` fecharia o painel em toda largura e
     * derrubaria o split do desktop junto. Quem decide por largura é a variante do Tailwind.
     *
     * Só empilha histórico no mobile: no desktop clicar leads não muda nada visível, e cada
     * clique viraria uma entrada inútil no Voltar do navegador.
     */
    function mostrarPainel(qual, historico) {
        const fila = document.getElementById('mkt-fila');
        const painel = document.getElementById('mkt-painel');
        if (!fila || !painel) return;

        fila.classList.toggle('max-lg:hidden', qual === 'painel');
        painel.classList.toggle('max-lg:hidden', qual !== 'painel');

        if (historico && noMobile()) {
            window.history.pushState({ mktPainel: qual }, '');
        }
    }

    /**
     * Voltar do navegador: no mobile recua da ficha para a fila; no desktop repinta o painel do
     * lead que a URL agora aponta, que antes não acontecia — a URL voltava e a tela ficava no
     * lead anterior.
     */
    function onPopState(evento) {
        if (noMobile()) {
            mostrarPainel((evento.state && evento.state.mktPainel) || 'fila', false);
            return;
        }

        const lead = new URL(window.location.href).searchParams.get('lead');
        const alvo = lead && document.querySelector('[data-mkt-lead="' + lead + '"]');
        if (alvo) carregarPainel(alvo, false);
    }

    function onVoltar(event) {
        if (event.target.closest('[data-mkt-voltar]')) mostrarPainel('fila', false);
    }

    /** Filtros avançados: abertos só no desktop. No mobile empurram a lista para fora da tela. */
    function ajustarFiltros() {
        const det = document.querySelector('#mkt-fila details[data-mkt-filtros]');
        if (det) det.open = !noMobile() && det.dataset.mktFiltros === 'ativo';
    }

    /**
     * Busca e troca o conteúdo do painel do lead daquele link.
     *
     * Separado do handler de clique porque o `popstate` também precisa dele, e ali não existe
     * evento nenhum para fechar — era o que faltava para o Voltar do navegador repintar a tela
     * em vez de só mudar a URL.
     */
    function carregarPainel(link, historico) {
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

                if (historico) window.history.pushState({ mktPainel: 'painel' }, '', link.href);
                // No mobile a ficha toma a tela: o painel nascia mais de uma tela abaixo da fila.
                mostrarPainel('painel', false);
            })
            .catch((erro) => {
                // Silêncio aqui viraria "cliquei e não aconteceu nada", indistinguível de bug.
                console.error('marketing-fila: falha ao trocar de lead', erro);
                window.location.href = link.href;
            })
            .finally(() => painel.removeAttribute('aria-busy'));
    }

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

        carregarPainel(link, true);
    }

    const fila = document.getElementById('mkt-fila');
    if (!fila) return;

    // Delegado: as linhas são substituídas quando o filtro muda, e listener por linha vazaria.
    fila.addEventListener('click', trocarLead);

    // O botão de voltar vive DENTRO do #mkt-painel, cujo innerHTML é trocado a cada lead — por
    // isso delegado no painel, não preso ao botão.
    const painelEl = document.getElementById('mkt-painel');
    if (painelEl) painelEl.addEventListener('click', onVoltar);

    window.addEventListener('popstate', onPopState);
    ajustarFiltros();

    // 🔴 Objeto chaveado por NOME, nunca array: é a forma que `spa.js` espera em toda a base
    // (`Object.values(window._cleanupFunctions)` na limpeza, depois reset para `{}`) — `.push()`
    // quebraria com TypeError no primeiro cleanup que outro script registrasse depois deste.
    window._cleanupFunctions = window._cleanupFunctions || {};
    window._cleanupFunctions.marketingFila = function () {
        fila.removeEventListener('click', trocarLead);
        if (painelEl) painelEl.removeEventListener('click', onVoltar);
        // 🔴 `popstate` é do WINDOW e sobrevive à navegação do SPA: sem remover aqui, sair de
        // /app/marketing e voltar acumula um handler por visita, e cada Voltar do navegador
        // dispararia todos eles mexendo numa fila que já não está no DOM.
        window.removeEventListener('popstate', onPopState);
    };
}

window.initMarketingFila = initMarketingFila;
initMarketingFila();
