import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { test } from 'node:test';
import vm from 'node:vm';

const codigo = readFileSync(new URL('../../public/js/mobile-filters.js', import.meta.url), 'utf8');

/**
 * O contador do acordeão de filtros do celular.
 *
 * 🔴 Ele pulava TODO input escondido, e por boa razão: `_token`, `page` e afins não são filtro.
 * Só que a trilha do admin passou a guardar a pessoa escolhida num hidden (o seletor virou um
 * popover, não um <select>), e o acordeão passou a dizer só "Filtros" com um filtro ATIVO — no
 * celular o operador via a lista já recortada sem nada na tela dizendo por quê.
 *
 * A saída é o hidden DECLARAR que é filtro, com `data-filtro`. Quem não declara continua fora.
 */
function elemento(tag) {
    const classes = new Set();
    return {
        tagName: tag.toUpperCase(),
        childNodes: [],
        attrs: {},
        dataset: {},
        innerHTML: '',
        type: '',
        value: '',
        disabled: false,
        classList: {
            add: (c) => classes.add(c),
            contains: (c) => classes.has(c),
            toggle: (c) => (classes.has(c) ? (classes.delete(c), false) : (classes.add(c), true)),
        },
        get className() { return [...classes].join(' '); },
        set className(v) { classes.clear(); String(v).split(' ').filter(Boolean).forEach((c) => classes.add(c)); },
        get firstElementChild() { return this.childNodes[0] || null; },
        get textContent() { return ''; },
        appendChild(n) { this.childNodes.push(n); return n; },
        setAttribute(k, v) { this.attrs[k] = String(v); },
        getAttribute(k) { return this.attrs[k] ?? null; },
        hasAttribute(k) { return k in this.attrs; },
        addEventListener() {},
        querySelectorAll: () => [],
    };
}

function controle(attrs) {
    const el = elemento('input');
    Object.assign(el, { type: 'text', value: '', disabled: false }, attrs);
    if (attrs.marcado) el.attrs['data-filtro'] = '';
    return el;
}

/** Roda o script sobre um container com os controles dados e devolve o rótulo do acordeão. */
function rotuloDoAcordeao(controles) {
    const container = elemento('form');
    container.attrs['data-mobile-filters'] = '';
    container.querySelectorAll = (sel) => (sel === 'input, select' ? controles : []);

    const criados = [];
    vm.runInNewContext(codigo, {
        document: {
            readyState: 'complete',
            createElement: (tag) => {
                const el = elemento(tag);
                // O painel herda o querySelectorAll do container: é nele que a contagem roda.
                el.querySelectorAll = container.querySelectorAll;
                criados.push(el);
                return el;
            },
            querySelectorAll: (sel) => (sel === '[data-mobile-filters]' ? [container] : []),
            getElementById: () => null,
            addEventListener() {},
        },
        window: { setTimeout() {} },
        MutationObserver: undefined,
    });

    const botao = criados.find((el) => el.className.includes('mobile-filter-toggle'));
    return botao ? botao.innerHTML : '';
}

test('hidden comum continua fora da contagem', () => {
    const html = rotuloDoAcordeao([
        controle({ type: 'hidden', value: 'abc123' }),
        controle({ type: 'text', value: '' }),
    ]);

    assert.ok(!html.includes('mobile-filter-toggle__count'), 'token e paginação não são filtro');
});

test('hidden que se declara filtro entra na contagem', () => {
    const html = rotuloDoAcordeao([controle({ type: 'hidden', value: '546', marcado: true })]);

    assert.match(html, /mobile-filter-toggle__count">1</);
});

test('hidden declarado mas vazio não conta', () => {
    const html = rotuloDoAcordeao([controle({ type: 'hidden', value: '', marcado: true })]);

    assert.ok(!html.includes('mobile-filter-toggle__count'), 'sem pessoa escolhida não há filtro');
});

test('hidden declarado e desabilitado não conta', () => {
    const html = rotuloDoAcordeao([controle({ type: 'hidden', value: '546', marcado: true, disabled: true })]);

    assert.ok(!html.includes('mobile-filter-toggle__count'));
});
