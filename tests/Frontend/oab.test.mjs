import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { test } from 'node:test';
import vm from 'node:vm';

// Tela /app/oab: máscara do campo e modal "Estados e tribunais".
// Spec: docs/produtos/monitoramento-processos/djen-monitoramento-por-oab.md §F3.
const codigo = readFileSync(new URL('../../public/js/oab.js', import.meta.url), 'utf8');

function el(id = '', dataset = {}) {
    const classes = new Set(), attrs = {};
    return {
        id, dataset, value: '', textContent: '', disabled: false, hidden: false, style: {}, listeners: {},
        classList: {
            add: (c) => classes.add(c), remove: (c) => classes.delete(c), contains: (c) => classes.has(c),
            toggle(c, on = !classes.has(c)) { if (on) classes.add(c); else classes.delete(c); },
        },
        setAttribute(k, v) { attrs[k] = String(v); }, getAttribute: (k) => attrs[k] ?? null,
        addEventListener(t, fn) { this.listeners[t] = fn; }, focus() {}, setSelectionRange() {},
    };
}

function tela(opcoes = {}) {
    const ids = new Map(), fetches = [], navegacoes = [], paineis = [], timers = [], chamadasCard = [];
    ['oab-nova', 'oab-erro', 'modal-estados-oab', 'titulo-estados-oab', 'contador-estados-oab',
        'btn-salvar-estados-oab', 'btn-sugeridos-estados-oab', 'btn-completos-estados-oab', 'btn-limpar-estados-oab',
        'aviso-historico-oab']
        .forEach((i) => ids.set(i, el(i)));
    const cards = ['SP', 'MG', 'BA', 'RJ'].map((uf) => el('card-' + uf, { ufCard: uf, nivel: uf === 'BA' ? 'intimacoes' : 'completa' }));
    const contagens = cards.map((c) => el('n-' + c.dataset.ufCard, { processosUf: c.dataset.ufCard }));
    const abrir = el('abrir-7', { estadosOab: '7', rotulo: 'SP 117.177', estados: '["SP"]', sugeridos: '["SP","MG"]', processosPorUf: '{"MG":1}', historico: opcoes.historico || 'carregado' });
    ids.get('modal-estados-oab').querySelectorAll = (s) => s === '[data-uf-card]' ? cards : s === '[data-processos-uf]' ? contagens : [];
    const ctx = {
        window: { modalPainel(id, on) { paineis.push([id, on]); }, navigateTo(u) { navegacoes.push(u); }, location: { search: opcoes.search || '' } },
        document: {
            getElementById: (i) => ids.get(i) || null,
            querySelectorAll: (s) => s === '[data-estados-oab]' ? [abrir] : s === '[data-oab-progresso]' ? (opcoes.progresso || []) : [],
            querySelector: () => ({ content: 'tok' }),
        },
        fetch: async (url, opts) => {
            fetches.push([url, opts]);
            const corpo = url.endsWith('/progresso') ? (opcoes.respostas || []).shift() : { ok: true, id: 9 };
            return { ok: true, json: async () => corpo };
        },
        setTimeout: (fn, ms) => { timers.push([fn, ms]); return timers.length; },
        clearTimeout: () => {},
        JSON, Promise,
    };
    ctx.window.document = ctx.document;
    ctx.window._cleanupFunctions = {};
    ctx.window.ProgressoCard = { ligar: (id) => ({
        atualizar: (d) => chamadasCard.push(['atualizar', id, d]),
        concluir: (d) => chamadasCard.push(['concluir', id, d]),
        desligar: () => chamadasCard.push(['desligar', id]),
    }) };
    // O arquivo já chama `iniciarTelaOab()` ao carregar; chamar de novo aqui ligava DOIS pollers.
    vm.runInNewContext(codigo, ctx);
    const sel = () => cards.filter((c) => c.getAttribute('aria-checked') === 'true').map((c) => c.dataset.ufCard);
    return { w: ctx.window, ids, cards, contagens, abrir, fetches, sel, navegacoes, paineis, timers, chamadasCard };
}

test('máscara: UF em maiúscula na frente e número com ponto de milhar', () => {
    const { w } = tela();
    const m = w.mascararOab;
    assert.equal(m('sp117177'), 'SP 117.177');
    assert.equal(m('SP 117.177'), 'SP 117.177');
    assert.equal(m('117177sp'), 'SP 117.177');
    assert.equal(m('s'), 'S');
    assert.equal(m('sp1'), 'SP 1');
    assert.equal(m('sp1171'), 'SP 1.171');
    assert.equal(m('mg1234567'), 'MG 1.234.567');
    assert.equal(m('sp12345678'), 'SP 1.234.567', 'no máximo 7 dígitos');
    assert.equal(m('oab/sp 117.177'), 'SP 117.177', 'o rótulo "OAB" não vira UF');
});

test('o campo aplica a máscara enquanto digita', () => {
    const t = tela();
    const campo = t.ids.get('oab-nova');
    campo.value = 'rj95237';
    campo.listeners.input();
    assert.equal(campo.value, 'RJ 95.237');
});

