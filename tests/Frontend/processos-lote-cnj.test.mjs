import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { test } from 'node:test';
import vm from 'node:vm';

// Drawer "Colar vários números". Quem decide o que é número válido é o servidor; o JS só conta
// ao vivo e guarda o estado "conferido" para não deixar confirmar uma lista que mudou.
const codigo = readFileSync(new URL('../../public/js/processos-lote-cnj.js', import.meta.url), 'utf8');

const IDS = ['modal-lote-cnj', 'lote-cnj-texto', 'lote-cnj-contagem', 'lote-cnj-gaveta', 'lote-cnj-cliente',
    'lote-cnj-periodo', 'lote-cnj-resumo', 'lote-cnj-custo', 'lote-cnj-progresso', 'lote-cnj-conferir',
    'lote-cnj-confirmar', 'lote-cnj-abrir-gaveta', 'lote-cnj-aviso', 'btn-lote-cnj', 'link-lote-cnj',
    'btn-fechar-lote-cnj'];

const CONFERIDO = { ok: true, itens: [], contagem: { buscar: 1, no_acervo: 0, nao_atendido: 0, invalido: 0 }, custo_agora: 0.6, custo_mensal_estimado: 18, saldo_suficiente: true };

// `tardio`: o script carrega ANTES do markup do modal (é o que acontece na primeira carga, porque
// o <script> mora no cabeçalho e `_modais` vem depois); `montar()` insere o markup depois.
function tela({ respostas = {}, tardio = false, fetchProprio = null } = {}) {
    const els = new Map(), chamadas = [], aberturas = [], docListeners = {}, timers = [];
    function elemento(id) {
        const aberto = { hidden: true };
        const el = {
            id, value: '', textContent: '', disabled: false, hidden: false, style: {}, dataset: {}, listeners: {}, children: [],
            classList: { add() {}, remove() {}, toggle() {}, contains: (c) => c === 'hidden' && aberto.hidden },
            addEventListener(t, fn) { this.listeners[t] = fn; },
            removeEventListener() {},
            appendChild(c) { this.children.push(c); return c; },
            replaceChildren(...c) { this.children = c; },
            setAttribute() {}, focus() {}, querySelectorAll: () => [],
            __aberto: aberto,
        };
        els.set(id, el);
        return el;
    }
    function montar() {
        IDS.forEach(elemento);
        els.get('lote-cnj-confirmar').hidden = true;
    }
    if (!tardio) montar();
    const ctx = {
        window: {
            _cleanupFunctions: {},
            modalPainel(id, abrir) { aberturas.push([id, abrir]); const e = els.get(id); if (e) e.__aberto.hidden = !abrir; },
        },
        document: {
            readyState: tardio ? 'loading' : 'complete',
            getElementById: (id) => els.get(id) || null,
            querySelector: () => ({ getAttribute: () => 'tok', content: 'tok' }),
            createElement: () => elemento('x' + els.size),
            createTextNode: (t) => ({ textContent: t }),
            addEventListener(t, fn) { (docListeners[t] = docListeners[t] || []).push(fn); },
            removeEventListener() {},
        },
        // O poll agenda a próxima volta aqui; o teste roda `timers` quando quer simular o tempo.
        Intl, Date, JSON, Math, Promise, setTimeout: (fn) => { timers.push(fn); return timers.length; }, clearTimeout() {},
        fetch: fetchProprio ? (url, opts) => { chamadas.push([url, opts]); return fetchProprio(url, opts); } : async (url, opts) => {
            chamadas.push([url, opts]);
            const corpo = respostas[url] || CONFERIDO;
            return { ok: true, status: corpo.__status || 200, json: async () => corpo };
        },
    };
    ctx.window.document = ctx.document;
    vm.runInNewContext(codigo, ctx);
    const t = { w: ctx.window, el: (id) => els.get(id), chamadas, aberturas, montar, timers };
    t.docClick = (id) => (docListeners.click || []).forEach((fn) => fn({
        target: { closest: (sel) => (sel.split(',').map((x) => x.trim().slice(1)).includes(id) ? els.get(id) : null) },
    }));
    t.docTecla = (key) => (docListeners.keydown || []).forEach((fn) => fn({ key }));
    t.corpo = (n) => JSON.parse(chamadas[n][1].body);
    return t;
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
    const t = tela({ respostas: { '/app/processos/lote-cnj/conferir': { ok: true, itens: [], contagem: { buscar: 0, no_acervo: 0, nao_atendido: 1, invalido: 1 }, custo_agora: 0, custo_mensal_estimado: 0, saldo_suficiente: true } } });
    t.w.iniciarLoteCnj();
    t.el('lote-cnj-texto').value = `${A}\n${B}`;
    await t.el('lote-cnj-conferir').listeners.click();
    assert.equal(t.el('lote-cnj-confirmar').disabled, true);
});

