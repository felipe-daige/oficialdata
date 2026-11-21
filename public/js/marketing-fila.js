// Troca de lead sem recarregar a fila. A lista é longa e rolada; recarregar a página a cada
// clique jogava o operador de volta ao topo — o mesmo motivo do `[data-spa-list]` da paginação.
//
// 🔴 Inicializador nomeado e exposto em window para rebindar após navegação do SPA. `spa.js`
// deduplica scripts externos por PATH (`_scriptsCarregados`) e, quando o path já foi carregado,
// só reexecuta o que está declarado em `data-spa-init` no `<script>` — nunca o arquivo inteiro de
// novo (ver `resources/js/spa.js`, função `executarScripts`). Sem isto, sair de `/app/marketing`
// e voltar deixava o clique cair no `[data-link]` genérico: swap completo do `#app`, perdendo a
// posição de rolagem da fila — exatamente o que este arquivo existe para evitar, em silêncio.
(function () {
const selecoesPorFila = new Map();
let raizAtiva = null;

function initMarketingFila() {
    'use strict';

    const proximaRaiz = document.getElementById('mkt-split') || document.querySelector('.mkt-record-page #mkt-painel');
    if (!proximaRaiz || proximaRaiz === raizAtiva) return;
    if (window._marketingFilaCleanup) window._marketingFilaCleanup();
    raizAtiva = proximaRaiz;
    let requisicaoPainel = null;
    let versaoPainel = 0;
    let ativo = true;
    let avancarTimer = null;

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
        if (location.pathname !== '/app/marketing') return;
        if (noMobile()) {
            mostrarPainel((evento.state && evento.state.mktPainel) || 'fila', false);
            return;
        }

        const lead = new URL(window.location.href).searchParams.get('lead');
        const alvo = lead && document.querySelector('[data-mkt-lead="' + lead + '"]');
        if (alvo) carregarPainel(alvo, false);
    }

    function onVoltar(event) {
        if (event.target.closest('[data-mkt-voltar]')) {
            mostrarPainel('fila', false);
            const url = new URL(window.location.href);
            url.searchParams.delete('lead');
            window.history.replaceState({ ...window.history.state, mktPainel: 'fila' }, '', url);
            document.querySelector('[data-mkt-lead][aria-current=true]')?.focus({preventScroll:true});
        }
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

        requisicaoPainel?.abort();
        requisicaoPainel = new AbortController();
        const versao = ++versaoPainel;

        painel.setAttribute('aria-busy', 'true');

        fetch(link.href, { signal: requisicaoPainel.signal, headers: { 'X-Requested-With': 'XMLHttpRequest' } })
            .then((r) => {
                if (!r.ok) throw new Error('HTTP ' + r.status);
                return r.text();
            })
            .then((html) => {
                if (versao !== versaoPainel || !painel.isConnected) return;
                const doc = new DOMParser().parseFromString(html, 'text/html');
                const novo = doc.getElementById('mkt-painel');
                if (!novo) throw new Error('Painel ausente');
                painel.innerHTML = novo.innerHTML;

                document.querySelectorAll('[data-mkt-lead]').forEach((a) => {
                    a.removeAttribute('style');
                    a.removeAttribute('aria-current');
                    a.classList.remove('bg-gray-50');
                });
                link.setAttribute('aria-current', 'true');

                if (historico) window.history.pushState({ mktPainel: 'painel' }, '', link.href);
                // No mobile a ficha toma a tela: o painel nascia mais de uma tela abaixo da fila.
                mostrarPainel('painel', false);
                if (noMobile()) {
                    painel.scrollIntoView({block:'start'});
                    const voltar = painel.querySelector('[data-mkt-voltar]');
                    voltar?.focus({preventScroll:true});
                }
            })
            .catch((erro) => {
                if (erro.name === 'AbortError' || versao !== versaoPainel || !painel.isConnected) return;
                // Silêncio aqui viraria "cliquei e não aconteceu nada", indistinguível de bug.
                console.error('marketing-fila: falha ao trocar de lead', erro);
                window.location.href = link.href;
            })
            .finally(() => { if (versao === versaoPainel) painel.removeAttribute('aria-busy'); });
    }

    function trocarLead(event) {
        const link = event.target.closest('[data-mkt-lead]');
        if (!link || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;

        event.preventDefault();
        // 🔴 A âncora também leva `data-link` (fallback: se este script não tivesse carregado, o
        // SPA ainda navegaria em vez de um reload cru do navegador). Sem `stopPropagation` o
        // clique continua subindo até o listener global de `[data-link]` em `spa.js`, que faria
        // um swap completo do `#app` por cima deste — undoing exatamente o que este arquivo existe
        // para evitar (perder a posição de rolagem da fila).
        event.stopPropagation();

        carregarPainel(link, true);
    }

    // ═══════════════════════════════════════════════════════════════════════════════════════
    // Mutirão de boas-vindas: marcar vários e disparar com intervalo.
    // ═══════════════════════════════════════════════════════════════════════════════════════

    /**
     * 🔴 A seleção vive FORA do DOM da fila.
     *
     * `#mkt-fila` é reinjetado inteiro a cada troca de lead (`carregarPainel`), e ler as caixas
     * marcadas na hora de disparar perderia tudo que foi marcado antes do último clique. O Set é a
     * verdade; as caixas são só o reflexo dele, repintado por `refletirSelecao()`.
     */
    const urlSelecao = new URL(location.href);
    urlSelecao.searchParams.delete('lead');
    urlSelecao.searchParams.sort();
    const chaveSelecao = urlSelecao.pathname + urlSelecao.search;
    const selecionados = new Set(selecoesPorFila.get(chaveSelecao) || []);

    function csrf() {
        const meta = document.querySelector('meta[name="csrf-token"]');
        return meta ? meta.getAttribute('content') : '';
    }

    function $id(id) {
        return document.getElementById(id);
    }

    function refletirSelecao() {
        fila.dataset.mktSelecionados = JSON.stringify(Array.from(selecionados));
        selecoesPorFila.delete(chaveSelecao);
        selecoesPorFila.set(chaveSelecao, Array.from(selecionados));
        if (selecoesPorFila.size > 24) selecoesPorFila.delete(selecoesPorFila.keys().next().value);
        fila.querySelectorAll('[data-mkt-disparo-lead]').forEach((caixa) => {
            caixa.checked = selecionados.has(caixa.dataset.mktDisparoLead);
        });

        const barra = fila.querySelector('[data-mkt-disparo-barra]');
        const conta = fila.querySelector('[data-mkt-disparo-conta]');

        if (conta) conta.textContent = String(selecionados.size);
        if (barra) barra.classList.toggle('hidden', selecionados.size === 0);

        // 🔴 Quantos, por extenso no botão: "Enviar boas-vindas" sozinho era também o rótulo do
        // envio da ficha (uma pessoa só) e foi clicado no lugar deste em 2026-10-13.
        const rotulo = fila.querySelector('[data-mkt-disparo-rotulo]');
        if (rotulo) {
            rotulo.textContent = selecionados.size === 1
                ? 'Enviar boas-vindas para 1 pessoa'
                : 'Enviar boas-vindas para as ' + selecionados.size + ' pessoas';
        }
    }

    function onSelecaoClick(event) {
        const caixa = event.target.closest('[data-mkt-disparo-lead]');
        if (caixa) {
            const id = caixa.dataset.mktDisparoLead;
            if (caixa.checked) selecionados.add(id); else selecionados.delete(id);
            refletirSelecao();
            return;
        }

        if (event.target.closest('[data-mkt-disparo-todos]')) {
            fila.querySelectorAll('[data-mkt-disparo-lead]').forEach((c) => selecionados.add(c.dataset.mktDisparoLead));
            refletirSelecao();
            return;
        }

        if (event.target.closest('[data-mkt-disparo-limpar]')) {
            selecionados.clear();
            refletirSelecao();
            return;
        }

        if (event.target.closest('[data-mkt-disparo-abrir]')) {
            abrirConfirmacao();
        }
    }

    function erroDisparo(mensagem) {
        if (!ativo) return;
        const alvo = $id('mkt-disparo-erro');
        if (!alvo) return;
        alvo.textContent = mensagem || '';
        alvo.classList.toggle('hidden', !mensagem);
    }

    function escapar(texto) {
        const div = document.createElement('div');
        div.textContent = texto == null ? '' : String(texto);
        return div.innerHTML;
    }

    /** Quanto tempo o lote leva, em texto de gente — pela média da faixa de 20 a 60s. */
    function estimativa(quantos) {
        if (quantos < 2) return 'Sai agora.';
        const minutos = Math.max(1, Math.round(((quantos - 1) * 40) / 60));
        return 'Sai um por vez, com pausa de 20 a 60 segundos entre cada um: cerca de '
            + minutos + (minutos === 1 ? ' minuto' : ' minutos') + ' no total.';
    }

    function abrirConfirmacao() {
        if (selecionados.size === 0) return;

        erroDisparo('');
        $id('mkt-disparo-confirmar').disabled = true;
        $id('mkt-disparo-resumo').textContent = 'Calculando…';
        $id('mkt-disparo-enviaveis').innerHTML = '';
        $id('mkt-disparo-pulados-bloco').classList.add('hidden');
        $id('mkt-disparo-ritmo').textContent = '';
        window.modalPainel('mkt-modal-disparo', true);

        fetch('/app/marketing/disparo/previa', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': csrf(),
                'X-Requested-With': 'XMLHttpRequest',
            },
            credentials: 'same-origin',
            body: JSON.stringify({ leads: Array.from(selecionados).map(Number) }),
        })
            .then((r) => {
                if (!r.ok) throw new Error('HTTP ' + r.status);
                return r.json();
            })
            .then(renderPrevia)
            .catch(() => erroDisparo('Não consegui montar a prévia. Tente de novo.'));
    }

    function renderPrevia(dados) {
        if (!ativo || !fila?.isConnected) return;
        const enviaveis = dados.enviaveis || [];
        const pulados = dados.pulados || [];

        $id('mkt-disparo-resumo').textContent = enviaveis.length === 0
            ? 'Ninguém dos selecionados pode receber agora.'
            : enviaveis.length + (enviaveis.length === 1 ? ' pessoa recebe:' : ' pessoas recebem:');

        // O TEXTO de cada um, não só o nome: é o que transforma a caixa em conferência de verdade.
        $id('mkt-disparo-enviaveis').innerHTML = enviaveis.map((e) =>
            '<div class="px-2.5 py-2">'
            + '<p class="text-sm font-semibold text-gray-900">' + escapar(e.nome)
            + ' <span class="font-normal text-gray-500">' + escapar(e.telefone) + '</span></p>'
            + '<p class="text-sm text-gray-600 whitespace-pre-wrap mt-0.5">' + escapar(e.texto) + '</p>'
            + '</div>'
        ).join('');

        const bloco = $id('mkt-disparo-pulados-bloco');
        bloco.classList.toggle('hidden', pulados.length === 0);
        $id('mkt-disparo-pulados').innerHTML = pulados.map((p) =>
            '<li>' + escapar(p.nome) + ' — ' + escapar(p.motivo) + '</li>'
        ).join('');

        $id('mkt-disparo-ritmo').textContent = enviaveis.length === 0 ? '' : estimativa(enviaveis.length);
        $id('mkt-disparo-confirmar').disabled = enviaveis.length === 0;
    }

    function confirmarDisparo() {
        const botao = $id('mkt-disparo-confirmar');
        if (botao) botao.disabled = true;
        erroDisparo('');

        fetch('/app/marketing/disparo', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': csrf(),
                'X-Requested-With': 'XMLHttpRequest',
            },
            credentials: 'same-origin',
            body: JSON.stringify({ leads: Array.from(selecionados).map(Number) }),
        })
            .then((r) => {
                if (!r.ok) throw new Error('HTTP ' + r.status);
                return r.json();
            })
            .then(() => {
                selecoesPorFila.set(chaveSelecao, []);
                if (!ativo) return;
                // Recarrega a fila: quem recebeu sai de "Nunca contatados" conforme os envios
                // acontecem, e a seleção não pode sobreviver a um lote já disparado.
                selecionados.clear();
                window.modalPainel('mkt-modal-disparo', false);
                window.location.reload();
            })
            .catch(() => {
                if (!ativo) return;
                erroDisparo('Não consegui agendar o envio. Nada foi disparado.');
                if (botao) botao.disabled = false;
            });
    }

    /**
     * Envio da boas-vindas direto da ficha — sem trocar de aba.
     *
     * 🔴 Delegado no `#mkt-painel`, cujo innerHTML é substituído a cada lead: listener preso ao
     * botão morreria no primeiro swap. E o botão é travado no clique porque a chamada leva ~1,4s
     * falando com a Evolution — foi o silêncio desse intervalo que fez o lead 582 receber a mesma
     * mensagem duas vezes em 2026-09-24 (o servidor agora recusa a segunda, mas ninguém deve
     * precisar dessa rede).
     */
    function onEnvioRapido(event) {
        const botao = event.target.closest('[data-mkt-envio-botao]');
        if (!botao) return;

        const bloco = botao.closest('[data-mkt-envio-rapido]');
        const texto = bloco.querySelector('[data-mkt-envio-texto]');
        const aviso = bloco.querySelector('[data-mkt-envio-aviso]');

        if (!texto || !texto.value.trim()) return;

        botao.disabled = true;
        botao.textContent = 'Enviando…';
        aviso.classList.add('hidden');

        fetch('/app/whatsapp/lead/' + bloco.dataset.lead + '/iniciar', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': csrf(),
                'X-Requested-With': 'XMLHttpRequest',
            },
            credentials: 'same-origin',
            body: JSON.stringify({ corpo: texto.value }),
        })
            .then((r) => {
                if (!r.ok) {
                    return r.json().then((body) => {
                        const primeiro = body.errors && Object.values(body.errors)[0];
                        throw new Error((primeiro && primeiro[0]) || 'HTTP ' + r.status);
                    });
                }
                return r.json();
            })
            .then((dados) => {
                if (!ativo || !bloco.isConnected) return;
                aviso.textContent = dados.ja_existia
                    ? 'Esta pessoa já tinha sido abordada — nada foi reenviado.'
                    : 'Enviado. Já registrei o contato.';
                aviso.style.color = 'var(--mkt-success, #15803d)';
                aviso.classList.remove('hidden');
                botao.textContent = 'Enviado';
                avancarParaProximo(bloco.dataset.lead);
            })
            .catch((erro) => {
                if (!ativo || !bloco.isConnected) return;
                aviso.textContent = erro && erro.message ? erro.message : 'Não consegui enviar.';
                aviso.style.color = 'var(--mkt-error, #b91c1c)';
                aviso.classList.remove('hidden');
                botao.disabled = false;
                botao.textContent = botao.dataset.rotulo || 'Enviar só para esta pessoa';
            });
    }

    /**
     * Abre o próximo lead da fila depois de um envio — é o que tira o "mecânico" de trabalhar 47
     * cadastros. Sem `historico`: o avanço automático não é navegação de quem clicou, e encheria o
     * Voltar do navegador de passos que ninguém deu.
     */
    function avancarParaProximo(leadAtual) {
        if (!fila) return;
        const linhas = Array.from(fila.querySelectorAll('[data-mkt-lead]'));
        const i = linhas.findIndex((a) => a.dataset.mktLead === String(leadAtual));

        if (i === -1 || i + 1 >= linhas.length) return;

        avancarTimer = setTimeout(() => {
            if (ativo && fila.isConnected) carregarPainel(linhas[i + 1], false);
        }, 900);
    }

    const fila = document.getElementById('mkt-fila');
    if (!fila) {
        // A ficha individual compartilha o envio rápido, sem a navegação da fila.
        const ficha = document.querySelector('.mkt-record-page #mkt-painel');
        if (!ficha) return;
        ficha.addEventListener('click', onEnvioRapido);
        window._cleanupFunctions = window._cleanupFunctions || {};
        window._marketingFilaCleanup = window._cleanupFunctions.marketingFila = function () {
            ativo = false;
            if (raizAtiva === proximaRaiz) raizAtiva = null;
            clearTimeout(avancarTimer);
            ficha.removeEventListener('click', onEnvioRapido);
        };
        return;
    }

    try {
        const salvos = JSON.parse(fila.dataset.mktSelecionados || '[]');
        if (!selecoesPorFila.has(chaveSelecao) && Array.isArray(salvos)) salvos.forEach(id => selecionados.add(String(id)));
    } catch (_) { /* Snapshot antigo sem seleção válida. */ }

    // Delegado: as linhas são substituídas quando o filtro muda, e listener por linha vazaria.
    fila.addEventListener('click', trocarLead);
    fila.addEventListener('change', onSelecaoClick);
    fila.addEventListener('click', onSelecaoClick);

    const confirmarBtn = document.getElementById('mkt-disparo-confirmar');
    if (confirmarBtn) confirmarBtn.addEventListener('click', confirmarDisparo);

    const cancelarBtn = document.getElementById('mkt-disparo-cancelar');
    if (cancelarBtn) cancelarBtn.addEventListener('click', () => window.modalPainel('mkt-modal-disparo', false));

    // O botão de voltar vive DENTRO do #mkt-painel, cujo innerHTML é trocado a cada lead — por
    // isso delegado no painel, não preso ao botão.
    const painelEl = document.getElementById('mkt-painel');
    if (painelEl) {
        painelEl.addEventListener('click', onVoltar);
        painelEl.addEventListener('click', onEnvioRapido);
    }

    window.addEventListener('popstate', onPopState);
    ajustarFiltros();
    // A barra do mutirão nasce escondida no HTML; isto a põe de acordo com o Set (vazio na
    // entrada, e preenchido quando o script é reexecutado pelo SPA sem recarregar a página).
    refletirSelecao();

    // 🔴 Objeto chaveado por NOME, nunca array: é a forma que `spa.js` espera em toda a base
    // (`Object.values(window._cleanupFunctions)` na limpeza, depois reset para `{}`) — `.push()`
    // quebraria com TypeError no primeiro cleanup que outro script registrasse depois deste.
    window._cleanupFunctions = window._cleanupFunctions || {};
    window._marketingFilaCleanup = window._cleanupFunctions.marketingFila = function () {
        ativo = false;
        if (raizAtiva === proximaRaiz) raizAtiva = null;
        clearTimeout(avancarTimer);
        requisicaoPainel?.abort();
        versaoPainel++;
        fila.removeEventListener('click', trocarLead);
        fila.removeEventListener('change', onSelecaoClick);
        fila.removeEventListener('click', onSelecaoClick);
        if (confirmarBtn) confirmarBtn.removeEventListener('click', confirmarDisparo);
        if (painelEl) {
            painelEl.removeEventListener('click', onVoltar);
            painelEl.removeEventListener('click', onEnvioRapido);
        }
        // 🔴 `popstate` é do WINDOW e sobrevive à navegação do SPA: sem remover aqui, sair de
        // /app/marketing e voltar acumula um handler por visita, e cada Voltar do navegador
        // dispararia todos eles mexendo numa fila que já não está no DOM.
        window.removeEventListener('popstate', onPopState);
    };
}

window.initMarketingFila = initMarketingFila;
document.addEventListener('spa:navegou', initMarketingFila);
initMarketingFila();
})();