test('abrir o modal marca os estados da OAB, põe o título e as contagens', () => {
    const t = tela();
    t.abrir.listeners.click();
    assert.deepEqual(t.sel(), ['SP']);
    assert.match(t.ids.get('titulo-estados-oab').textContent, /SP 117\.177/);
    assert.match(t.ids.get('contador-estados-oab').textContent, /1 estado/);
    assert.equal(t.contagens.find((c) => c.dataset.processosUf === 'MG').textContent, '1 processo');
    assert.equal(t.contagens.find((c) => c.dataset.processosUf === 'SP').textContent, '');
});

test('clicar no card alterna, e os atalhos marcam sugeridos, completos ou limpam', () => {
    const t = tela();
    t.abrir.listeners.click();
    t.cards.find((c) => c.dataset.ufCard === 'BA').listeners.click();
    assert.deepEqual(t.sel(), ['SP', 'BA']);
    t.ids.get('btn-sugeridos-estados-oab').listeners.click();
    assert.deepEqual(t.sel(), ['SP', 'MG']);
    t.ids.get('btn-completos-estados-oab').listeners.click();
    assert.deepEqual(t.sel(), ['SP', 'MG', 'RJ']);
    t.ids.get('btn-limpar-estados-oab').listeners.click();
    assert.deepEqual(t.sel(), []);
    assert.equal(t.ids.get('btn-salvar-estados-oab').disabled, true, 'sem estado nenhum não salva');
});

test('salvar manda os estados escolhidos para a OAB certa', async () => {
    const t = tela();
    t.abrir.listeners.click();
    t.cards.find((c) => c.dataset.ufCard === 'MG').listeners.click();
    await t.ids.get('btn-salvar-estados-oab').listeners.click();
    const [url, opts] = t.fetches.at(-1);
    assert.equal(url, '/app/oab/7/estados');
    assert.equal(opts.method, 'PATCH');
    assert.deepEqual(JSON.parse(opts.body), { estados: ['SP', 'MG'] });
});

test('adicionar leva à tela já com o modal de estados da OAB nova', async () => {
    const t = tela();
    t.ids.get('oab-nova').value = 'MS 9.223';
    await t.w.oabAdicionar();
    await new Promise((r) => setImmediate(r));
    assert.deepEqual(t.navegacoes, ['/app/oab?estados=9']);
});

test('?estados=ID abre o modal daquela OAB ao carregar a tela', () => {
    const t = tela({ search: '?estados=7' });
    assert.deepEqual(t.paineis.at(-1), ['modal-estados-oab', true]);
    assert.match(t.ids.get('titulo-estados-oab').textContent, /SP 117\.177/);
});

test('com o histórico ainda carregando, o modal avisa que as sugestões vêm em instantes', () => {
    const t = tela({ historico: 'carregando' });
    t.abrir.listeners.click();
    assert.equal(t.ids.get('aviso-historico-oab').hidden, false);
    const t2 = tela();
    t2.abrir.listeners.click();
    assert.equal(t2.ids.get('aviso-historico-oab').hidden, true);
});

test('cartão de espera: consulta o progresso, repassa o cartão do servidor e conclui no fim', async () => {
    const cartao = { estado: 'Em andamento', frase: 'Lendo o histórico da OAB no DJEN…', contador: { feitos: 12, total: 269, unidade: 'publicações' }, fracao: 0.02 };
    const fim = { estado: 'Concluído', frase: 'Carteira pronta', achados: '59 processos encontrados' };
    const t = tela({
        progresso: [el('p7', { oabProgresso: '7' })],
        respostas: [{ concluido: false, cartao }, { concluido: true, cartao: fim }],
    });
    const tick = async () => { const [fn] = t.timers.shift(); await fn(); await new Promise((r) => setImmediate(r)); };

    await tick();
    assert.equal(t.fetches.at(-1)[0], '/app/oab/7/progresso');
    assert.deepEqual(t.chamadasCard.at(-1), ['atualizar', 'oab-7-card', cartao]);
    assert.equal(t.timers.at(-1)[1], 3000, 'reagenda em 3 s enquanto não conclui');

    await tick();
    assert.equal(t.chamadasCard.at(-1)[0], 'concluir');
    assert.equal(t.chamadasCard.at(-1)[2].estado, 'Concluído');
    assert.equal(typeof t.w._cleanupFunctions.oabProgresso, 'function', 'SPA: o timer sai ao trocar de tela');
});

test('concluir não recarrega com o modal de estados aberto — espera ele fechar', async () => {
    const t = tela({
        progresso: [el('p7', { oabProgresso: '7' })],
        respostas: [{ concluido: true, cartao: { estado: 'Concluído' } }],
    });
    const modal = t.ids.get('modal-estados-oab');
    // Aberto = sem `hidden` (é assim que o `modalPainel` marca).
    const tick = async () => { const [fn] = t.timers.shift(); await fn(); await new Promise((r) => setImmediate(r)); };

    await tick();                 // progresso → concluir, agenda o recarregar
    await tick();                 // modal aberto: adia
    assert.deepEqual(t.navegacoes, []);

    modal.classList.add('hidden');
    await tick();                 // modal fechado: recarrega
    assert.deepEqual(t.navegacoes, ['/app/oab']);
});