test('o atalho dentro da busca fecha a busca e abre o drawer vazio', () => {
    const t = tela();
    t.w.iniciarLoteCnj();
    t.el('lote-cnj-texto').value = 'sobra';
    t.docClick('link-lote-cnj');
    assert.deepEqual(t.aberturas, [['modal-buscar-processos', false], ['modal-lote-cnj', true]]);
    assert.equal(t.el('lote-cnj-texto').value, '');
});

test('script carregado antes do markup: o botão e o atalho abrem o drawer assim mesmo (delegação)', () => {
    const t = tela({ tardio: true });
    t.montar();
    t.docClick('btn-lote-cnj');
    assert.deepEqual(t.aberturas.at(-1), ['modal-lote-cnj', true]);
    t.docClick('link-lote-cnj');
    assert.deepEqual(t.aberturas.slice(-2), [['modal-buscar-processos', false], ['modal-lote-cnj', true]]);
});

test('o X do cabeçalho e o Esc fecham o drawer; Esc com ele fechado não faz nada', () => {
    const t = tela();
    t.w.LoteCnj.abrir('');
    t.el('btn-fechar-lote-cnj').listeners.click();
    assert.deepEqual(t.aberturas.at(-1), ['modal-lote-cnj', false]);

    t.w.LoteCnj.abrir('');
    const antes = t.aberturas.length;
    t.docTecla('Escape');
    assert.deepEqual(t.aberturas.at(-1), ['modal-lote-cnj', false]);
    assert.equal(t.aberturas.length, antes + 1);

    const n = t.aberturas.length;
    t.docTecla('Escape');
    assert.equal(t.aberturas.length, n);
});

test('editar o texto com o conferir em voo descarta a resposta atrasada', async () => {
    let soltar;
    const t = tela({ fetchProprio: () => new Promise((r) => { soltar = () => r({ ok: true, status: 200, json: async () => CONFERIDO }); }) });
    t.w.iniciarLoteCnj();
    t.el('lote-cnj-texto').value = `${A}\n${B}`;
    const voo = t.el('lote-cnj-conferir').listeners.click();
    assert.equal(t.el('lote-cnj-texto').disabled, true, 'formulário travado durante o conferir');
    t.el('lote-cnj-texto').value = A;
    t.el('lote-cnj-texto').listeners.input();
    soltar();
    await voo;
    assert.equal(t.el('lote-cnj-confirmar').hidden, true);
});

test('Confirmar envia o texto, o cliente e a frequência CONFERIDOS e o preço mostrado', async () => {
    const t = tela({ respostas: { '/app/processos/lote-cnj': { ok: true, gaveta_id: 1, gaveta_url: '/x', processo_ids: [], cobrado: 0.6, falhas: [], pausados_saldo: 0 } } });
    t.w.iniciarLoteCnj();
    t.el('lote-cnj-texto').value = `${A}\n${B}`;
    t.el('lote-cnj-cliente').value = '7';
    t.el('lote-cnj-periodo').value = '3';
    await t.el('lote-cnj-conferir').listeners.click();
    t.el('lote-cnj-texto').value = 'outra coisa';   // mudança sem evento
    t.el('lote-cnj-cliente').value = '9';
    const voo = t.el('lote-cnj-confirmar').listeners.click();
    assert.equal(t.el('lote-cnj-confirmar').textContent, 'Ativando…');
    assert.equal(t.el('lote-cnj-confirmar').disabled, true);
    await voo;
    const corpo = t.corpo(1);
    assert.equal(corpo.texto, `${A}\n${B}`);
    assert.equal(corpo.cliente_id, 7);
    assert.equal(corpo.periodo, 3);
    assert.equal(corpo.preco_confirmado, 0.6);
});

