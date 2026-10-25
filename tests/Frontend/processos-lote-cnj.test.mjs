import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { test } from 'node:test';
import vm from 'node:vm';

// Drawer "Colar vários números". Quem decide o que é número válido é o servidor; o JS só conta
// ao vivo e guarda o estado "conferido" para não deixar confirmar uma lista que mudou.
const codigo = readFileSync(new URL('../../public/js/processos-lote-cnj.js', import.meta.url), 'utf8');

const IDS = ['modal-lote-cnj', 'lote-cnj-texto', 'lote-cnj-contagem', 'lote-cnj-gaveta', 'lote-cnj-cliente',
    'lote-cnj-periodo', 'lote-cnj-resumo', 'lote-cnj-custo', 'lote-cnj-conferir',
    'lote-cnj-confirmar', 'lote-cnj-aviso', 'btn-lote-cnj', 'link-lote-cnj',
    'btn-fechar-lote-cnj', 'lote-cnj-linhas', 'lote-cnj-editar', 'lote-cnj-dados', 'lote-cnj-rascunho',
    'lote-cnj-rascunho-info', 'lote-cnj-rascunho-continuar', 'lote-cnj-rascunho-descartar', 'lote-cnj-opcoes',
    'lote-cnj-opcoes-resumo', 'lote-cnj-alterar', 'lote-cnj-resumo-gaveta', 'lote-cnj-resumo-cliente',
    'lote-cnj-resumo-periodo', 'lote-cnj-gavetas', 'lote-cnj-gaveta-dica', 'lote-cnj-prazo'];

const CONFERIDO = { ok: true, itens: [], contagem: { buscar: 1, no_acervo: 0, nao_atendido: 0, invalido: 0 }, custo_agora: 0.6, custo_mensal_estimado: 18, saldo_suficiente: true };

