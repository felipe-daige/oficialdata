const SELECTION_STORAGE_KEY = 'clearance:selection';
const SORT_SCROLL_STORAGE_KEY = 'clearance:sort-scroll-y';

// O clearance do DOCUMENTO tem preço único (o certificado A1 enriquece a MESMA consulta sem custo
// extra). O tier 'full' NÃO altera o preço por nota: ele liga o Clearance completo — regularidade
// da CONTRAPARTE (cadastral + SINTEGRA + CND Federal), cobrada à parte, POR CONTRAPARTE NOVA.
// Por isso o total por nota abaixo é o mesmo nos dois tiers. Ver docs/produtos/clearance/clearance-full-camada-a.md
const TIER_BASICO = 'basico';
const TIER_FULL = 'full';

// Escolha EXCLUSIVA de tier (radio): ou 'basico', ou 'full'. Sem radio na tela (flag off) = basico.
function tierAtual() {
    const marcado = document.querySelector('input[name="clearance_tier"]:checked');
    return marcado && marcado.value === TIER_FULL ? TIER_FULL : TIER_BASICO;
}

// Destaca a opção de tier selecionada no modal (borda escura) e apaga a outra.
function realcarCardTier() {
    const atual = tierAtual();
    document.querySelectorAll('[data-tier-opt]').forEach((opt) => {
        const selecionado = opt.dataset.tierOpt === atual;
        opt.style.borderColor = selecionado ? '#1f2937' : 'var(--ui-border)';
        opt.style.backgroundColor = selecionado ? 'var(--ui-surface-muted)' : 'var(--ui-surface)';
    });
}

let idsUrl = '';
let validarUrl = '';
let temMaisPagina = false;
let saldoAtual = 0;
let custos = { basico: 1, full: 2 };

let selecionados = new Set();
let origens = new Map();
let currentEventSource = null;
let currentSseTimeout = null;

function $(id) { return document.getElementById(id); }

// Formata o valor monetário em R$.
function brl(unidades) {
    const reais = Math.round((unidades || 0) * 100) / 100;
    return 'R$ ' + reais.toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}

function aplicarNovoSaldoReais(valor) {
    const reais = Number(valor);
    if (!Number.isFinite(reais)) return;

    saldoAtual = Math.round(reais * 100) / 100;
    const root = $('validacao-notas-container');
    if (root) root.dataset.saldoAtual = String(saldoAtual);

    const label = $('clearance-saldo-atual');
    if (label) {
        label.textContent = 'R$\u00a0' + reais.toLocaleString('pt-BR', {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2,
        });
    }
}

function gerarTabId() {
    return 'clearance-' + Date.now().toString(36) + '-' + Math.random().toString(36).slice(2, 8);
}

// Abrir/fechar passam pelo `x-modal-painel`: ele trava o scroll do corpo, centraliza sobre a área
// de conteúdo e devolve o scroll só quando nenhum outro painel segue aberto.
function abrirModal(el) { if (el) window.modalPainel(el.id, true); }
function fecharModal(el) { if (el) window.modalPainel(el.id, false); }

// O X da faixa e o clique no fundo chamam por nome (o componente monta o `onclick`).
window.clearanceFecharConfirmacao = function () { fecharModal($('modal-confirmar-validacao')); };
window.clearanceFecharSucesso = function () { fecharModal($('modal-sucesso-validacao')); };

function mostrarProgresso(percent, etapa) {
    const bloco = $('clearance-progresso');
    if (!bloco) return;
    bloco.classList.remove('hidden');
    const value = Math.max(0, Math.min(100, Number(percent) || 0));
    const bar = $('clearance-progresso-bar');
    const pct = $('clearance-progresso-percent');
    const et = $('clearance-progresso-etapa');
    if (bar) bar.style.width = value + '%';
    if (pct) pct.textContent = value + '%';
    if (etapa && et) et.textContent = etapa;
}

function esconderProgresso() {
    const bloco = $('clearance-progresso');
    if (bloco) bloco.classList.add('hidden');
}