test('409 reconfere sozinho e avisa que o preço mudou', async () => {
    const t = tela({ fetchProprio: async (url) => {
        if (url === '/app/processos/lote-cnj') return { ok: false, status: 409, json: async () => ({ ok: false, codigo: 'preco_mudou' }) };
        return { ok: true, status: 200, json: async () => ({ ...CONFERIDO, custo_agora: 0.9 }) };
    } });
    t.w.iniciarLoteCnj();
    t.el('lote-cnj-texto').value = `${A}\n${B}`;
    await t.el('lote-cnj-conferir').listeners.click();
    await t.el('lote-cnj-confirmar').listeners.click();
    assert.equal(t.chamadas.length, 3);
    assert.equal(t.el('lote-cnj-aviso').textContent, 'O preço mudou. Confira o valor atualizado.');
    assert.match(t.el('lote-cnj-confirmar').textContent, /R\$ 0,90/);
});

test('erro de rede no confirmar não promete que nada foi cobrado', async () => {
    const t = tela({ fetchProprio: async (url) => {
        if (url === '/app/processos/lote-cnj') throw new Error('rede');
        return { ok: true, status: 200, json: async () => CONFERIDO };
    } });
    t.w.iniciarLoteCnj();
    t.el('lote-cnj-texto').value = A;
    await t.el('lote-cnj-conferir').listeners.click();
    await t.el('lote-cnj-confirmar').listeners.click();
    assert.match(t.el('lote-cnj-aviso').textContent, /parte da lista pode ter sido criada/);
    assert.doesNotMatch(t.el('lote-cnj-aviso').textContent, /Nada foi cobrado/);
});

test('texto só com lixo vai ao servidor (ele mostra os inválidos); vazio não', async () => {
    const t = tela();
    t.w.iniciarLoteCnj();
    t.el('lote-cnj-texto').value = '   ';
    await t.el('lote-cnj-conferir').listeners.click();
    assert.equal(t.chamadas.length, 0);
    t.el('lote-cnj-texto').value = '123-abc';
    await t.el('lote-cnj-conferir').listeners.click();
    assert.equal(t.chamadas.length, 1);
});

test('acervo: preço por linha, título sem "sem cobrança" quando algum item é cobrado, N = buscar + religar', async () => {
    const itens = [
        { numero: '1', numero_formatado: A, grupo: 'buscar', preco: 0.6 },
        { numero: '2', numero_formatado: B, grupo: 'religar', preco: 0.6 },
        { numero: '3', numero_formatado: 'C', grupo: 'monitorado', preco: 0 },
    ];
    const t = tela({ respostas: { '/app/processos/lote-cnj/conferir': { ...CONFERIDO, itens, contagem: { buscar: 1, no_acervo: 2, nao_atendido: 0, invalido: 0 }, custo_agora: 1.2 } } });
    t.w.iniciarLoteCnj();
    t.el('lote-cnj-texto').value = A;
    await t.el('lote-cnj-conferir').listeners.click();
    assert.match(t.el('lote-cnj-confirmar').textContent, /^Buscar e monitorar 2 processos · R\$ 1,20$/);
    const textos = JSON.stringify(t.el('lote-cnj-resumo'), (k, v) => (k === 'listeners' || k === 'classList' || k === '__aberto' ? undefined : v));
    assert.doesNotMatch(textos, /sem cobrança/);
    assert.match(textos, /R\$ 0,60/);
});

