import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { test } from 'node:test';
import vm from 'node:vm';

// Tela do acompanhamento de uma colagem (/app/processos/listas/{id}). O servidor classifica tudo;
// o JS só pinta o retrato, consulta o status enquanto anda e para quando conclui.
// Spec: docs/produtos/monitoramento-processos/colar-varios-cnj-acompanhamento.md
const codigo = readFileSync(new URL('../../public/js/processos-colagem.js', import.meta.url), 'utf8');

function retrato(estado = 'andamento', extra = {}) {
    return {
        id: 7, estado, confirmada_em: '2026-10-24T17:32:00+00:00',
        encerrada_em: estado === 'concluida' ? '2026-10-24T17:39:13+00:00' : null,
        restam_segundos: null,
        pasta: { id: 3, nome: 'Carteira out/26', url: '/app/processos/acervo?pasta=3&modo=lista', processos: 2 },
        contagem: { acompanhados: 2, concluidos: estado === 'concluida' ? 2 : 1, prontos: estado === 'concluida' ? 2 : 1,
            em_busca: estado === 'concluida' ? 0 : 1, na_fila: 0, atencao: 0, fora: 0, ja_no_acervo: 0 },
        movimentacoes: 3, cobrado: 2.4, devolvido: 0,
        tribunais: [{ sigla: 'TJSP', nome: 'São Paulo', total: 2, prontos: 1, atencao: 0, estado: 'consultando', resumo: '1 de 2 · consultando' }],
        itens: [], eventos: [],
        ...extra,
    };
}

// DOM falso mínimo: todo seletor devolve sempre o MESMO elemento (criado na primeira consulta).
function tela(snapshot, { respostas = [] } = {}) {
    const timers = new Map();
    let proximo = 1;
    const chamadas = [];
    function el(nome) {
        const filhos = [];
        const classes = new Set();
        const memo = new Map();
        const e = {
            nome, hidden: false, textContent: '', dataset: {}, style: {}, attrs: {}, isConnected: true,
            offsetWidth: 0, offsetHeight: 0, children: filhos, firstElementChild: null,
            classList: {
                add: (...c) => c.forEach((x) => classes.add(x)), remove: (...c) => c.forEach((x) => classes.delete(x)),
                toggle: (c, f) => { const on = f === undefined ? !classes.has(c) : f; on ? classes.add(c) : classes.delete(c); return on; },
                contains: (c) => classes.has(c),
            },
            __classes: classes,
            setAttribute(k, v) { this.attrs[k] = String(v); }, getAttribute(k) { return this.attrs[k] ?? null; },
            removeAttribute(k) { delete this.attrs[k]; },
            appendChild(c) { filhos.push(c); return c; }, insertBefore(c) { filhos.push(c); return c; },
            replaceChildren(...c) { filhos.length = 0; filhos.push(...c); }, remove() {},
            addEventListener() {}, removeEventListener() {},
            querySelector(sel) { if (!memo.has(sel)) memo.set(sel, el(sel)); return memo.get(sel); },
            querySelectorAll() { return []; },
            getBoundingClientRect: () => ({ left: 0, top: 0, width: 0, height: 0, right: 0, bottom: 0 }),
            closest: () => null,
        };
        return e;
    }
    const root = el('#colagem-root');
    root.dataset = { statusUrl: '/app/processos/listas/7/status', estado: snapshot.estado };
    const json = el('#colagem-snapshot');
    json.textContent = JSON.stringify(snapshot);
    const ctx = {
        window: { _cleanupFunctions: {}, addEventListener() {}, removeEventListener() {}, matchMedia: () => ({ matches: false }) },
        document: {
            readyState: 'complete',
            getElementById: (id) => (id === 'colagem-root' ? root : id === 'colagem-snapshot' ? json : null),
            createElement: (t) => el(t), createElementNS: (_ns, t) => el(t), createTextNode: (t) => ({ textContent: t }),
            addEventListener() {}, removeEventListener() {},
        },
        Intl, Date, JSON, Math, Promise, Number, String, Array, Object,
        setTimeout: (fn) => { const id = proximo++; timers.set(id, fn); return id; },
        clearTimeout: (id) => timers.delete(id),
        setInterval: () => 0, clearInterval: () => {},
        fetch: async (url) => {
            chamadas.push(url);
            const corpo = respostas.shift() || snapshot;
            return { ok: true, status: 200, json: async () => corpo };
        },
    };
    ctx.window.document = ctx.document;
    vm.createContext(ctx);
    vm.runInContext(codigo, ctx);
    return { ctx, root, timers, chamadas, api: ctx.window.ColagemAcompanhamento };
}