// `tardio`: o script carrega ANTES do markup do modal (é o que acontece na primeira carga, porque
// o <script> mora no cabeçalho e `_modais` vem depois); `montar()` insere o markup depois.
function tela({ respostas = {}, tardio = false, fetchProprio = null, armazenamento = null, dados = {} } = {}) {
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
        Object.assign(els.get('lote-cnj-dados').dataset, dados);
    }
    if (!tardio) montar();
    const ctx = {
        window: {
            _cleanupFunctions: {},
            localStorage: armazenamento,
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
    const t = { w: ctx.window, el: (id) => els.get(id), chamadas, aberturas, montar, timers, doc: ctx.document };
    // Roda os timers pendentes (pausa da digitação, gravação do rascunho).
    t.correrTimers = () => { while (timers.length) timers.shift()(); };
    t.docClick = (id) => (docListeners.click || []).forEach((fn) => fn({
        target: { closest: (sel) => (sel.split(',').map((x) => x.trim().slice(1)).includes(id) ? els.get(id) : null) },
    }));
    t.docTecla = (key) => (docListeners.keydown || []).forEach((fn) => fn({ key }));
    t.docEvento = (tipo) => (docListeners[tipo] || []).forEach((fn) => fn({}));
    t.corpo = (n) => JSON.parse(chamadas[n][1].body);
    return t;
}

const A = '1000744-04.2026.8.26.0022', B = '5001234-56.2025.4.03.6100';

test('contar: formatado, cru e repetido valem 2', () => {
    const { w } = tela();
    assert.equal(w.LoteCnj.contar(`${A}\n10007440420268260022\n${B}, ${A}`), 2);
    assert.equal(w.LoteCnj.contar('nada aqui'), 0);
});

test('Confirmar fica desabilitado até conferir e volta a desabilitar ao editar o texto', async () => {
    const t = tela();
    t.w.iniciarLoteCnj();
    t.el('lote-cnj-texto').value = `${A}\n${B}`;
    t.el('lote-cnj-texto').listeners.input({ inputType: 'insertText' });
    assert.equal(t.el('lote-cnj-confirmar').disabled, true);

    await t.el('lote-cnj-conferir').listeners.click();
    assert.equal(t.el('lote-cnj-confirmar').disabled, false);
    assert.equal(t.chamadas[0][0], '/app/processos/lote-cnj/conferir');

    t.el('lote-cnj-texto').value += '\n3000000-00.2024.8.13.0024';
    t.el('lote-cnj-texto').listeners.input({ inputType: 'insertText' });
    assert.equal(t.el('lote-cnj-confirmar').disabled, true);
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
    assert.equal(t.el('lote-cnj-texto').disabled, false, 'conferir não trava quem está digitando');
    t.el('lote-cnj-texto').value = A;
    t.el('lote-cnj-texto').listeners.input({ inputType: 'insertText' });
    soltar();
    await voo;
    assert.equal(t.el('lote-cnj-confirmar').disabled, true);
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
    assert.match(textoDe(t.el('lote-cnj-confirmar')), /R\$ 0,90/);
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

test('acervo: religado volta a ser monitorado, já monitorado entra sem custo, N = buscar + religar', async () => {
    const itens = [
        { numero: '1', numero_formatado: A, grupo: 'buscar', tribunal: 'TJSP', preco: 0.6 },
        { numero: '2', numero_formatado: B, grupo: 'religar', tribunal: 'TRF3', preco: 0.6 },
        { numero: '3', numero_formatado: 'C', grupo: 'monitorado', preco: 0 },
    ];
    const t = tela({ respostas: { '/app/processos/lote-cnj/conferir': { ...CONFERIDO, itens, contagem: { buscar: 1, no_acervo: 2, nao_atendido: 0, invalido: 0 }, custo_agora: 1.2 } } });
    t.w.iniciarLoteCnj();
    t.el('lote-cnj-texto').value = A;
    await t.el('lote-cnj-conferir').listeners.click();
    assert.equal(textoDe(t.el('lote-cnj-confirmar')), 'Buscar e monitorar 2 processos R$ 1,20');
    const linhas = textoDe(t.el('lote-cnj-linhas'));
    assert.match(linhas, /Volta a ser monitorado/);
    assert.match(linhas, /Já monitorado · sem custo/);
    assert.match(linhas, /TRF3/, 'o tribunal aparece também em quem já está no acervo');
    const custo = textoDe(t.el('lote-cnj-custo'));
    assert.match(custo, /2 processos\s+\(1 novo \+ 1 volta a ser monitorado\)/);
    assert.match(custo, /1 já monitorado entra sem custo/);
});

/** Texto visível do elemento falso: o dos filhos quando há filhos (o falso não recalcula textContent). */
function textoDe(el) {
    if (!el) return '';
    if (el.children && el.children.length) return el.children.map(textoDe).filter(Boolean).join(' ');
    return String(el.textContent || '');
}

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
        const mensagem = motivo === 'cota' ? 'Seu limite de gasto nesta conta acabou (restam R$ 0,00). Peça ao responsável para liberar mais.' : 'Faltam R$ 0,50';
        const extra = motivo === 'saldo' ? { saldo_falta: 0.5, saldo_atual: 0.1, recarga_minima: 100 } : {};
        const t = tela({ respostas: { '/app/processos/lote-cnj/conferir': { ...CONFERIDO, saldo_suficiente: false, saldo_motivo: motivo, saldo_mensagem: motivo === 'cota' ? mensagem : 'O saldo da conta não cobre este total.', ...extra } } });
        t.el('lote-cnj-custo').dataset.podeRecarregar = podeRecarregar;
        t.w.iniciarLoteCnj();
        t.el('lote-cnj-texto').value = A;
        await t.el('lote-cnj-conferir').listeners.click();
        const custo = t.el('lote-cnj-custo');
        return {
            link: acharNo(custo, (n) => n.href === '/app/saldo'),
            texto: acharNo(custo, (n) => typeof n.textContent === 'string' && n.textContent.includes(mensagem)),
            peca: acharNo(custo, (n) => typeof n.textContent === 'string' && n.textContent.includes('Peça ao responsável')),
            minima: acharNo(custo, (n) => typeof n.textContent === 'string' && n.textContent.includes('a recarga mínima é R$ 100,00')),
            desabilitado: t.el('lote-cnj-confirmar').disabled,
        };
    };

    const dono = await caso('saldo', '1');
    assert.ok(dono.link, 'dono sem saldo vê o link');
    assert.ok(dono.texto, 'diz quanto falta');
    assert.ok(dono.minima, 'avisa a recarga mínima quando ela passa do que falta');
    assert.equal(dono.desabilitado, true);

    const membro = await caso('saldo', '0');
    assert.equal(membro.link, null, 'membro não recebe link que não pode usar');
    assert.ok(membro.texto);
    assert.ok(membro.peca, 'membro é mandado ao responsável');

    const cota = await caso('cota', '1');
    assert.equal(cota.link, null, 'cota do membro não se resolve recarregando');
    assert.ok(cota.texto, 'mostra o motivo da cota');
});