test('número em `falhas` conta como terminal: o poll acaba e "Abrir a gaveta" aparece', async () => {
    const t = tela({ fetchProprio: async (url) => {
        if (url.startsWith('/app/processos/status')) {
            return { ok: true, status: 200, json: async () => ({ processos: [{ id: 5, numero_formatado: A, progresso: { estado: 'andamento', etapa_label: 'Consultando' } }] }) };
        }
        if (url === '/app/processos/lote-cnj') {
            return { ok: true, status: 200, json: async () => ({ ok: true, gaveta_id: 1, gaveta_url: '/x', processo_ids: [5], cobrado: 0, falhas: [{ numero: '10007440420268260022', erro: 'sem saldo' }], pausados_saldo: 0 }) };
        }
        return { ok: true, status: 200, json: async () => CONFERIDO };
    } });
    t.w.iniciarLoteCnj();
    t.el('lote-cnj-texto').value = A;
    await t.el('lote-cnj-conferir').listeners.click();
    await t.el('lote-cnj-confirmar').listeners.click();
    for (let i = 0; i < 5; i++) await new Promise((r) => setImmediate(r));
    assert.equal(t.el('lote-cnj-abrir-gaveta').hidden, false);
});

/** Procura na árvore do elemento falso um nó que satisfaça `fn`. */
function acharNo(el, fn) {
    if (!el) return null;
    if (fn(el)) return el;
    for (const c of el.children || []) { const r = acharNo(c, fn); if (r) return r; }
    return null;
}
const esperarMicrotarefas = async () => { for (let i = 0; i < 6; i++) await new Promise((r) => setImmediate(r)); };

test('422 de validação do Laravel mostra a primeira mensagem de `errors`, não "Tente de novo"', async () => {
    const t = tela({ fetchProprio: async (url) => {
        if (url === '/app/processos/lote-cnj/conferir') {
            return { ok: false, status: 422, json: async () => ({ message: 'The texto field must not be greater than 20000 characters.', errors: { texto: ['O texto pode ter no máximo 20000 caracteres.'] } }) };
        }
        return { ok: true, status: 200, json: async () => CONFERIDO };
    } });
    t.w.iniciarLoteCnj();
    t.el('lote-cnj-texto').value = A;
    await t.el('lote-cnj-conferir').listeners.click();
    assert.equal(t.el('lote-cnj-aviso').textContent, 'O texto pode ter no máximo 20000 caracteres.');

    const c = tela({ fetchProprio: async (url) => {
        if (url === '/app/processos/lote-cnj') {
            return { ok: false, status: 422, json: async () => ({ message: 'x', errors: { gaveta_nome: ['O nome da gaveta pode ter no máximo 120 caracteres.'] } }) };
        }
        return { ok: true, status: 200, json: async () => CONFERIDO };
    } });
    c.w.iniciarLoteCnj();
    c.el('lote-cnj-texto').value = A;
    await c.el('lote-cnj-conferir').listeners.click();
    await c.el('lote-cnj-confirmar').listeners.click();
    assert.equal(c.el('lote-cnj-aviso').textContent, 'O nome da gaveta pode ter no máximo 120 caracteres. Nada foi cobrado.');
});

test('"Recarregar saldo" só quando falta saldo da conta e quem vê é o dono', async () => {
    const caso = async (motivo, podeRecarregar) => {
        const mensagem = motivo === 'cota' ? 'Seu limite de gasto nesta conta acabou (restam R$ 0,00). Peça ao responsável para liberar mais.' : 'O saldo da conta não cobre este total.';
        const t = tela({ respostas: { '/app/processos/lote-cnj/conferir': { ...CONFERIDO, saldo_suficiente: false, saldo_motivo: motivo, saldo_mensagem: mensagem } } });
        t.el('lote-cnj-custo').dataset.podeRecarregar = podeRecarregar;
        t.w.iniciarLoteCnj();
        t.el('lote-cnj-texto').value = A;
        await t.el('lote-cnj-conferir').listeners.click();
        const custo = t.el('lote-cnj-custo');
        return {
            link: acharNo(custo, (n) => n.href === '/app/saldo'),
            texto: acharNo(custo, (n) => typeof n.textContent === 'string' && n.textContent.includes(mensagem)),
            desabilitado: t.el('lote-cnj-confirmar').disabled,
        };
    };

    const dono = await caso('saldo', '1');
    assert.ok(dono.link, 'dono sem saldo vê o link');
    assert.ok(dono.texto);
    assert.equal(dono.desabilitado, true);

    const membro = await caso('saldo', '0');
    assert.equal(membro.link, null, 'membro não recebe link que não pode usar');
    assert.ok(membro.texto);

    const cota = await caso('cota', '1');
    assert.equal(cota.link, null, 'cota do membro não se resolve recarregando');
    assert.ok(cota.texto, 'mostra o motivo da cota');
});