async function rodarTimers(t) {
    const fns = [...t.timers.values()];
    t.timers.clear();
    for (const fn of fns) fn();
    await new Promise((r) => setImmediate(r));
    await new Promise((r) => setImmediate(r));
}

test('formatarTempo: MM:SS e H:MM:SS', () => {
    const { api } = tela(retrato());
    assert.equal(api.formatarTempo(0), '00:00');
    assert.equal(api.formatarTempo(65), '01:05');
    assert.equal(api.formatarTempo(3725), '1:02:05');
});

test('restamTexto: só com medida, arredondando os minutos para cima', () => {
    const { api } = tela(retrato());
    assert.equal(api.restamTexto(null), null);
    assert.equal(api.restamTexto(30), 'restam menos de 1 min');
    assert.equal(api.restamTexto(200), 'restam ~4 min');
});

test('filtrar ordena em busca → atenção → prontos → fila e deixa fora quem não foi acompanhado', () => {
    const { api } = tela(retrato());
    const itens = ['prontos', 'na_fila', 'fora', 'atencao', 'em_busca', 'ja_no_acervo', 'prontos'].map((g, i) => ({ grupo: g, numero_formatado: String(i) }));
    assert.deepEqual(api.filtrar(itens, 'todos').map((i) => i.grupo), ['em_busca', 'atencao', 'prontos', 'prontos', 'na_fila']);
    assert.deepEqual(api.filtrar(itens, 'prontos').map((i) => i.numero_formatado), ['0', '6']);
});

test('paginaDeTribunais: seis por página', () => {
    const { api } = tela(retrato());
    const oito = Array.from({ length: 8 }, (_, i) => ({ sigla: 'T' + i }));
    const p0 = api.paginaDeTribunais(oito, 0);
    const p1 = api.paginaDeTribunais(oito, 1);
    assert.equal(p0.visiveis.length, 6);
    assert.equal(p0.paginas, 2);
    assert.equal(p0.total, 8);
    assert.deepEqual(p1.visiveis.map((t) => t.sigla), ['T6', 'T7']);
    assert.equal(api.paginaDeTribunais(oito, 9).visiveis.length, 2, 'página além do fim cai na última');
});

test('em andamento: iniciar duas vezes deixa UM poll agendado; o cleanup cancela', () => {
    const t = tela(retrato('andamento'));
    t.ctx.window.iniciarColagem();
    t.ctx.window.iniciarColagem();
    assert.equal(t.timers.size, 1);
    t.ctx.window._cleanupFunctions.colagem();
    assert.equal(t.timers.size, 0);
});

test('concluída: sem poll, e o botão da pasta chega com as ondas', () => {
    const t = tela(retrato('concluida'));
    t.ctx.window.iniciarColagem();
    assert.equal(t.timers.size, 0);
    const cta = t.root.querySelector('[data-colagem-cta]');
    const link = t.root.querySelector('.colagem-cta');
    assert.equal(cta.hidden, false);
    assert.ok(link.classList.contains('colagem-cta--chegando'));
    assert.ok(link.classList.contains('colagem-cta--ondas'));
});

test('o poll que traz "concluida" para de consultar e mostra o botão', async () => {
    const t = tela(retrato('andamento'), { respostas: [retrato('concluida')] });
    t.ctx.window.iniciarColagem();
    assert.equal(t.root.querySelector('[data-colagem-cta]').hidden, true);
    await rodarTimers(t);
    assert.deepEqual(t.chamadas, ['/app/processos/listas/7/status']);
    assert.equal(t.timers.size, 0);
    assert.equal(t.root.querySelector('[data-colagem-cta]').hidden, false);
    assert.ok(t.root.querySelector('.colagem-cta').classList.contains('colagem-cta--ondas'));
    assert.equal(t.root.dataset.estado, 'concluida');
});

test('erro de rede no poll tenta de novo no próximo tique, sem desistir', async () => {
    const t = tela(retrato('andamento'));
    t.ctx.fetch = async () => { throw new Error('rede'); };
    t.ctx.window.iniciarColagem();
    await rodarTimers(t);
    assert.equal(t.timers.size, 1);
});

// ── Revisão final (24/10/2026) ───────────────────────────────────────────────────────────────────
test('status 500 em JSON não mata a atualização: tenta de novo no próximo tique', async () => {
    const t = tela(retrato('andamento'));
    t.ctx.fetch = async () => ({ ok: false, status: 500, json: async () => ({ message: 'Server Error' }) });
    t.ctx.window.iniciarColagem();
    await rodarTimers(t);
    assert.equal(t.timers.size, 1);
});

test('concluída com número fora da busca: a frase aponta para "Não entraram"', () => {
    const base = retrato('concluida');
    const t = tela({ ...base, contagem: { ...base.contagem, fora: 2 } });
    assert.equal(t.root.querySelector('[data-colagem-frase]').textContent, 'Os 2 que não entraram estão abaixo do mapa, com o motivo.');
});