function fecharSse() {
    if (currentEventSource) {
        try { currentEventSource.close(); } catch (e) {}
        currentEventSource = null;
    }
    if (currentSseTimeout) {
        clearTimeout(currentSseTimeout);
        currentSseTimeout = null;
    }
}

function getSystemError(payload, action, overrides) {
    if (!window.SystemCriticalError) {
        return null;
    }

    return window.SystemCriticalError.fromPayload(payload || {}, {
        title: overrides && overrides.title,
        message: overrides && overrides.message,
        context: {
            action: action || 'clearance-notas',
            url: window.location.pathname + window.location.search
        }
    });
}

function abrirSseProgresso(tabId) {
    fecharSse();
    const url = '/app/consulta/progresso/stream?tab_id=' + encodeURIComponent(tabId);
    const es = new EventSource(url, { withCredentials: true });
    currentEventSource = es;

    currentSseTimeout = setTimeout(() => {
        fecharSse();
        esconderProgresso();
        showError(
            'A validação não foi concluída dentro do tempo esperado.',
            'clearance-sse-timeout',
            getSystemError({ status: 'timeout' }, 'clearance-sse-timeout')
        );
    }, 120000);

    es.onmessage = async (event) => {
        let data;
        try { data = JSON.parse(event.data); } catch (_) { return; }
        const status = data.status || 'processando';
        const progresso = Number(data.progresso || 0);
        const etapa = data.etapa_label || data.mensagem || 'Processando...';

        if (status === 'processando') {
            mostrarProgresso(progresso, etapa);
            return;
        }

        if (status === 'concluido') {
            mostrarProgresso(100, etapa);
            return;
        }

        if (status === 'finalizado') {
            mostrarProgresso(100, 'Clearance finalizado, atualizando…');
            fecharSse();
            limparSelecaoStorage();
            try {
                await atualizarListaSemRecarregar();
                esconderProgresso();
            } catch (error) {
                esconderProgresso();
                showError(
                    'A consulta terminou, mas não foi possível atualizar a lista automaticamente.',
                    'clearance-atualizar-lista'
                );
            }
            return;
        }
        if (status === 'erro') {
            fecharSse();
            esconderProgresso();
            showError(
                (getSystemError(data, 'clearance-sse-erro') || {}).message || 'Falha no processamento.',
                'clearance-sse-erro',
                getSystemError(data, 'clearance-sse-erro')
            );
            return;
        }
        if (status === 'timeout') {
            fecharSse();
            esconderProgresso();
            showError(
                (getSystemError(data, 'clearance-sse-timeout') || {}).message || 'A validação excedeu o tempo esperado.',
                'clearance-sse-timeout',
                getSystemError(data, 'clearance-sse-timeout')
            );
        }
    };

    es.onerror = () => {
        // Se o SSE cair mas ainda estiver processando, o timeout global cobre
    };
}

function carregarSelecaoDoStorage() {
    try {
        const raw = sessionStorage.getItem(SELECTION_STORAGE_KEY);
        if (!raw) return;
        const data = JSON.parse(raw);
        if (!data || !Array.isArray(data.ids)) return;
        data.ids.forEach((id) => selecionados.add(parseInt(id, 10)));
        const mapa = data.origens || {};
        Object.keys(mapa).forEach((id) => origens.set(parseInt(id, 10), mapa[id]));
    } catch (e) {}
}

function persistirSelecao() {
    try {
        if (selecionados.size === 0) {
            sessionStorage.removeItem(SELECTION_STORAGE_KEY);
            return;
        }
        const mapa = {};
        selecionados.forEach((id) => { mapa[id] = origens.get(id) || 'xml'; });
        sessionStorage.setItem(SELECTION_STORAGE_KEY, JSON.stringify({
            ids: Array.from(selecionados),
            origens: mapa,
        }));
    } catch (e) {}
}

function limparSelecaoStorage() {
    try { sessionStorage.removeItem(SELECTION_STORAGE_KEY); } catch (e) {}
}