test('fechar com o Confirmar em voo não para nada: reabrir mostra o andamento e o poll segue', async () => {
    let soltar;
    let status = 0;
    const t = tela({ fetchProprio: (url) => {
        if (url === '/app/processos/lote-cnj') {
            return new Promise((r) => { soltar = () => r({ ok: true, status: 200, json: async () => ({ ok: true, gaveta_id: 1, gaveta_url: '/x', processo_ids: [5], cobrado: 0.6, falhas: [], pausados_saldo: 0 }) }); });
        }
        if (url.startsWith('/app/processos/status')) {
            status++;
            return Promise.resolve({ ok: true, status: 200, json: async () => ({ processos: [{ id: 5, numero_formatado: A, progresso: { estado: 'andamento', etapa_label: 'Consultando' } }] }) });
        }
        return Promise.resolve({ ok: true, status: 200, json: async () => CONFERIDO });
    } });
    t.w.iniciarLoteCnj();
    t.el('lote-cnj-texto').value = `${A}\n${B}`;
    await t.el('lote-cnj-conferir').listeners.click();
    const voo = t.el('lote-cnj-confirmar').listeners.click();

    t.el('btn-fechar-lote-cnj').listeners.click();
    soltar();
    await voo;
    await esperarMicrotarefas();
    assert.equal(status, 1, 'o poll começou com o drawer fechado');

    // Reabrir pelo botão do acervo não apaga nada.
    t.w.LoteCnj.abrir('');
    assert.deepEqual(t.aberturas.at(-1), ['modal-lote-cnj', true]);
    assert.equal(t.el('lote-cnj-texto').value, `${A}\n${B}`);
    assert.ok(t.el('lote-cnj-progresso').children.length > 0, 'o andamento continua na tela');

    // Fechar de novo e deixar o tempo passar: o poll segue batendo.
    t.el('btn-fechar-lote-cnj').listeners.click();
    t.timers.splice(0).forEach((fn) => fn());
    await esperarMicrotarefas();
    assert.equal(status, 2, 'fechar o drawer não parou o poll');
});

test('com a lista ativada, "Conferir lista" vira "Colar outra lista" e só ele recomeça', async () => {
    const t = tela({ respostas: { '/app/processos/lote-cnj': { ok: true, gaveta_id: 1, gaveta_url: '/x', processo_ids: [], cobrado: 0.6, falhas: [], pausados_saldo: 0 } } });
    t.w.iniciarLoteCnj();
    t.el('lote-cnj-texto').value = A;
    await t.el('lote-cnj-conferir').listeners.click();
    await t.el('lote-cnj-confirmar').listeners.click();
    await esperarMicrotarefas();

    const conferir = t.el('lote-cnj-conferir');
    assert.equal(conferir.textContent, 'Colar outra lista');
    assert.equal(conferir.disabled, false);
    assert.equal(t.el('lote-cnj-abrir-gaveta').hidden, false);

    t.el('btn-fechar-lote-cnj').listeners.click();
    t.w.LoteCnj.abrir('');
    assert.equal(t.el('lote-cnj-texto').value, A, 'reabrir mostra o fim da lista, sem apagar');
    assert.equal(t.el('lote-cnj-abrir-gaveta').hidden, false);

    await conferir.listeners.click();
    assert.equal(t.el('lote-cnj-texto').value, '');
    assert.equal(t.el('lote-cnj-texto').disabled, false);
    assert.equal(conferir.textContent, 'Conferir lista');
    assert.equal(t.el('lote-cnj-abrir-gaveta').hidden, true);
});