test('lista só de já monitorados: título próprio e mapa escondido', () => {
    const base = retrato('concluida');
    const t = tela({ ...base, tribunais: [], contagem: { acompanhados: 0, concluidos: 0, prontos: 0, em_busca: 0, na_fila: 0, atencao: 0, fora: 0, ja_no_acervo: 3 } });
    const titulo = t.root.querySelector('[data-colagem-titulo]').children.map((c) => c.textContent).join('');
    assert.equal(titulo, '3 processos já monitorados entraram na pasta.');
    assert.equal(t.root.querySelector('.rede-map').hidden, true);
});

test('o poll com o mesmo texto não reescreve a região de status (leitor de tela não repete)', async () => {
    const t = tela(retrato('andamento'));
    const status = t.root.querySelector('[data-colagem-status]');
    let escritas = 0;
    let valor = status.textContent;
    Object.defineProperty(status, 'textContent', { get: () => valor, set: (v) => { escritas++; valor = v; } });
    await rodarTimers(t);
    assert.equal(escritas, 0);
});

// ── Pendências (24/10/2026) ──────────────────────────────────────────────────────────────────────
test('linha do tempo: só a hora no dia de hoje; dia e hora em outro dia (dia de São Paulo)', () => {
    const { api } = tela(retrato());
    const agora = new Date('2026-10-24T18:00:00Z'); // 15:00 em São Paulo
    assert.equal(api.horaDoEvento('2026-10-24T17:32:05Z', agora), '14:32:05');
    assert.equal(api.horaDoEvento('2026-10-22T17:32:05Z', agora), '22/10 14:32');
    assert.equal(api.horaDoEvento('2026-10-24T02:10:00Z', agora), '23/10 23:10', 'o dia é o de São Paulo, não o UTC');
});

test('a linha do tempo pinta o dia nos eventos de outro dia', () => {
    const t = tela(retrato('concluida', { eventos: [{ em: '2026-10-22T17:32:05Z', texto: 'Lista confirmada: 2 processos, R$ 2,40' }] }));
    const li = t.root.querySelector('[data-colagem-eventos]').children[0];
    assert.equal(li.children[0].textContent, '22/10 14:32');
});

test('nota do rodapé: em andamento promete a busca; concluída só cita a pasta; pasta excluída some', async () => {
    const t = tela(retrato('andamento'), { respostas: [retrato('concluida')] });
    const nota = t.root.querySelector('[data-colagem-nota]');
    assert.equal(nota.textContent, 'Pode sair desta tela: a busca continua em segundo plano. A lista fica na pasta “Carteira out/26”.');
    await rodarTimers(t);
    assert.equal(nota.textContent, 'A lista fica na pasta “Carteira out/26”.');
    assert.equal(nota.hidden, false);

    const base = retrato('concluida');
    const semPasta = tela({ ...base, pasta: { ...base.pasta, id: null, url: null } });
    assert.equal(semPasta.root.querySelector('[data-colagem-nota]').hidden, true);

    const andandoSemPasta = tela({ ...retrato('andamento'), pasta: { ...base.pasta, id: null, url: null } });
    assert.equal(andandoSemPasta.root.querySelector('[data-colagem-nota]').textContent, 'Pode sair desta tela: a busca continua em segundo plano.');
});

// ── Mais recente primeiro (26/10/2026) ───────────────────────────────────────────────────────────
test('linha pronta diz o último andamento, inclusive a religada; a ordem é a do servidor', () => {
    const item = (numero, extra) => ({ numero_formatado: numero, tribunal: 'TJSP', grupo: 'prontos', etapa: null, motivo: null,
        valor_devolvido: null, classe: 'Procedimento Comum', polos: null, movimentacoes: 3, url: '/app/processos/1', ...extra });
    const t = tela(retrato('concluida', { itens: [
        item('1000001-00.2026.8.26.0100', { ultimo_andamento: 'há 2 dias' }),
        item('1000002-00.2026.8.26.0100', { etapa: 'já tinha histórico · monitoramento religado', ultimo_andamento: 'há 1 mês' }),
        item('1000003-00.2026.8.26.0100', { movimentacoes: 0, ultimo_andamento: null }),
    ] }));
    const detalhes = t.root.querySelector('[data-colagem-lista]').children.map((li) => li.children[1].children[1].textContent);
    assert.deepEqual(detalhes, [
        'Procedimento Comum · 3 movimentações · último andamento há 2 dias',
        'já tinha histórico · monitoramento religado · último andamento há 1 mês',
        'Procedimento Comum · 0 movimentações',
    ]);
});
