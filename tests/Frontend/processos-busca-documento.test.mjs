import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { test } from 'node:test';
import vm from 'node:vm';

const codigo = readFileSync(new URL('../../public/js/processos.js', import.meta.url), 'utf8');

// Exercita os listeners reais do modal. Só o DOM e a rede são substituídos.
function tela(storage = new Map(), usuario = '123') {
    const elementos = new Map(), chamadas = [];
    function elemento(id = '') {
        const classes = new Set();
        const el = { id, dataset: {}, style: {}, value: '', textContent: '', checked: false,
            hidden: false, disabled: false, options: [], listeners: {},
            classList: {
                contains: (c) => classes.has(c), add: (c) => classes.add(c), remove: (c) => classes.delete(c),
                toggle(c, on = !classes.has(c)) { if (on) classes.add(c); else classes.delete(c); },
            },
            addEventListener(tipo, fn) { this.listeners[tipo] = fn; },
            setAttribute() {}, setSelectionRange() {}, focus() {}, querySelector: () => null,
            matches: (s) => s === '[data-fonte-busca]' && !!el.dataset.fonteBusca,
        };
        elementos.set(id, el);
        return el;
    }
    const ids = ['modal-busca-documento', 'btn-buscar-documento', 'input-documento-busca',
        'feedback-documento', 'btn-confirmar-busca', 'custo-busca', 'bloco-associacao-busca',
        'select-associacao-busca', 'select-cliente-busca', 'input-nome-busca', 'bloco-finalidade-busca',
        'input-finalidade-busca', 'check-todas-fontes', 'contagem-fontes', 'resumo-fontes-busca',
        'filtro-tribunais-busca', 'somente-selecionados-busca', 'status-filtro-tribunais',
        'vazio-filtro-tribunais', 'btn-cancelar-busca', 'cota-busca', 'recalcular-custo-busca',
        'selecionar-kit-judicial', 'estado-kit-judicial'];
    ids.forEach(elemento);
    elementos.get('modal-busca-documento').dataset.pedidoUsuario = usuario;
    const linhas = ['TJSP — São Paulo', 'TJRJ — Rio de Janeiro', 'TJMG — Minas Gerais'].map((nome, i) => {
        const linha = elemento('linha'+i), cb = elemento('fonte'+i);
        linha.dataset = { nomeTribunal: nome, fonteLinha: 'fonte'+i, tiposPessoa: i === 1 ? 'PJ' : 'PF,PJ' };
        cb.dataset = { fonteBusca: 'fonte'+i, preco: '1' }; cb.checked = true;
        linha.querySelector = () => cb;
        return linha;
    });
    elementos.get('modal-busca-documento').querySelectorAll = () => linhas;
    elementos.get('modal-busca-documento').querySelector = (s) => elementos.get(s.replace('#', '')) || null;
    linhas[0].dataset.kitPessoas = 'PF,PJ';
    linhas[1].dataset.kitPessoas = 'PJ';
    linhas[2].dataset.kitPessoas = '';
    const document = { readyState: 'loading', addEventListener() {}, querySelector: () => null,
        getElementById: (id) => elementos.get(id) || null };
    const window = { modalPainel() {} };
    // Expõe apenas a inicialização para testar a busca isolada dos demais modais da página.
    vm.runInNewContext(codigo.replace('    // Primeira carga (hit direto',
        '    window.iniciarBuscaTeste = function(p) { paginaAtiva = p; ligarBuscaPorDocumento(p); };\n    // Primeira carga (hit direto'), {
        document, window, setTimeout(fn, ms) { if (ms === 180) queueMicrotask(fn); }, clearTimeout() {},
        localStorage: { getItem: (k) => storage.get(k) || null, setItem: (k,v) => storage.set(k,v), removeItem: k => storage.delete(k) },
        fetch: async (url, opcoes) => {
            chamadas.push({ url, body: JSON.parse(opcoes.body) });
            if (url.endsWith('/fontes/calcular-custo')) return { ok: true, json: async () => ({ success: true, custo_total_reais: JSON.parse(opcoes.body).fontes.length, preco_estimado: false, franquia_celulas_cobertas: 0 }) };
            return { ok: true, json: async () => url.endsWith('/alvo/resolver')
                ? { success: true, tipo: 'cliente', id: 1 }
                : { success: false, error: 'Envio interceptado no teste.' } };
        },
    });
    window.iniciarBuscaTeste({});
    function evento(id, tipo) { elementos.get(id).listeners[tipo]({ target: elementos.get(id) }); }
    evento('btn-buscar-documento', 'click');
    return { elementos, linhas, chamadas,
        cotar: () => new Promise(setImmediate),
        abrir: () => evento('btn-buscar-documento', 'click'),
        digitar(id, valor) { elementos.get(id).value = valor; evento(id, 'input'); },
        marcar(id, valor) {
            elementos.get(id).checked = valor;
            if (id === 'somente-selecionados-busca') evento(id, 'change');
            else elementos.get('modal-busca-documento').listeners.change({ target: elementos.get(id) });
        },
        async enviar() { evento('btn-confirmar-busca', 'click'); await new Promise(setImmediate); },
        total: () => elementos.get('custo-busca').textContent,
        exibidas: () => linhas.filter((l) => !l.hidden && !l.classList.contains('hidden')).length,
    };
}

