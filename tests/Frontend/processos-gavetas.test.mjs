import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { test } from 'node:test';
import vm from 'node:vm';

// Gaveta ativa no acervo (renomear/excluir). O que este teste guarda é o contrato com o SPA:
// `window._cleanupFunctions` é um OBJETO (`resources/js/spa.js` roda `Object.values` e zera para
// `{}` a cada navegação), então o script registra a limpeza por CHAVE. Como array, o `push` lançava
// TypeError depois da primeira navegação e a gaveta parava de responder.
const codigo = readFileSync(new URL('../../public/js/processos-gavetas.js', import.meta.url), 'utf8');

function botao(id) {
    return {
        id, hidden: false, disabled: false, listeners: {},
        addEventListener(t, fn) { this.listeners[t] = fn; },
        removeEventListener(t, fn) { if (this.listeners[t] === fn) delete this.listeners[t]; },
    };
}

function cabecalho() {
    const titulo = { hidden: false };
    const renomear = botao('btn-renomear-gaveta');
    const excluir = botao('btn-excluir-gaveta');
    return {
        dataset: { gavetaNome: 'Carteira out/26', urlGaveta: '/app/processos/gavetas/6', urlAcervo: '/app/processos/acervo' },
        querySelector: (sel) => ({ '[data-gaveta-titulo]': titulo, '#btn-renomear-gaveta': renomear, '#btn-excluir-gaveta': excluir }[sel] || null),
        appendChild() {},
        renomear, excluir,
    };
}

function tela() {
    const docListeners = {};
    const estado = { cab: cabecalho() };
    const ctx = {
        window: { _cleanupFunctions: {} },
        document: {
            querySelector: (sel) => (sel === '[data-gaveta-cabecalho]' ? estado.cab : null),
            createElement: () => ({ style: {}, append() {}, remove() {}, setAttribute() {}, addEventListener() {} }),
            addEventListener(t, fn) { (docListeners[t] = docListeners[t] || []).push(fn); },
            removeEventListener(t, fn) { docListeners[t] = (docListeners[t] || []).filter((f) => f !== fn); },
        },
        fetch: async () => ({ ok: true, json: async () => ({}) }),
    };
    ctx.window.document = ctx.document;
    vm.runInNewContext(codigo, ctx);
    return {
        w: ctx.window, estado, docListeners,
        // O que o `spa.js` faz a cada navegação: roda todas as limpezas e zera o objeto.
        navegar(novoCab = cabecalho()) {
            Object.values(ctx.window._cleanupFunctions).forEach((f) => { if (typeof f === 'function') f(); });
            ctx.window._cleanupFunctions = {};
            estado.cab = novoCab;
            (docListeners['spa:navegou'] || []).forEach((fn) => fn());
        },
    };
}

test('registra a limpeza por chave no objeto do SPA, sem lançar', () => {
    const t = tela();
    assert.equal(Array.isArray(t.w._cleanupFunctions), false);
    assert.equal(typeof t.w._cleanupFunctions.gavetas, 'function');
    assert.equal(typeof t.estado.cab.renomear.listeners.click, 'function');
});

test('depois de navegar (objeto zerado) a gaveta da tela nova liga de novo, sem TypeError', () => {
    const t = tela();
    const antiga = t.estado.cab;
    assert.doesNotThrow(() => t.navegar());
    assert.equal(antiga.renomear.listeners.click, undefined, 'a limpeza soltou a gaveta que saiu');
    assert.equal(typeof t.estado.cab.renomear.listeners.click, 'function', 'a gaveta nova está ligada');
    assert.equal(typeof t.w._cleanupFunctions.gavetas, 'function');

    // A reinicialização do SPA (`data-spa-init`) chama de novo: não liga duas vezes.
    assert.doesNotThrow(() => t.w.iniciarProcessosGavetas());
    assert.doesNotThrow(() => t.navegar());
    assert.equal(typeof t.estado.cab.excluir.listeners.click, 'function');
});

test('o ouvinte de navegação é registrado uma vez só, mesmo com o script carregado de novo', () => {
    const t = tela();
    vm.runInNewContext(codigo, { window: t.w, document: t.w.document, fetch: async () => ({}) });
    assert.equal((t.docListeners['spa:navegou'] || []).length, 1);
});