function getCsrf() {
    const meta = document.querySelector('meta[name="csrf-token"]');
    return meta ? meta.getAttribute('content') : '';
}

function chkNotas() {
    return Array.from(document.querySelectorAll('.chk-nota'));
}

function queryFiltros() {
    const form = $('validacao-filtros-form');
    if (!form) return '';
    const fd = new FormData(form);
    const params = new URLSearchParams();
    for (const [k, v] of fd.entries()) if (v) params.append(k, v);
    return params.toString();
}

function sortLinks() {
    return Array.from(document.querySelectorAll('[data-clearance-preserve-scroll]'));
}

function storeSortScroll() {
    try {
        sessionStorage.setItem(SORT_SCROLL_STORAGE_KEY, String(window.scrollY || 0));
    } catch (e) {}
}

function restoreSortScroll() {
    try {
        const raw = sessionStorage.getItem(SORT_SCROLL_STORAGE_KEY);
        if (raw === null) return;

        sessionStorage.removeItem(SORT_SCROLL_STORAGE_KEY);

        const scrollY = parseInt(raw, 10);
        if (Number.isNaN(scrollY) || scrollY < 0) return;

        window.requestAnimationFrame(() => {
            window.scrollTo(0, scrollY);
        });
    } catch (e) {}
}

function showSortLoading() {
    const overlay = $('clearance-sort-loading');
    if (overlay) overlay.classList.remove('hidden');
}

function hideSortLoading() {
    const overlay = $('clearance-sort-loading');
    if (overlay) overlay.classList.add('hidden');
}

function bindSortLinks() {
    sortLinks().forEach((link) => {
        link.removeEventListener('click', storeSortScroll);
        link.removeEventListener('click', showSortLoading);
        link.addEventListener('click', storeSortScroll);
        link.addEventListener('click', showSortLoading);
    });
}

async function atualizarListaSemRecarregar() {
    const container = $('clearance-listagem-card');
    if (!container) throw new Error('Lista de notas não encontrada.');

    const scrollY = window.scrollY || 0;
    container.setAttribute('data-spa-loading', '');

    try {
        const response = await fetch(window.location.href, {
            headers: {
                'X-Requested-With': 'XMLHttpRequest',
                'Accept': 'text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8',
            },
            credentials: 'same-origin',
            cache: 'no-store',
        });

        if (response.status === 401 || response.status === 419) {
            window.location.href = '/login';
            return;
        }
        if (!response.ok) {
            throw new Error(`Falha ao atualizar a lista (${response.status}).`);
        }

        const html = await response.text();
        const doc = new DOMParser().parseFromString(html, 'text/html');
        const novaLista = doc.getElementById('clearance-listagem-card');
        if (!novaLista) {
            throw new Error('Resposta sem a lista de notas.');
        }

        // Troca somente a grade/paginação. Filtros, cards, modais e posição da página ficam intactos.
        container.innerHTML = novaLista.innerHTML;
        selecionados.clear();
        origens.clear();
        limparSelecaoStorage();
        registrarOrigens();
        bindSortLinks();
        atualizarSelecao();

        document.dispatchEvent(new CustomEvent('spa:list-updated', {
            detail: { container, url: window.location.href },
        }));

        window.requestAnimationFrame(() => window.scrollTo(0, scrollY));
    } finally {
        container.removeAttribute('data-spa-loading');
    }
}

function origemDoCheckbox(chk) {
    const tr = chk.closest('tr');
    return tr && tr.dataset ? tr.dataset.origem : 'xml';
}

function registrarOrigens() {
    chkNotas().forEach((chk) => {
        const id = parseInt(chk.value, 10);
        origens.set(id, origemDoCheckbox(chk));
    });
}

function selecionadosArray() {
    return Array.from(selecionados);
}

function origensSelecionadas() {
    const map = {};
    selecionados.forEach((id) => {
        map[id] = origens.get(id) || 'xml';
    });
    return map;
}

