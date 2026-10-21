import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { test } from 'node:test';
import vm from 'node:vm';

// Drawer "Colar vários números". Quem decide o que é número válido é o servidor; o JS só conta
// ao vivo e guarda o estado "conferido" para não deixar confirmar uma lista que mudou.
const codigo = readFileSync(new URL('../../public/js/processos-lote-cnj.js', import.meta.url), 'utf8');

const IDS = ['modal-lote-cnj', 'lote-cnj-texto', 'lote-cnj-contagem', 'lote-cnj-gaveta', 'lote-cnj-cliente',
    'lote-cnj-periodo', 'lote-cnj-resumo', 'lote-cnj-custo', 'lote-cnj-progresso', 'lote-cnj-conferir',
    'lote-cnj-confirmar', 'lote-cnj-abrir-gaveta', 'lote-cnj-aviso', 'btn-lote-cnj', 'link-lote-cnj'];

function tela(respostas = {}) {
    const els = new Map(), chamadas = [];
    function elemento(id) {
        const el = {
            id, value: '', textContent: '', disabled: false, hidden: false, style: {}, dataset: {}, listeners: {}, children: [],
            classList: { add() {}, remove() {}, toggle() {} },
            addEventListener(t, fn) { this.listeners[t] = fn; },
            removeEventListener() {},
            appendChild(c) { this.children.push(c); return c; },
            replaceChildren(...c) { this.children = c; },
            setAttribute() {}, focus() {}, querySelectorAll: () => [],
        };
        els.set(id, el);
        return el;
    }
    IDS.forEach(elemento);
    els.get('lote-cnj-confirmar').hidden = true;
    const ctx = {
        window: { _cleanupFunctions: {}, modalPainel() {} },
        document: {
            getElementById: (id) => els.get(id) || null,
            querySelector: () => ({ getAttribute: () => 'tok', content: 'tok' }),
            createElement: () => elemento('x' + els.size),
            createTextNode: (t) => ({ textContent: t }),
            addEventListener() {}, removeEventListener() {},
        },
        Intl, Date, JSON, Math, Promise, setTimeout: () => 0, clearTimeout() {},
        fetch: async (url, opts) => {
            chamadas.push([url, opts]);
            const corpo = respostas[url] || { ok: true, itens: [], contagem: { buscar: 1, no_acervo: 0, nao_atendido: 0, invalido: 0 }, custo_agora: 0.6, custo_mensal_estimado: 18, saldo_suficiente: true };
            return { ok: true, status: 200, json: async () => corpo };
        },
    };
    ctx.window.document = ctx.document;
    vm.runInNewContext(codigo, ctx);
    return { w: ctx.window, el: (id) => els.get(id), chamadas };
}

const A = '1000744-04.2026.8.26.0022', B = '5001234-56.2025.4.03.6100';

test('contar: formatado, cru e repetido valem 2', () => {
    const { w } = tela();
    assert.equal(w.LoteCnj.contar(`${A}\n10007440420268260022\n${B}, ${A}`), 2);
    assert.equal(w.LoteCnj.contar('nada aqui'), 0);
});

test('Confirmar fica escondido até conferir e some de novo ao editar o texto', async () => {
    const t = tela();
    t.w.iniciarLoteCnj();
    t.el('lote-cnj-texto').value = `${A}\n${B}`;
    t.el('lote-cnj-texto').listeners.input();
    assert.equal(t.el('lote-cnj-confirmar').hidden, true);

    await t.el('lote-cnj-conferir').listeners.click();
    assert.equal(t.el('lote-cnj-confirmar').hidden, false);
    assert.equal(t.chamadas[0][0], '/app/processos/lote-cnj/conferir');

    t.el('lote-cnj-texto').value += '\n3000000-00.2024.8.13.0024';
    t.el('lote-cnj-texto').listeners.input();
    assert.equal(t.el('lote-cnj-confirmar').hidden, true);
});

test('Confirmar continua desabilitado quando nada é acionável', async () => {
    const t = tela({ '/app/processos/lote-cnj/conferir': { ok: true, itens: [], contagem: { buscar: 0, no_acervo: 0, nao_atendido: 1, invalido: 1 }, custo_agora: 0, custo_mensal_estimado: 0, saldo_suficiente: true } });
    t.w.iniciarLoteCnj();
    t.el('lote-cnj-texto').value = `${A}\n${B}`;
    await t.el('lote-cnj-conferir').listeners.click();
    assert.equal(t.el('lote-cnj-confirmar').disabled, true);
});

test('o atalho dentro da busca fecha a busca e abre o drawer vazio', () => {
    const t = tela();
    const aberturas = [];
    t.w.modalPainel = (id, abrir) => aberturas.push([id, abrir]);
    t.w.iniciarLoteCnj();
    t.el('lote-cnj-texto').value = 'sobra';
    t.el('link-lote-cnj').listeners.click();
    assert.deepEqual(aberturas, [['modal-buscar-processos', false], ['modal-lote-cnj', true]]);
    assert.equal(t.el('lote-cnj-texto').value, '');
});
