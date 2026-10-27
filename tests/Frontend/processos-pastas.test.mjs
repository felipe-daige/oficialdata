import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { test } from 'node:test';
import vm from 'node:vm';

// Pasta ativa no acervo (renomear/excluir). O que este teste guarda é o contrato com o SPA:
// `window._cleanupFunctions` é um OBJETO (`resources/js/spa.js` roda `Object.values` e zera para
// `{}` a cada navegação), então o script registra a limpeza por CHAVE. Como array, o `push` lançava
// TypeError depois da primeira navegação e a pasta parava de responder.
const codigo = readFileSync(new URL('../../public/js/processos-pastas.js', import.meta.url), 'utf8');

function botao(id) {
    return {
        id, hidden: false, disabled: false, listeners: {},
        addEventListener(t, fn) { this.listeners[t] = fn; },
        removeEventListener(t, fn) { if (this.listeners[t] === fn) delete this.listeners[t]; },
    };
}

function cabecalho(comChip = false) {
    const titulo = { hidden: false };
    const renomear = botao('btn-renomear-pasta');
    const excluir = botao('btn-excluir-pasta');
    const focos = [];
    const resumo = { focus() { focos.push('resumo'); } };
    const menu = comChip ? { open: true, hidden: false, querySelector: () => resumo, contains: () => false } : null;
    const sair = comChip ? { hidden: false } : null;
    renomear.focus = () => focos.push('renomear');
    const alvo = { filhos: [], appendChild(el) { this.filhos.push(el); } };
    return {
        dataset: { pastaNome: 'Carteira out/26', urlPasta: '/app/processos/pastas/6', urlAcervo: '/app/processos/acervo' },
        querySelector: (sel) => ({ '[data-pasta-titulo]': titulo, '#btn-renomear-pasta': renomear, '#btn-excluir-pasta': excluir,
            '[data-pasta-menu]': menu, '[data-pasta-sair]': sair, '[data-pasta-edicao-alvo]': comChip ? alvo : null }[sel] || null),
        appendChild() {},
        renomear, excluir, titulo, menu, sair, focos, alvo,
    };
}

function tela(comChip = false) {
    const docListeners = {};
    const criados = [];
    const estado = { cab: cabecalho(comChip) };
    const ctx = {
        window: { _cleanupFunctions: {} },
        document: {
            querySelector: (sel) => (sel === '[data-pasta-cabecalho]' ? estado.cab : null),
            createElement: () => {
                const el = { style: {}, listeners: {}, append() {}, remove() {}, setAttribute() {}, focus() {}, select() {},
                    querySelector: () => null, addEventListener(t, fn) { this.listeners[t] = fn; } };
                criados.push(el);
                return el;
            },
            addEventListener(t, fn) { (docListeners[t] = docListeners[t] || []).push(fn); },
            removeEventListener(t, fn) { docListeners[t] = (docListeners[t] || []).filter((f) => f !== fn); },
        },
        fetch: async () => ({ ok: true, json: async () => ({}) }),
    };
    ctx.window.document = ctx.document;
    vm.runInNewContext(codigo, ctx);
    return {
        w: ctx.window, estado, docListeners, criados,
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
    assert.equal(typeof t.w._cleanupFunctions.pastas, 'function');
    assert.equal(typeof t.estado.cab.renomear.listeners.click, 'function');
});

test('depois de navegar (objeto zerado) a pasta da tela nova liga de novo, sem TypeError', () => {
    const t = tela();
    const antiga = t.estado.cab;
    assert.doesNotThrow(() => t.navegar());
    assert.equal(antiga.renomear.listeners.click, undefined, 'a limpeza soltou a pasta que saiu');
    assert.equal(typeof t.estado.cab.renomear.listeners.click, 'function', 'a pasta nova está ligada');
    assert.equal(typeof t.w._cleanupFunctions.pastas, 'function');

    // A reinicialização do SPA (`data-spa-init`) chama de novo: não liga duas vezes.
    assert.doesNotThrow(() => t.w.iniciarProcessosPastas());
    assert.doesNotThrow(() => t.navegar());
    assert.equal(typeof t.estado.cab.excluir.listeners.click, 'function');
});

test('o ouvinte de navegação é registrado uma vez só, mesmo com o script carregado de novo', () => {
    const t = tela();
    vm.runInNewContext(codigo, { window: t.w, document: t.w.document, fetch: async () => ({}) });
    assert.equal((t.docListeners['spa:navegou'] || []).length, 1);
});

// Fileira única (27/10/2026): Renomear mora no ⋯ do chip. Editando, somem o nome, o ⋯ e o ×; ao
// cancelar eles voltam e o foco vai para o ⋯ (o Renomear está dentro do menu fechado).
test('renomear no chip esconde nome, menu e saída, e devolve o foco ao ⋯ ao cancelar', () => {
    const t = tela(true);
    const cab = t.estado.cab;
    cab.renomear.listeners.click();
    assert.equal(cab.titulo.hidden, true);
    assert.equal(cab.menu.hidden, true);
    assert.equal(cab.sair.hidden, true, 'o × sai junto durante a edição');
    assert.equal(cab.alvo.filhos.length, 1, 'o campo entra no lugar reservado do chip');

    // Criados na ordem: caixa da edição, campo, Salvar, Cancelar, erro.
    t.criados[3].listeners.click();
    assert.equal(cab.titulo.hidden, false);
    assert.equal(cab.menu.hidden, false);
    assert.equal(cab.sair.hidden, false);
    assert.equal(cab.focos.at(-1), 'resumo', 'o foco volta ao ⋯, não ao Renomear escondido no menu');
});