// ── Depois de confirmar o drawer não acompanha mais: navega para a tela da colagem (24/10/2026).
// Spec: docs/produtos/monitoramento-processos/colar-varios-cnj-acompanhamento.md
const ATIVADO = { ok: true, gaveta_id: 1, gaveta_url: '/app/processos/acervo?gaveta=1&modo=lista', acompanhamento_url: '/app/processos/listas/9', colagem_id: 9, processo_ids: [5], cobrado: 0.6, falhas: [], pausados_saldo: 0 };

async function confirmarNaTela(t) {
    t.w.iniciarLoteCnj();
    t.el('lote-cnj-texto').value = A;
    await t.el('lote-cnj-conferir').listeners.click();
    return t.el('lote-cnj-confirmar').listeners.click();
}

test('confirmar com acompanhamento_url fecha o drawer e navega para ela', async () => {
    const t = tela({ respostas: { '/app/processos/lote-cnj': ATIVADO } });
    const nav = [];
    t.w.navigateTo = (u) => nav.push(u);
    await confirmarNaTela(t);
    await esperarMicrotarefas();
    assert.deepEqual(nav, ['/app/processos/listas/9']);
    assert.deepEqual(t.aberturas.at(-1), ['modal-lote-cnj', false]);
    assert.equal(t.chamadas.filter(([u]) => u.startsWith('/app/processos/status')).length, 0, 'o drawer não faz mais poll');
    assert.equal(t.el('lote-cnj-texto').value, '', 'o drawer volta vazio');
});

test('sem acompanhamento_url navega para gaveta_url', async () => {
    const t = tela({ respostas: { '/app/processos/lote-cnj': { ...ATIVADO, acompanhamento_url: null, colagem_id: null } } });
    const nav = [];
    t.w.navigateTo = (u) => nav.push(u);
    await confirmarNaTela(t);
    await esperarMicrotarefas();
    assert.deepEqual(nav, ['/app/processos/acervo?gaveta=1&modo=lista']);
});

test('fechar com o Confirmar em voo: a resposta ainda abre o acompanhamento', async () => {
    let soltar;
    const t = tela({ fetchProprio: (url) => (url === '/app/processos/lote-cnj'
        ? new Promise((r) => { soltar = () => r({ ok: true, status: 200, json: async () => ATIVADO }); })
        : Promise.resolve({ ok: true, status: 200, json: async () => CONFERIDO })) });
    const nav = [];
    t.w.navigateTo = (u) => nav.push(u);
    const voo = confirmarNaTela(t);
    await esperarMicrotarefas();
    t.el('btn-fechar-lote-cnj').listeners.click();
    soltar();
    await voo;
    await esperarMicrotarefas();
    assert.deepEqual(nav, ['/app/processos/listas/9']);
});

test('navegou para outra tela antes da resposta: não navega', async () => {
    let soltar;
    const t = tela({ fetchProprio: (url) => (url === '/app/processos/lote-cnj'
        ? new Promise((r) => { soltar = () => r({ ok: true, status: 200, json: async () => ATIVADO }); })
        : Promise.resolve({ ok: true, status: 200, json: async () => CONFERIDO })) });
    const nav = [];
    t.w.navigateTo = (u) => nav.push(u);
    const voo = confirmarNaTela(t);
    await esperarMicrotarefas();
    t.docEvento('spa:navegou');
    soltar();
    await voo;
    await esperarMicrotarefas();
    assert.deepEqual(nav, []);
});

// ── Conferência ao vivo, lista com etiquetas, correção na linha, rascunho e gaveta (24/10/2026).
// Spec: docs/produtos/monitoramento-processos/colar-varios-cnj-conferencia.md
const ERRADO = '1781527-35.2024.8.26.0137';
const conferidoCom = (itens) => ({ ...CONFERIDO, itens, contagem: {
    buscar: itens.filter((i) => i.grupo === 'buscar').length,
    no_acervo: itens.filter((i) => i.grupo === 'religar' || i.grupo === 'monitorado').length,
    nao_atendido: itens.filter((i) => i.grupo === 'nao_atendido').length,
    invalido: itens.filter((i) => i.grupo === 'invalido').length,
} });
const ITENS = [
    { numero: A.replace(/\D/g, ''), numero_formatado: A, grupo: 'buscar', tribunal: 'TJSP', preco: 0.4 },
    { numero: B.replace(/\D/g, ''), numero_formatado: B, grupo: 'nao_atendido', tribunal: 'TRF3', motivo: 'Ainda não monitoramos este tribunal.', preco: 0 },
    { numero: ERRADO, numero_formatado: ERRADO, grupo: 'invalido', motivo: 'x', preco: 0 },
];