test('kit seleciona apenas provas do documento e recota no fluxo existente', async () => {
    const t = tela();
    const selecionar = () => t.elementos.get('selecionar-kit-judicial').listeners.click();
    selecionar();
    assert.match(t.elementos.get('estado-kit-judicial').textContent, /Informe o CPF/);
    t.digitar('input-documento-busca', '11222333000181');
    selecionar();
    await t.cotar();
    assert.equal(t.total(), 'R$ 2,00');
    assert.equal(t.elementos.get('fonte2').checked, false);
    t.digitar('input-documento-busca', '12345678909');
    selecionar();
    await t.cotar();
    assert.equal(t.total(), 'R$ 1,00');
    assert.match(t.elementos.get('estado-kit-judicial').textContent, /primeiro para CNPJ/);
    assert.equal(t.elementos.get('fonte1').checked, false);
    assert.equal(t.chamadas.some((c) => c.url.endsWith('/fontes/executar')), false);
});

test('filtro ignora acentos e caixa sem alterar total ou fontes enviadas', async () => {
    const t = tela();
    t.digitar('input-documento-busca', '11222333000181');
    t.digitar('filtro-tribunais-busca', 'SAO PAULO');
    await t.cotar();
    assert.equal(t.exibidas(), 1);
    assert.equal(t.total(), 'R$ 3,00');
    assert.match(t.elementos.get('status-filtro-tribunais').textContent, /2 selecionad/);
    await t.enviar();
    assert.deepEqual(t.chamadas.find((c) => c.url.endsWith('/fontes/executar')).body.fontes,
        ['fonte0', 'fonte1', 'fonte2']);
});

test('todos atua fora do filtro; selecao persiste e apenas filtros visuais reiniciam', async () => {
    const t = tela();
    t.digitar('input-documento-busca', '11222333000181');
    t.digitar('filtro-tribunais-busca', 'TJSP');
    t.marcar('check-todas-fontes', false);
    assert.equal(t.total(), 'R$ 0,00');
    t.marcar('fonte0', true);
    t.marcar('somente-selecionados-busca', true);
    t.digitar('filtro-tribunais-busca', 'inexistente');
    await t.cotar();
    assert.equal(t.exibidas(), 0);
    assert.equal(t.total(), 'R$ 1,00');
    assert.equal(t.elementos.get('vazio-filtro-tribunais').classList.contains('hidden'), false);
    t.abrir();
    assert.equal(t.elementos.get('filtro-tribunais-busca').value, '');
    assert.equal(t.elementos.get('somente-selecionados-busca').checked, false);
    assert.equal(t.total(), 'R$ 0,00');
    assert.equal(t.elementos.get('check-todas-fontes').indeterminate, true);
    t.marcar('somente-selecionados-busca', true);
    assert.equal(t.exibidas(), 1);
    t.marcar('fonte0', false);
    assert.equal(t.exibidas(), 0);
    assert.equal(t.elementos.get('btn-confirmar-busca').disabled, true);
});

test('reenvio conserva pedido e alteracao da selecao cria nova intencao', async () => {
    const t = tela();
    t.digitar('input-documento-busca', '00000000000191');
    await t.cotar();
    await t.enviar();
    await t.enviar();
    let envios = t.chamadas.filter(c => c.url.endsWith('/fontes/executar'));
    assert.equal(envios.length, 2);
    assert.equal(envios[0].body.pedido_busca, envios[1].body.pedido_busca);
    assert.equal(envios[0].body.tab_id, envios[0].body.pedido_busca);
    assert.equal(envios[0].body.total_confirmado, 3);
    t.marcar('fonte0', false);
    await t.cotar();
    await t.enviar();
    envios = t.chamadas.filter(c => c.url.endsWith('/fontes/executar'));
    assert.notEqual(envios[2].body.pedido_busca, envios[0].body.pedido_busca);
});

test('recarregar recupera pedido pendente sem misturar usuarios', async () => {
    const storage = new Map();
    async function executar(usuario) {
        const t = tela(storage, usuario);
        t.digitar('input-documento-busca', '00000000000191');
        await t.cotar();
        await t.enviar();
        return t.chamadas.find(c => c.url.endsWith('/fontes/executar')).body.pedido_busca;
    }
    const primeiro = await executar('123');
    assert.equal(await executar('123'), primeiro);
    assert.notEqual(await executar('456'), primeiro);
    assert.equal(JSON.stringify([...storage]).includes('00000000000191'), false);
});

test('compatibilidade CPF/CNPJ continua excluindo fonte PJ do total e do envio', async () => {
    const t = tela();
    t.digitar('input-documento-busca', '52998224725');
    t.digitar('filtro-tribunais-busca', 'TJRJ');
    await t.cotar();
    assert.equal(t.exibidas(), 0);
    assert.equal(t.total(), 'R$ 2,00');
    t.marcar('check-todas-fontes', true);
    await t.cotar();
    assert.equal(t.elementos.get('fonte1').checked, false);
    await t.enviar();
    assert.deepEqual(t.chamadas.find((c) => c.url.endsWith('/fontes/executar')).body.fontes, ['fonte0', 'fonte2']);
    t.digitar('input-documento-busca', '11222333000181');
    t.marcar('check-todas-fontes', true);
    await t.cotar();
    assert.equal(t.total(), 'R$ 3,00');
    assert.equal(t.exibidas(), 1);
});
