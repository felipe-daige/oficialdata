import { test } from 'node:test';
import assert from 'node:assert/strict';
import vm from 'node:vm';
import { readFileSync } from 'node:fs';
import { randomUUID } from 'node:crypto';
const codigo = readFileSync(new URL('../../public/js/calculo-autosave.js', import.meta.url), 'utf8');
const tick = () => new Promise(resolve => setImmediate(resolve));
function setup(fetchImpl, dataset = {}) {
    const calls = [], storage = new Map(), eventos = {}, status = {};
    const root = { addEventListener: (e, f) => { eventos['root:' + e] = f; }, isConnected: true, dataset: { usuario: '7', ...dataset }, querySelector: s => s.includes('status') ? status : { addEventListener() {} } };
    const location = { href: 'https://teste.local/app/custo-processo/novo' };
    let data = { editor: 'custo', etapa: '1', dados: { titulo: '', numero_processo: '123' } }, revision = 0;
    const window = { dispatchEvent() {}, addEventListener: (e, f) => { eventos[e] = f; }, removeEventListener() {} };
    vm.runInNewContext(codigo, { window, URL, Event, location, crypto: { randomUUID },
        document: { body: {}, querySelector: () => ({ content: 'csrf' }) },
        history: { state: { keep: true }, replaceState: (_, __, url) => { location.href = new URL(url, location.href).href; } },
        localStorage: { getItem: k => storage.get(k), setItem: (k, v) => storage.set(k, v), removeItem: k => storage.delete(k) },
        MutationObserver: class { observe() {} disconnect() {} }, setTimeout: () => 1, clearTimeout() {},
        fetch: async (url, opts) => { const body = JSON.parse(opts.body); calls.push({ url, method: opts.method, body }); return fetchImpl ? fetchImpl(url, body, calls.length) : { ok: true, json: async () => ({ id: 42, revisao: ++revision }) }; },
    });
    const api = window.criarAutosaveCalculo(root, { tipo: 'custo', snapshot: () => data, titulo: () => 'Custo automático' });
    return { api, calls, storage, root, status, location, eventos, set: x => { data = x; } };
}
test('abrir e calcular sem editar não cria registro', async () => {
    const a = setup(); a.api.valid(a.api.snapshot()); await a.api.flush();
    assert.equal(a.calls.length, 0);
});
test('rascunho vira conclusão no mesmo ID, com título automático e sem navegar', async () => {
    const a = setup(); a.api.changed(); await a.api.flush();
    assert.equal(a.calls.length, 1); assert.equal(a.calls[0].body.id, null);
    a.api.valid(a.api.snapshot()); await tick();
    assert.equal(a.calls.length, 2); assert.equal(a.calls[1].method, 'PUT');
    assert.equal(a.calls[1].url, '/app/custo-processo/42');
    assert.equal(a.calls[1].body.titulo, 'Custo automático');
    assert.match(a.status.textContent, /Salvo automaticamente/);
    assert.equal(a.storage.size, 0);
});
test('edição durante request em voo é salva depois; resultado antigo não conclui', async () => {
    let resolve;
    const a = setup(async (_, body, n) => {
        if (n === 1) await new Promise(r => { resolve = r; });
        return { ok: true, json: async () => ({ id: 42, revisao: n }) };
    });
    a.api.changed(); const antigo = a.api.snapshot(); const p = a.api.flush();
    a.set({ editor: 'custo', etapa: '2', dados: { titulo: 'Nova versão' } }); a.api.changed(); a.api.valid(antigo);
    resolve(); await p; await tick();
    assert.equal(a.calls.length, 2); assert.equal(a.calls[1].body.rascunho.dados.titulo, 'Nova versão');
    assert.equal(a.calls.filter(c => c.method === 'PUT').length, 0);
});
test('falha mantém cópia local e retry usa a mesma chave sem declarar salvo', async () => {
    const a = setup(async (_, __, n) => { if (n === 1) throw Error('offline'); return { ok: true, json: async () => ({ id: 42, revisao: 1 }) }; });
    a.api.changed(); await a.api.flush(); assert.equal(a.storage.size, 1);
    assert.doesNotMatch(a.status.textContent, /Salvo automaticamente/);
    await a.api.flush(); assert.equal(a.calls[0].body.chave, a.calls[1].body.chave); assert.equal(a.storage.size, 0);
});
test('409 bloqueia novas escritas e preserva alterações locais', async () => {
    const a = setup(async () => ({ ok: false, status: 409, json: async () => ({}) }));
    a.api.changed(); await a.api.flush(); a.api.changed(); await a.api.flush();
    assert.equal(a.calls.length, 1); assert.equal(a.storage.size, 1); assert.match(a.status.textContent, /versão da conta/);
});
test('resposta de página removida não muda URL da próxima tela', async () => {
    let resolve;
    const a = setup(async () => { await new Promise(r => { resolve = r; }); return { ok: true, json: async () => ({ id: 42, revisao: 1 }) }; });
    a.api.changed(); const p = a.api.flush(); a.root.isConnected = false; a.location.href = 'https://teste.local/app/calculos';
    resolve(); await p; assert.equal(a.location.href, 'https://teste.local/app/calculos');
});

test('retorno aguarda salvar e só então navega ao processo', async () => {
    const a = setup(); a.api.changed();
    const link = { dataset: {}, href: '/app/processos/19' };
    let prevented = false;
    await a.eventos['root:click']({ target: { closest: () => link }, button: 0, preventDefault() { prevented = true; }, stopPropagation() {} });
    assert.equal(prevented, true);
    assert.equal(a.calls.length, 1);
    assert.equal(a.location.href, '/app/processos/19');
});
test('falha no salvamento impede retorno e mantém alterações locais', async () => {
    const a = setup(async () => { throw Error('offline'); }); a.api.changed();
    const link = { dataset: {}, href: '/app/processos/19' };
    await a.eventos['root:click']({ target: { closest: () => link }, button: 0, preventDefault() {}, stopPropagation() {} });
    assert.notEqual(a.location.href, '/app/processos/19');
    assert.equal(a.storage.size, 1);
});

test('concluir não deixa rascunho aparecer como cálculo terminado', async () => {
    const a = setup(); a.api.changed();
    const link = { dataset: { calculoConcluir: '' }, href: '/app/processos/19' };
    await a.eventos['root:click']({ target: { closest: () => link }, button: 0, preventDefault() {}, stopPropagation() {} });
    assert.notEqual(a.location.href, '/app/processos/19');
    assert.match(a.status.textContent, /Aguarde o resultado/);
    a.api.valid(a.api.snapshot()); await tick();
    await a.eventos['root:click']({ target: { closest: () => link }, button: 0, preventDefault() {}, stopPropagation() {} });
    assert.equal(a.location.href, '/app/processos/19');
});