test('fatiar e casar: repetido aponta o primeiro, CPF solto não vira linha, item sem pedaço entra no fim', () => {
    const { w } = tela();
    const texto = `• ${A},\n123.456.789-09\n${B}; ${ERRADO}\n${A.replace(/\D/g, '')}`;
    const linhas = w.LoteCnj.montarLinhas(texto, [...ITENS, { numero: '9', numero_formatado: 'sobrou', grupo: 'monitorado' }]);
    assert.deepEqual(JSON.parse(JSON.stringify(linhas.map((l) => [l.pos, l.item.grupo, l.repetidoDe]))), [
        [1, 'buscar', null], [2, 'nao_atendido', null], [3, 'invalido', null], [4, 'buscar', 1], [5, 'monitorado', null],
    ]);
    assert.equal(linhas[0].pedaco, A, 'pontuação das bordas sai, como no servidor');
});

test('colar confere na hora; digitar espera a pausa', async () => {
    const t = tela({ respostas: { '/app/processos/lote-cnj/conferir': conferidoCom(ITENS) } });
    t.w.iniciarLoteCnj();
    t.el('lote-cnj-texto').value = A;
    t.el('lote-cnj-texto').listeners.input({ inputType: 'insertText' });
    assert.equal(t.chamadas.length, 0, 'digitando: nada ainda');
    t.correrTimers();
    assert.equal(t.chamadas.length, 1, 'depois da pausa, confere');

    const c = tela({ respostas: { '/app/processos/lote-cnj/conferir': conferidoCom(ITENS) } });
    c.w.iniciarLoteCnj();
    c.el('lote-cnj-texto').value = `${A}\n${B}\n${ERRADO}`;
    c.el('lote-cnj-texto').listeners.input({ inputType: 'insertFromPaste' });
    assert.equal(c.chamadas.length, 1, 'colou: confere sem esperar');
    await esperarMicrotarefas();
    assert.equal(c.el('lote-cnj-linhas').hidden, false, 'mostra a lista conferida');
    assert.equal(c.el('lote-cnj-texto').hidden, true);
    assert.equal(c.el('lote-cnj-editar').hidden, false);
    // O que precisa de atenção sobe: erro, depois fora da cobertura, depois o resto.
    assert.deepEqual([...c.el('lote-cnj-linhas').children.map((n) => n.dataset.grupo)], ['invalido', 'nao_atendido', 'buscar']);
    assert.match(textoDe(c.el('lote-cnj-linhas')), /TJSP Novo · vamos buscar/);
    assert.match(textoDe(c.el('lote-cnj-linhas')), /Ainda não monitoramos este tribunal\. Fica de fora, sem cobrança\./);

    c.el('lote-cnj-editar').listeners.click();
    assert.equal(c.el('lote-cnj-texto').hidden, false, '"Editar a lista" volta ao texto');
});

test('digitando com o foco no campo a face não troca; ao sair do campo, troca', async () => {
    const t = tela({ respostas: { '/app/processos/lote-cnj/conferir': conferidoCom(ITENS) } });
    t.w.iniciarLoteCnj();
    t.doc.activeElement = t.el('lote-cnj-texto');
    t.el('lote-cnj-texto').value = A;
    t.el('lote-cnj-texto').listeners.input({ inputType: 'insertText' });
    t.correrTimers();
    await esperarMicrotarefas();
    assert.equal(t.el('lote-cnj-texto').hidden, false, 'quem digita continua no texto');
    assert.equal(t.el('lote-cnj-confirmar').disabled, false, 'mas o valor já está conferido');
    t.doc.activeElement = null;
    t.el('lote-cnj-texto').listeners.blur();
    assert.equal(t.el('lote-cnj-linhas').hidden, false);
});