// Botão Validar inline: só liga/desliga pela seleção. O custo por tier + saldo saem no modal
// (a escolha de tier mora lá agora). Sem preço no botão pra não fixar um tier na tela.
function atualizarCusto() {
    const n = selecionados.size;
    const btnValidar = $('btn-validar');
    if (btnValidar) {
        btnValidar.disabled = n === 0;
        btnValidar.textContent = n === 0 ? 'Validar' : `Validar ${n} nota(s)`;
    }
}

// Recalcula custo/saldo/regularidade DENTRO do modal, conforme o tier escolhido lá.
function atualizarModalCusto() {
    const n = selecionados.size;
    const full = tierAtual() === TIER_FULL;
    const total = n * (custos[tierAtual()] || 0);
    const saldoApos = saldoAtual - total;

    document.querySelectorAll('[data-tier-total]').forEach((el) => {
        el.textContent = brl(n * (custos[el.dataset.tierTotal] || 0));
    });

    const qtd = $('modal-confirm-qtd');
    if (qtd) qtd.textContent = String(n);
    const custo = $('modal-confirm-custo');
    if (custo) custo.textContent = brl(total);
    const saldoAposEl = $('modal-confirm-saldo-apos');
    if (saldoAposEl) {
        saldoAposEl.textContent = brl(saldoApos);
        saldoAposEl.style.color = saldoApos < 0 ? 'var(--ui-tint-red-text)' : 'var(--ui-text)';
    }
    const aviso = $('modal-confirm-regularidade');
    if (aviso) aviso.classList.toggle('hidden', !full);

    const ok = $('modal-confirm-ok');
    if (ok) ok.disabled = n === 0 || saldoApos < 0;

    realcarCardTier();
}

function atualizarSelecao() {
    chkNotas().forEach((chk) => {
        chk.checked = selecionados.has(parseInt(chk.value, 10));
    });
    const n = selecionados.size;

    const selLabel = $('selecao-label');
    if (selLabel) {
        selLabel.textContent = n === 0
            ? 'Nenhuma nota selecionada'
            : `${n} nota(s) selecionada(s)`;
    }

    const visiveis = chkNotas();
    const todasVisSelecionadas = visiveis.length > 0 && visiveis.every((c) => c.checked);
    const chkMaster = $('chk-master');
    if (chkMaster) {
        chkMaster.checked = todasVisSelecionadas;
        chkMaster.indeterminate = !todasVisSelecionadas && visiveis.some((c) => c.checked);
    }

    const btnSelTodas = $('btn-selecionar-todas');
    if (btnSelTodas) {
        btnSelTodas.textContent = n > 0 ? 'Desselecionar Todos' : 'Selecionar Todos';
        if (temMaisPagina || n > 0 || todasVisSelecionadas) {
            btnSelTodas.classList.remove('hidden');
        } else {
            btnSelTodas.classList.add('hidden');
        }
    }

    const planosContainer = $('clearance-planos');
    if (planosContainer) {
        planosContainer.classList.toggle('hidden', n === 0);
    }

    atualizarCusto();
}

function showError(message, action, criticalError) {
    const errorRegion = $('clearance-notas-error');
    if (window.showInlineError) {
        window.showInlineError(errorRegion, {
            message,
            criticalError: criticalError || undefined,
            context: {
                action,
                url: window.location.pathname + window.location.search,
            },
        });
        return;
    }

    alert(message);
}

function limparErroInline() {
    const errorRegion = $('clearance-notas-error');
    if (window.clearInlineError) {
        window.clearInlineError(errorRegion);
    }
}

