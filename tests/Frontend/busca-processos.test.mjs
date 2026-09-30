import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { test } from 'node:test';
import vm from 'node:vm';

// Botão único "Buscar processos": um campo que reconhece número CNJ, CPF/CNPJ ou OAB e segue para
// o fluxo certo. Spec: docs/produtos/monitoramento-processos/djen-monitoramento-por-oab.md §Busca única.
const codigo = readFileSync(new URL('../../public/js/busca-processos.js', import.meta.url), 'utf8');

function tela(oabLiberado = '1') {
    const elementos = new Map(), clicados = [], eventos = [], navegacoes = [];
    function elemento(id) {
        const el = {
            id, value: '', textContent: '', disabled: false, hidden: false, style: {}, dataset: {}, listeners: {},
            classList: { add() {}, remove() {}, toggle() {} },
            addEventListener(tipo, fn) { this.listeners[tipo] = fn; },
            dispatchEvent(e) { eventos.push([id, e.type]); },
            click() { clicados.push(id); },
            focus() {}, setAttribute() {},
        };
        elementos.set(id, el);
        return el;
    }
    ['modal-buscar-processos', 'btn-buscar-processos', 'input-buscar-processos', 'reconhecido-buscar-processos',
        'btn-continuar-buscar-processos', 'bloco-oab-buscar-processos', 'btn-novo-processo', 'input-numero-processo',
        'btn-buscar-documento', 'input-documento-busca'].forEach(elemento);
    elementos.get('modal-buscar-processos').dataset.oabLiberado = oabLiberado;
    const contexto = {
        window: { modalPainel() {}, navigateTo(u) { navegacoes.push(u); } },
        document: { getElementById: (id) => elementos.get(id) || null, querySelector: () => null },
        Event: class { constructor(type) { this.type = type; } },
        fetch: async () => ({ ok: true, json: async () => ({ ok: true, id: 5 }) }),
        setTimeout: (fn) => fn(),
    };
    contexto.window.document = contexto.document;
    vm.runInNewContext(codigo, contexto);
    return { w: contexto.window, el: (id) => elementos.get(id), clicados, eventos, navegacoes };
}

test('reconhece número CNJ com e sem máscara', () => {
    const { w } = tela();
    for (const v of ['1000744-04.2026.8.26.0022', '10007440420268260022', ' 1000744-04.2026.8.26.0022 ']) {
        const r = w.BuscaProcessos.reconhecer(v);
        assert.equal(r.tipo, 'cnj', v);
        assert.equal(r.valor, '10007440420268260022');
    }
});

test('reconhece CPF e CNPJ, inclusive o alfanumérico', () => {
    const { w } = tela();
    assert.deepEqual(w.BuscaProcessos.reconhecer('123.456.789-09').tipo, 'cpf');
    assert.deepEqual(w.BuscaProcessos.reconhecer('12.345.678/0001-95').tipo, 'cnpj');
    assert.deepEqual(w.BuscaProcessos.reconhecer('12.ABC.345/01DE-35').tipo, 'cnpj');
});

test('reconhece OAB nas grafias do cliente', () => {
    const { w } = tela();
    for (const v of ['SP 117.177', '117177/SP', 'OAB/SP 117.177', 'sp117177', 'SP 017177']) {
        const r = w.BuscaProcessos.reconhecer(v);
        assert.equal(r.tipo, 'oab', v);
        assert.equal(r.uf, 'SP');
        assert.equal(r.numero, v === 'SP 017177' ? '17177' : '117177');
    }
});

test('não chuta o que não reconhece', () => {
    const { w } = tela();
    for (const v of ['', '12345', 'XX117177', 'SP', 'processo do joão', '1000744-04.2026']) {
        assert.equal(w.BuscaProcessos.reconhecer(v), null, v);
    }
});

test('número CNJ abre o modal de número JÁ preenchido', () => {
    const t = tela();
    t.w.iniciarBuscaProcessos();
    t.el('input-buscar-processos').value = '1000744-04.2026.8.26.0022';
    t.el('input-buscar-processos').listeners.input();
    t.el('btn-continuar-buscar-processos').listeners.click();

    assert.deepEqual(t.clicados, ['btn-novo-processo']);
    assert.equal(t.el('input-numero-processo').value, '1000744-04.2026.8.26.0022');
    assert.deepEqual(t.eventos.at(-1), ['input-numero-processo', 'input']);
});

test('CPF/CNPJ abre o modal de documento JÁ preenchido', () => {
    const t = tela();
    t.w.iniciarBuscaProcessos();
    t.el('input-buscar-processos').value = '12.345.678/0001-95';
    t.el('input-buscar-processos').listeners.input();
    t.el('btn-continuar-buscar-processos').listeners.click();

    assert.deepEqual(t.clicados, ['btn-buscar-documento']);
    assert.equal(t.el('input-documento-busca').value, '12.345.678/0001-95');
});

test('texto não reconhecido deixa o botão desabilitado', () => {
    const t = tela();
    t.w.iniciarBuscaProcessos();
    t.el('input-buscar-processos').value = 'qualquer coisa';
    t.el('input-buscar-processos').listeners.input();

    assert.equal(t.el('btn-continuar-buscar-processos').disabled, true);
});

test('OAB: acompanhar leva à tela com o modal de estados da OAB nova', async () => {
    const t = tela();
    t.w.iniciarBuscaProcessos();
    t.el('input-buscar-processos').value = 'MS 9.223';
    t.el('input-buscar-processos').listeners.input();
    t.el('btn-continuar-buscar-processos').listeners.click();
    await new Promise((r) => setImmediate(r));
    assert.deepEqual(t.navegacoes, ['/app/oab?estados=5']);
});

test('OAB fora da janela (quem não é admin): reconhece, mas avisa que está em breve e não segue', () => {
    const t = tela('0');
    t.w.iniciarBuscaProcessos();
    t.el('input-buscar-processos').value = 'MS 9.223';
    t.el('input-buscar-processos').listeners.input();

    assert.equal(t.el('btn-continuar-buscar-processos').disabled, true);
    assert.match(t.el('reconhecido-buscar-processos').textContent, /em breve/i);
});