/** Botão (filho) de uma linha da lista pelo texto. */
const botaoDaLinha = (t, grupo, rotulo) => acharNo(t.el('lote-cnj-linhas').children
    .find((l) => l.dataset.grupo === grupo), (n) => n.textContent === rotulo && n.listeners && n.listeners.click);

test('Corrigir troca o número no texto e confere de novo; Tirar apaga a linha', async () => {
    const t = tela({ respostas: { '/app/processos/lote-cnj/conferir': conferidoCom(ITENS) } });
    t.w.iniciarLoteCnj();
    t.el('lote-cnj-texto').value = `${A}\n${B}\n${ERRADO}`;
    await t.el('lote-cnj-conferir').listeners.click();

    botaoDaLinha(t, 'invalido', 'Corrigir').listeners.click();
    const campo = t.el('lote-cnj-linhas').children.find((l) => l.dataset.grupo === 'invalido').children.find((n) => n.value === ERRADO);
    assert.ok(campo, 'a linha virou um campo com o número colado');
    campo.value = '1781527-53.2024.8.26.0137';
    botaoDaLinha(t, 'invalido', 'Conferir').listeners.click();
    assert.equal(t.el('lote-cnj-texto').value, `${A}\n${B}\n1781527-53.2024.8.26.0137`);
    assert.equal(t.corpo(t.chamadas.length - 1).texto, `${A}\n${B}\n1781527-53.2024.8.26.0137`, 'conferiu o texto corrigido');

    await esperarMicrotarefas();
    t.el('lote-cnj-texto').value = `${A}\n  ${ERRADO},\n${B}`;
    await t.el('lote-cnj-conferir').listeners.click();
    botaoDaLinha(t, 'invalido', 'Tirar').listeners.click();
    assert.equal(t.el('lote-cnj-texto').value, `${A}\n${B}`);
});

test('mudar a frequência confere de novo; mudar o cliente só muda o que vai na confirmação', async () => {
    const t = tela({ respostas: { '/app/processos/lote-cnj': ATIVADO } });
    t.w.navigateTo = () => {};
    t.w.iniciarLoteCnj();
    t.el('lote-cnj-texto').value = A;
    await t.el('lote-cnj-conferir').listeners.click();
    t.el('lote-cnj-periodo').value = '7';
    t.el('lote-cnj-periodo').listeners.change();
    assert.equal(t.chamadas.length, 2);
    assert.equal(t.corpo(1).periodo, 7);
    await esperarMicrotarefas();
    t.el('lote-cnj-cliente').value = '5';
    t.el('lote-cnj-cliente').listeners.change();
    assert.equal(t.chamadas.length, 2, 'cliente não reconfere');
    await t.el('lote-cnj-confirmar').listeners.click();
    assert.equal(t.corpo(2).cliente_id, 5);
});

/** localStorage falso, com a chave do rascunho visível ao teste. */
function armazenamentoFalso() {
    const m = new Map();
    return { m, getItem: (k) => (m.has(k) ? m.get(k) : null), setItem: (k, v) => m.set(k, String(v)), removeItem: (k) => m.delete(k) };
}

test('rascunho: a lista colada fica guardada, volta ao abrir e some depois de confirmar', async () => {
    const ls = armazenamentoFalso();
    const t = tela({ armazenamento: ls, dados: { rascunhoChave: '7:7' }, respostas: { '/app/processos/lote-cnj': ATIVADO } });
    t.w.navigateTo = () => {};
    t.w.LoteCnj.abrir('');
    t.el('lote-cnj-texto').value = `${A}\n${B}`;
    t.el('lote-cnj-texto').listeners.input({ inputType: 'insertText' });
    t.correrTimers();
    await esperarMicrotarefas();
    assert.equal(JSON.parse(ls.getItem('oficialdata:lote-cnj:7:7')).texto, `${A}\n${B}`);

    t.el('btn-fechar-lote-cnj').listeners.click();
    t.w.LoteCnj.abrir('');
    assert.equal(t.el('lote-cnj-rascunho').hidden, false, 'abrir vazio oferece a lista guardada');
    assert.match(t.el('lote-cnj-rascunho-info').textContent, /^2 números · colada hoje às \d\d:\d\d$/);

    t.el('btn-fechar-lote-cnj').listeners.click();
    assert.ok(ls.getItem('oficialdata:lote-cnj:7:7'), 'fechar sem mexer não apaga o rascunho');

    t.w.LoteCnj.abrir('');
    await t.el('lote-cnj-rascunho-continuar').listeners.click();
    assert.equal(t.el('lote-cnj-texto').value, `${A}\n${B}`);
    assert.equal(t.chamadas.at(-1)[0], '/app/processos/lote-cnj/conferir', 'continuar já confere');

    await t.el('lote-cnj-confirmar').listeners.click();
    await esperarMicrotarefas();
    assert.equal(ls.getItem('oficialdata:lote-cnj:7:7'), null, 'confirmou: rascunho apagado');
});