async function executarClearance() {
    const ids = selecionadosArray();
    const modalConfirm = $('modal-confirmar-validacao');
    if (ids.length === 0) {
        fecharModal(modalConfirm);
        console.warn('[clearance] executarClearance abortado: seleção vazia', {
            sessionStorage: sessionStorage.getItem(SELECTION_STORAGE_KEY),
            tier: tierAtual(),
        });
        showError('Sua seleção foi perdida. Selecione as notas novamente e tente de novo.', 'clearance-selecao-vazia');
        return;
    }

    const modalConfirmOk = $('modal-confirm-ok');
    const btnValidar = $('btn-validar');

    if (modalConfirmOk) modalConfirmOk.disabled = true;
    if (btnValidar) btnValidar.disabled = true;
    limparErroInline();

    const tabId = gerarTabId();
    try {
        const resp = await fetch(validarUrl, {
            method: 'POST',
            headers: {
                'Accept': 'application/json',
                'Content-Type': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN': getCsrf(),
            },
            body: JSON.stringify({
                nota_ids: ids,
                origens: origensSelecionadas(),
                tipo: tierAtual(),
                tab_id: tabId,
            }),
        });
        const data = await resp.json();
        console.debug('[clearance] resposta do backend', {
            status: resp.status,
            ok: resp.ok,
            webhook_disparado: data?.webhook_disparado,
            valor_utilizado_reais: data?.valor_utilizado_reais,
            data,
        });
        if (resp.ok) {
            aplicarNovoSaldoReais(data.novo_saldo_reais);
            fecharModal(modalConfirm);
            if (data.resultado_url) {
                // A página de resultado do lote assume o acompanhamento (strip de etapas + SSE),
                // igual ao fluxo da busca avulsa — não acompanha inline na listagem.
                limparSelecaoStorage();
                window.location.assign(data.resultado_url);
            } else if (data.webhook_disparado) {
                mostrarProgresso(5, 'Clearance despachado, aguardando provedor...');
                abrirSseProgresso(data.tab_id || tabId);
            } else {
                const modalSucesso = $('modal-sucesso-validacao');
                const modalSucessoValor = $('modal-sucesso-valor');
                if (modalSucessoValor) modalSucessoValor.textContent = `R$\u00a0${Number(data.valor_utilizado_reais ?? 0).toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
                abrirModal(modalSucesso);
            }
        } else if (resp.status === 402) {
            fecharModal(modalConfirm);
            showError(`Saldo insuficiente. Necessário: ${brl(data.custo_necessario || 0)}. Saldo: ${brl(data.saldo_atual || 0)}.`, 'clearance-validar');
        } else if (resp.status === 502) {
            fecharModal(modalConfirm);
            showError(data.error || 'Webhook de clearance indisponível. Saldo estornado.', 'clearance-webhook');
        } else {
            fecharModal(modalConfirm);
            showError(data.message || data.error || 'Falha ao validar notas.', 'clearance-validar');
        }
    } catch (err) {
        console.error('[clearance] falha no fetch de validar', err);
        fecharModal(modalConfirm);
        showError('Erro de rede ao validar.', 'clearance-validar');
    } finally {
        if (modalConfirmOk) modalConfirmOk.disabled = false;
        atualizarCusto();
    }
}

async function handleSelecionarTodas() {
    const btnSelTodas = $('btn-selecionar-todas');
    if (selecionados.size > 0) {
        selecionados.clear();
        persistirSelecao();
        atualizarSelecao();
        return;
    }
    if (btnSelTodas) btnSelTodas.disabled = true;
    try {
        const resp = await fetch(`${idsUrl}?${queryFiltros()}`, {
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        });
        const data = await resp.json();
        if (data.success) {
            const mapa = data.origens || {};
            (data.ids || []).forEach((id) => {
                selecionados.add(id);
                origens.set(id, mapa[id] || mapa[String(id)] || 'xml');
            });
            persistirSelecao();
            atualizarSelecao();
        }
    } finally {
        if (btnSelTodas) btnSelTodas.disabled = false;
    }
}

function handleValidarClick() {
    const ids = selecionadosArray();
    if (ids.length === 0) return;
    // O tier é escolhido DENTRO do modal; abre com o estado atual (default básico) e deixa o
    // usuário trocar lá. atualizarModalCusto popula custo/saldo/regularidade + destaca a opção.
    atualizarModalCusto();
    abrirModal($('modal-confirmar-validacao'));
}

function handleChkMaster() {
    const chkMaster = $('chk-master');
    if (!chkMaster) return;
    chkNotas().forEach((chk) => {
        const id = parseInt(chk.value, 10);
        if (chkMaster.checked) {
            origens.set(id, origemDoCheckbox(chk));
            selecionados.add(id);
        } else {
            selecionados.delete(id);
        }
    });
    persistirSelecao();
    atualizarSelecao();
}

function onDocumentChange(e) {
    const target = e.target;
    if (!target || !target.matches) return;

    // Troca de tier (Clearance ↔ Clearance completo) — os radios agora vivem no modal.
    if (target.name === 'clearance_tier') {
        atualizarModalCusto();
        return;
    }

    if (target.matches('.chk-nota')) {
        const id = parseInt(target.value, 10);
        origens.set(id, origemDoCheckbox(target));
        if (target.checked) selecionados.add(id);
        else selecionados.delete(id);
        persistirSelecao();
        atualizarSelecao();
        return;
    }

    if (target.id === 'chk-master') {
        handleChkMaster();
    }
}

function onDocumentClick(e) {
    const target = e.target;
    if (!target || !target.closest) return;

    const toggle = target.closest('.nota-details-toggle');
    if (toggle) {
        e.preventDefault();
        const key = toggle.dataset.notaKey;
        if (!key) return;
        const row = document.querySelector(`tr.nota-expand-row[data-expand-for="${key}"]`);
        if (!row) return;
        row.classList.toggle('hidden');
        const isOpen = !row.classList.contains('hidden');
        toggle.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
        const chevron = toggle.querySelector('.nota-details-chevron');
        if (chevron) chevron.style.transform = isOpen ? 'rotate(180deg)' : '';
        return;
    }

    if (target.closest('#btn-validar')) {
        handleValidarClick();
        return;
    }

    if (target.closest('#btn-selecionar-todas')) {
        handleSelecionarTodas();
        return;
    }

    if (target.closest('#modal-confirm-ok')) {
        console.debug('[clearance] modal-confirm-ok clicado', {
            selecionadosSize: selecionados.size,
            validarUrl,
            tier: tierAtual(),
        });
        executarClearance();
        return;
    }

    if (target.closest('#modal-confirm-cancelar')) {
        fecharModal($('modal-confirmar-validacao'));
        return;
    }

    if (target.closest('#modal-sucesso-ok')) {
        fecharModal($('modal-sucesso-validacao'));
        limparSelecaoStorage();
        atualizarListaSemRecarregar().catch(() => {
            showError(
                'Não foi possível atualizar a lista automaticamente.',
                'clearance-atualizar-lista'
            );
        });
        return;
    }

}

function initClearanceNotas() {
    const root = $('validacao-notas-container');
    if (!root) return;

    fecharSse();
    hideSortLoading();

    idsUrl = root.dataset.idsUrl || '';
    validarUrl = root.dataset.validarUrl || '';
    temMaisPagina = root.dataset.temMaisPagina === '1';
    saldoAtual = parseFloat(root.dataset.saldoAtual || '0');
    custos = {
        basico: parseFloat(root.dataset.custoBasico || '1'),
        full: parseFloat(root.dataset.custoFull || '2'),
    };

    selecionados = new Set();
    origens = new Map();

    document.removeEventListener('change', onDocumentChange);
    document.removeEventListener('click', onDocumentClick);
    document.addEventListener('change', onDocumentChange);
    document.addEventListener('click', onDocumentClick);

    realcarCardTier(); // estado inicial do card selecionado (SPA re-render inclusive)

    bindSortLinks();

    window._cleanupFunctions = window._cleanupFunctions || {};
    window._cleanupFunctions.clearanceNotas = () => {
        fecharSse();
        esconderProgresso();
        hideSortLoading();
        sortLinks().forEach((link) => {
            link.removeEventListener('click', storeSortScroll);
            link.removeEventListener('click', showSortLoading);
        });
    };

    carregarSelecaoDoStorage();
    restoreSortScroll();
    registrarOrigens();
    atualizarCusto();
    atualizarSelecao();
}

window.initClearanceNotas = initClearanceNotas;

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initClearanceNotas);
} else {
    initClearanceNotas();
}