test('rascunho: Descartar apaga; sem storage o drawer funciona igual', async () => {
    const ls = armazenamentoFalso();
    ls.setItem('oficialdata:lote-cnj:7:7', JSON.stringify({ texto: A, em: Date.now() }));
    const t = tela({ armazenamento: ls, dados: { rascunhoChave: '7:7' } });
    t.w.LoteCnj.abrir('');
    t.el('lote-cnj-rascunho-descartar').listeners.click();
    assert.equal(ls.getItem('oficialdata:lote-cnj:7:7'), null);
    assert.equal(t.el('lote-cnj-rascunho').hidden, true);

    const quebrado = { getItem() { throw new Error('bloqueado'); }, setItem() { throw new Error('bloqueado'); }, removeItem() { throw new Error('bloqueado'); } };
    const s = tela({ armazenamento: quebrado, dados: { rascunhoChave: '7:7' } });
    s.w.LoteCnj.abrir('');
    s.el('lote-cnj-texto').value = A;
    s.el('lote-cnj-texto').listeners.input({ inputType: 'insertFromPaste' });
    s.correrTimers();
    assert.equal(s.chamadas.length, 1);
});

test('gaveta: diz se o nome é novo ou se a lista entra numa existente (casamento exato)', () => {
    const t = tela({ dados: { gavetas: JSON.stringify([{ id: 1, nome: 'Carteira Aurora', processos: 2 }]) } });
    t.w.LoteCnj.abrir('');
    t.el('lote-cnj-gaveta').value = 'Carteira Aurora';
    t.el('lote-cnj-gaveta').listeners.input();
    assert.equal(t.el('lote-cnj-gaveta-dica').textContent, 'Já existe, com 2 processos: os desta lista entram junto.');
    assert.equal(t.el('lote-cnj-gavetas').hidden, false, 'a busca mostra a gaveta');
    t.el('lote-cnj-gaveta').value = 'carteira aurora';
    t.el('lote-cnj-gaveta').listeners.input();
    assert.equal(t.el('lote-cnj-gaveta-dica').textContent, 'Gaveta nova.', 'maiúsculas diferentes criam outra gaveta no servidor');
    t.el('lote-cnj-gavetas').children[0].listeners.click();
    assert.equal(t.el('lote-cnj-gaveta').value, 'Carteira Aurora', 'escolher na lista usa o nome exato');
    assert.equal(t.el('lote-cnj-gavetas').hidden, true);
});

test('abrir já com texto (colagem no campo de busca) confere sozinho', () => {
    const t = tela();
    t.w.LoteCnj.abrir(`${A}\n${B}`);
    assert.equal(t.chamadas.length, 1);
    assert.equal(t.corpo(0).texto, `${A}\n${B}`);
});

// Retorno do Felipe em 24/10/2026: "religa" não se entendia e os tribunais não apareciam (12 números
// do TRF1/TRF4/TJBA já no acervo saíram todos "No acervo · religa · sem custo", sem tribunal).
const RELIGADOS = [
    { numero: '10091559520174013800', numero_formatado: '1009155-95.2017.4.01.3800', grupo: 'religar', tribunal: 'TRF1', preco: 0, le_agora: false },
    { numero: '10185470320234010000', numero_formatado: '1018547-03.2023.4.01.0000', grupo: 'religar', tribunal: 'TRF1', preco: 0, le_agora: false },
    { numero: '50574561520174047100', numero_formatado: '5057456-15.2017.4.04.7100', grupo: 'religar', tribunal: 'TRF4', preco: 0, le_agora: false },
    { numero: '80005063020258050103', numero_formatado: '8000506-30.2025.8.05.0103', grupo: 'religar', tribunal: 'TJBA', preco: 0, le_agora: false },
    { numero: '80022122420208050103', numero_formatado: '8002212-24.2020.8.05.0103', grupo: 'religar', tribunal: 'TJBA', preco: 0, le_agora: false },
    { numero: '80022572820208050103', numero_formatado: '8002257-28.2020.8.05.0103', grupo: 'religar', tribunal: 'TJBA', preco: 0, le_agora: false },
];

test('toda linha mostra o tribunal e o resumo conta por tribunal; já no acervo com histórico só "volta a monitorar"', async () => {
    const texto = RELIGADOS.map((i) => i.numero_formatado).join('\n');
    const t = tela({ respostas: { '/app/processos/lote-cnj/conferir': { ...conferidoCom(RELIGADOS), custo_agora: 0 } } });
    t.w.iniciarLoteCnj();
    t.el('lote-cnj-texto').value = texto;
    t.el('lote-cnj-texto').listeners.input({ inputType: 'insertFromPaste' });
    await esperarMicrotarefas();
    const linhas = t.el('lote-cnj-linhas').children;
    assert.deepEqual([...linhas.map((l) => textoDe(acharNo(l, (n) => n.className === 'lc-trib')))], ['TRF1', 'TRF1', 'TRF4', 'TJBA', 'TJBA', 'TJBA']);
    assert.match(textoDe(linhas[0]), /TRF1 Volta a ser monitorado/);
    assert.doesNotMatch(textoDe(t.el('lote-cnj-linhas')), /religa/);
    assert.match(textoDe(t.el('lote-cnj-resumo')), /^Tribunais: TJBA 3 TRF1 2 TRF4 1 /);
    assert.equal(textoDe(t.el('lote-cnj-confirmar')), 'Voltar a monitorar 6 processos R$ 0,00', 'nada é buscado agora: não promete busca');
    assert.equal(t.el('lote-cnj-prazo').hidden, true, 'sem leitura agora, sem aviso de demora');
});

test('resumo por tribunal marca o que está fora da cobertura e ignora repetido e número com erro', async () => {
    const t = tela({ respostas: { '/app/processos/lote-cnj/conferir': conferidoCom(ITENS) } });
    t.w.iniciarLoteCnj();
    t.el('lote-cnj-texto').value = `${A}\n${B}\n${ERRADO}\n${A}`;
    await t.el('lote-cnj-conferir').listeners.click();
    assert.match(textoDe(t.el('lote-cnj-resumo')), /^Tribunais: TJSP 1 TRF3 1 · fora /);
    const comErro = t.el('lote-cnj-linhas').children.find((l) => l.dataset.grupo === 'invalido');
    assert.equal(textoDe(acharNo(comErro, (n) => n.className === 'lc-trib')), '—');
    assert.equal(textoDe(t.el('lote-cnj-confirmar')), 'Buscar e monitorar 1 processo R$ 0,60');
});

test('logos dos tribunais: placa ao lado da sigla na linha e no resumo; sem logo, só a sigla', async () => {
    const logos = { TRF1: { logo: '/images/orgaos/justica-federal.svg', fundo: '#ffffff', simbolo_largura: null },
        TJBA: { logo: '/images/orgaos/tjba.png', fundo: '#ffffff', simbolo_largura: null },
        TJPR: { logo: '/images/orgaos/tjpr.png', fundo: '#193a60', simbolo_largura: 20 } };
    const t = tela({ dados: { logos: JSON.stringify(logos) }, respostas: { '/app/processos/lote-cnj/conferir': { ...conferidoCom(RELIGADOS), custo_agora: 0 } } });
    t.w.iniciarLoteCnj();
    t.el('lote-cnj-texto').value = RELIGADOS.map((i) => i.numero_formatado).join('\n');
    await t.el('lote-cnj-conferir').listeners.click();
    const img = (raiz) => acharNo(raiz, (n) => n.src);
    const linhas = t.el('lote-cnj-linhas').children;
    assert.equal(img(linhas[0]).src, '/images/orgaos/justica-federal.svg');
    assert.equal(img(linhas[0]).alt, '', 'decorativa: a sigla vem escrita ao lado');
    assert.equal(img(linhas[3]).src, '/images/orgaos/tjba.png');
    assert.equal(img(linhas[2]), null, 'TRF4 sem logo no mapa: só a sigla');
    assert.equal(img(t.el('lote-cnj-resumo')).src, '/images/orgaos/tjba.png', 'o resumo começa pelo tribunal com mais processos');
});
