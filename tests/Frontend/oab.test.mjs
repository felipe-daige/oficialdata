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
        children: [], appendChild(child) { this.children.push(child); },
        id, dataset, value: '', textContent: '', disabled: false, hidden: false, style: {}, listeners: {},
        classList: {
            add: (c) => classes.add(c), remove: (c) => classes.delete(c), contains: (c) => classes.has(c),
            toggle(c, on = !classes.has(c)) { if (on) classes.add(c); else classes.delete(c); },
        },
        setAttribute(k, v) { attrs[k] = String(v); }, getAttribute: (k) => attrs[k] ?? null, removeAttribute(k) { delete attrs[k]; },
        querySelector() { return null; }, addEventListener(t, fn) { this.listeners[t] = fn; }, focus() {}, setSelectionRange() {},
    };
}

function tela(opcoes = {}) {
    const ids = new Map(), fetches = [], navegacoes = [], paineis = [], timers = [], chamadasCard = [];
    ['oab-nova', 'oab-erro', 'modal-estados-oab', 'titulo-estados-oab', 'contador-estados-oab',
        'btn-salvar-estados-oab', 'btn-sugeridos-estados-oab', 'btn-completos-estados-oab', 'btn-limpar-estados-oab',
        'aviso-historico-oab', 'modal-remover-oab', 'remover-oab-rotulo', 'remover-oab-titular', 'remover-oab-para',
        'remover-oab-opcoes-processos', 'remover-oab-manter-processos', 'remover-oab-parar-processos', 'remover-oab-some', 'remover-oab-fica', 'remover-oab-acompanhados', 'btn-confirmar-remover-oab', 'btn-manter-oab']
        .forEach((i) => ids.set(i, el(i)));
    ids.get('modal-remover-oab').classList.add('hidden');
    const verificar = el('verificar', { numero: '10784887420228260100', processo: '42', feedback: 'oab-consulta-1' });
    ids.set('oab-consulta-1', el('oab-consulta-1'));
    const cards = ['SP', 'MG', 'BA', 'RJ'].map((uf) => el('card-' + uf, { ufCard: uf, nivel: uf === 'BA' ? 'intimacoes' : 'completa' }));
    const contagens = cards.map((c) => el('n-' + c.dataset.ufCard, { processosUf: c.dataset.ufCard }));
    const abrir = el('abrir-7', { estadosOab: '7', rotulo: 'SP 117.177', estados: '["SP"]', sugeridos: '["SP","MG"]', processosPorUf: '{"MG":1}', coberturaOab: opcoes.cobertura || '{"SP":"completa","MG":"completa","BA":"intimacoes","RJ":"completa"}', historico: opcoes.historico || 'carregado' });
    const remover = el('remover-7', { removerOab: '7', rotulo: 'MS 9.223', titular: 'LUCIA ELIZABETE DEVECCHI', processos: '59', publicacoes: '269', acompanhados: opcoes.acompanhados || '0' });
    ids.get('modal-estados-oab').querySelectorAll = (s) => s === '[data-uf-card]' ? cards : s === '[data-processos-uf]' ? contagens : [];
    const ctx = {
        window: { modalPainel(id, on) { paineis.push([id, on]); }, navigateTo(u) { navegacoes.push(u); }, location: { search: opcoes.search || '' } },
        document: {
            createElement: () => el(),
            getElementById: (i) => ids.get(i) || null,
            querySelectorAll: (s) => s === '[data-oab-lista]' ? (opcoes.listas || []) : s === '[data-estados-oab]' ? [abrir] : s === '[data-oab-progresso]' ? (opcoes.progresso || [])
                : s === '[data-remover-oab]' ? [remover] : s === '[data-verificar-processo-oab]' ? [verificar] : [],
            querySelector: () => ({ content: 'tok' }),
        },
        fetch: async (url, opts) => {
            fetches.push([url, opts]);
            if (url.startsWith('/app/oab?')) {
                if (opcoes.falhaPagina) throw new Error('offline');
                return { ok: true, text: async () => '<html>pagina</html>' };
            }
            if (opcoes.falhaConsulta && url.endsWith('/verificar-cobertura')) throw new Error('offline');
            const corpo = url.endsWith('/verificar-cobertura') ? opcoes.cobertura
                : url.endsWith('/consultar') ? (opcoes.consulta || { ok: true, preco: 0.6, processo_id: 42 })
                    : url.endsWith('/progresso') ? (opcoes.respostas || []).shift() : { ok: true, id: 9 };
            return { ok: !(corpo && corpo.ok === false), json: async () => corpo };
        },
        setTimeout: (fn, ms) => { timers.push([fn, ms]); return timers.length; },
        clearTimeout: () => {},
        JSON, Promise,
        DOMParser: class { parseFromString() { return opcoes.doc || { getElementById: () => null }; } },
        history: { state: { spa: 1 }, replaceState(st, t, u) { navegacoes.push(['replace', u, st]); } },
    };
    ctx.window.document = ctx.document;
    ctx.window._cleanupFunctions = {};
    ctx.window.ProgressoCard = { ligar: (id) => ({
        atualizar: (d) => chamadasCard.push(['atualizar', id, d]),
        concluir: (d) => chamadasCard.push(['concluir', id, d]),
        falhar: (d) => chamadasCard.push(['falhar', id, d]),
        desligar: () => chamadasCard.push(['desligar', id]),
    }) };
    // O arquivo já chama `iniciarTelaOab()` ao carregar; chamar de novo aqui ligava DOIS pollers.
    vm.runInNewContext(codigo, ctx);
    const sel = () => cards.filter((c) => c.getAttribute('aria-checked') === 'true').map((c) => c.dataset.ufCard);
    return { verificar, remover, w: ctx.window, ids, cards, contagens, abrir, fetches, sel, navegacoes, paineis, timers, chamadasCard };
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
    assert.equal(m('sp12345678'), 'SP12345678', 'não cortar número inválido para outra inscrição');
    assert.equal(m('GO47081A'), 'GO 47.081A');
    assert.equal(m('47081A/GO'), 'GO 47.081A');
    assert.equal(m('OAB/GO 47.081-S'), 'GO 47.081S');
    assert.equal(m('GO47081X'), 'GO 47.081X', 'letra não homologada deve chegar à validação sem desaparecer');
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

test('remover: o modal mostra a OAB, o titular e os números — nada de confirm() do navegador', () => {
    const t = tela({ acompanhados: '3' });
    t.remover.listeners.click();

    assert.deepEqual(t.paineis.at(-1), ['modal-remover-oab', true]);
    assert.equal(t.ids.get('remover-oab-rotulo').textContent, 'OAB MS 9.223');
    assert.equal(t.ids.get('remover-oab-titular').textContent, 'LUCIA ELIZABETE DEVECCHI');
    assert.match(t.ids.get('remover-oab-some').textContent, /269 publicações/);
    assert.match(t.ids.get('remover-oab-fica').textContent, /59 processos/);
    assert.equal(t.ids.get('remover-oab-acompanhados').hidden, false);
    assert.match(t.ids.get('remover-oab-acompanhados').textContent, /3 /);
});

test('remover: sem processo em acompanhamento completo, a linha de acompanhados some', () => {
    const t = tela();
    t.remover.listeners.click();
    assert.equal(t.ids.get('remover-oab-acompanhados').hidden, true);
});

test('remover: confirmar apaga a OAB certa; manter fecha sem chamar o servidor', async () => {
    const t = tela();
    t.remover.listeners.click();
    t.ids.get('btn-manter-oab').listeners.click();
    assert.equal(t.fetches.length, 0);
    assert.deepEqual(t.paineis.at(-1), ['modal-remover-oab', false]);

    t.remover.listeners.click();
    await t.ids.get('btn-confirmar-remover-oab').listeners.click();
    assert.equal(t.fetches.at(-1)[0], '/app/oab/7');
    assert.equal(t.fetches.at(-1)[1].method, 'DELETE');
});


test('remover: manter processos é o padrão e reabrir limpa a escolha anterior', async () => {
    const t = tela({ acompanhados: '3' });
    t.remover.listeners.click();
    assert.equal(t.ids.get('remover-oab-opcoes-processos').hidden, false);
    assert.equal(t.ids.get('remover-oab-parar-processos').checked, false);
    await t.ids.get('btn-confirmar-remover-oab').listeners.click();
    assert.deepEqual(JSON.parse(t.fetches.at(-1)[1].body), { parar_processos: false });
    t.ids.get('remover-oab-parar-processos').checked = true;
    t.remover.listeners.click();
    assert.equal(t.ids.get('remover-oab-parar-processos').checked, false);
});

test('remover: opção explícita envia parar processos e sem acompanhados ela fica oculta', async () => {
    const t = tela({ acompanhados: '3' });
    t.remover.listeners.click();
    t.ids.get('remover-oab-parar-processos').checked = true;
    await t.ids.get('btn-confirmar-remover-oab').listeners.click();
    assert.deepEqual(JSON.parse(t.fetches.at(-1)[1].body), { parar_processos: true });
    const vazia = tela();
    vazia.remover.listeners.click();
    assert.equal(vazia.ids.get('remover-oab-opcoes-processos').hidden, true);
});


test('tribunal atendido: consulta o processo UMA vez na hora e leva à tela dele', async () => {
    // Decisão do Felipe (2026-09-30): "se o tribunal for atendido já faça a consulta" — consulta única,
    // sem monitoramento recorrente. A cobertura é conferida antes (grátis) e só então consulta.
    const t = tela({ cobertura: { coberto: true, preco_verificacao: 0.6 } });
    await t.verificar.listeners.click();
    await new Promise((r) => setImmediate(r));

    assert.equal(t.fetches[0][0], '/app/processos/verificar-cobertura');
    assert.equal(t.fetches[1][0], '/app/processos/42/consultar');
    assert.equal(t.fetches[1][1].method, 'POST');
    assert.match(t.ids.get('oab-consulta-1').textContent, /0,60/);
    assert.deepEqual(t.navegacoes, ['/app/processos/42']);
});

test('sem saldo: explica, oferece a recarga e não navega', async () => {
    const t = tela({ cobertura: { coberto: true, preco_verificacao: 0.6 }, consulta: { ok: false, erro: 'Saldo insuficiente para consultar este processo.' } });
    await t.verificar.listeners.click();
    await new Promise((r) => setImmediate(r));

    const f = t.ids.get('oab-consulta-1');
    assert.match(f.textContent, /Saldo insuficiente/);
    assert.equal(f.children.at(-1).href, '/app/saldo');
    assert.deepEqual(t.navegacoes, []);
    assert.equal(t.verificar.disabled, false);
});

test('atalho sem cobertura mostra motivo e somente portal HTTPS; erro permite tentar novamente', async () => {
    const t = tela({ cobertura: { coberto: false, motivo: 'Tribunal indisponível', portal_oficial_url: 'https://tribunal.test/' } });
    await t.verificar.listeners.click();
    assert.match(t.ids.get('oab-consulta-1').textContent, /Tribunal indisponível/);
    assert.equal(t.ids.get('oab-consulta-1').children[1].target, '_blank');
    const inseguro = tela({ cobertura: { coberto: false, portal_oficial_url: 'javascript:alert(1)' } });
    await inseguro.verificar.listeners.click();
    assert.equal(inseguro.ids.get('oab-consulta-1').children.length, 1);
    const erro = tela({ falhaConsulta: true });
    await erro.verificar.listeners.click();
    assert.match(erro.ids.get('oab-consulta-1').textContent, /Tente novamente/);
    assert.equal(erro.verificar.disabled, false);
});

// Paginação: inline em oab.blade.php (o SPA não recarrega .js já carregado — o interceptor no
// oab.js ficava inerte até o F5 e a tela voltava ao topo). Extrai o bloco e roda isolado.
const blade = readFileSync(new URL('../../resources/views/autenticado/processos/oab.blade.php', import.meta.url), 'utf8');
const paginador = blade.slice(blade.indexOf('/* paginarOab:inicio'), blade.indexOf('/* paginarOab:fim */'));

function paginacao(opcoes = {}) {
    const rolagens = [], trocas = [], fetches = [], navegacoes = [], religadas = [];
    const barra = (lista, posicao, top) => {
        const b = { posicao, top, outerHTML: `${lista}-${posicao}-velha`, getAttribute: (k) => (k === 'data-posicao' ? posicao : null),
            getBoundingClientRect: () => ({ top: b.top }) };
        return b;
    };
    const mk = (id) => {
        const attrs = {};
        const l = { id, innerHTML: 'velho', barras: [barra(id, 'topo', 100), barra(id, 'base', 700)],
            getAttribute: (k) => attrs[k] ?? null, setAttribute: (k, v) => { attrs[k] = v; }, removeAttribute: (k) => { delete attrs[k]; } };
        l.querySelectorAll = (s) => (s === '.oab-paginacao' ? l.barras : []);
        l.querySelector = (s) => l.barras.find((b) => s.includes(`"${b.posicao}"`)) || null;
        return l;
    };
    const intim = mk('oab-intimacoes'), cart = mk('oab-carteira');
    const link = (href, b) => ({ getAttribute: (k) => (k === 'href' ? href : null),
        closest: (s) => (s === '[data-oab-lista]' ? intim : s === '.oab-paginacao' ? b : null) });
    const doc = { getElementById: (i) => (i === 'oab-intimacoes' ? { innerHTML: 'pagina 2' }
        : i === 'oab-carteira' ? { querySelector: (s) => ({ outerHTML: 'carteira-' + (s.includes('topo') ? 'topo' : 'base') + '-nova' }) } : null) };
    const window = { scrollBy: (x, y) => rolagens.push(y), location: { set href(u) { navegacoes.push(u); } },
        oabLigarConsultaProcesso: (l) => religadas.push(l.id) };
    const ctx = { window, document: { querySelectorAll: (s) => (s === '[data-oab-lista]' ? [intim, cart] : []) },
        history: { state: { spa: 1 }, replaceState: (st, t, u) => trocas.push([u, st]) },
        DOMParser: class { parseFromString() { return doc; } },
        fetch: async (u, o) => { fetches.push([u, o]); if (opcoes.falha) throw new Error('x');
            // Depois da troca a barra "base" da lista nova fica em 450 (lista mais curta).
            intim.barras = [barra('oab-intimacoes', 'topo', 100), barra('oab-intimacoes', 'base', 450)];
            return { ok: true, text: async () => '<html></html>' }; },
        Array };
    vm.runInNewContext(paginador, ctx);
    return { w: window, intim, cart, link, rolagens, trocas, fetches, navegacoes, religadas };
}
const tick = async () => { for (let i = 0; i < 4; i++) await new Promise((r) => setImmediate(r)); };

test('paginação troca só a lista, mantém a barra clicada no mesmo ponto da tela (sem ir ao topo)', async () => {
    const t = paginacao();
    let prevenido = false;
    const base = t.intim.barras[1];
    const r = t.w.paginarOab(t.link('/app/oab?pi=2', base), { button: 0, preventDefault() { prevenido = true; } });
    await tick();

    assert.equal(r, false);
    assert.equal(prevenido, true);
    assert.equal(t.fetches[0][0], '/app/oab?pi=2');
    assert.equal(t.fetches[0][1].headers['X-Requested-With'], 'XMLHttpRequest');
    assert.equal(t.intim.innerHTML, 'pagina 2');
    // Barra estava em 700 antes; na lista nova fica em 450 → rola -250 para ela voltar a 700.
    assert.deepEqual(t.rolagens, [-250]);
    assert.deepEqual(t.trocas, [['/app/oab?pi=2', { spa: 1 }]]);
    assert.deepEqual(t.cart.barras.map((b) => b.outerHTML), ['carteira-topo-nova', 'carteira-base-nova']);
    assert.equal(t.cart.innerHTML, 'velho');
    assert.deepEqual(t.religadas, ['oab-intimacoes']);
    assert.deepEqual(t.navegacoes, []);
    assert.equal(t.intim.getAttribute('aria-busy'), null);
});

test('paginação: ctrl+clique deixa o navegador abrir, e falha de rede cai na navegação comum', async () => {
    const t = paginacao({ falha: true });
    assert.equal(t.w.paginarOab(t.link('/app/oab?pi=2', t.intim.barras[0]), { ctrlKey: true, button: 0 }), true);
    assert.equal(t.fetches.length, 0);

    t.w.paginarOab(t.link('/app/oab?pi=3', t.intim.barras[0]), { button: 0, preventDefault() {} });
    await tick();
    assert.deepEqual(t.navegacoes, ['/app/oab?pi=3']);
});


test('modal respeita cobertura da inscrição com complemento sem prometer outros portais', () => {
    const t = tela({ cobertura: '{"SP":"intimacoes","MG":"intimacoes","BA":"intimacoes","RJ":"intimacoes","GO":"parcial"}' });
    const go = t.cards[3];
    go.dataset.ufCard = 'GO';
    const selo = el('selo-GO');
    go.querySelector = () => selo;
    t.abrir.listeners.click();
    assert.equal(go.dataset.nivel, 'parcial');
    assert.equal(selo.textContent, 'carteira parcial');
    assert.equal(selo.style.color, 'var(--ui-tint-amber-text)');
    assert.equal(t.cards[0].dataset.nivel, 'intimacoes');
    t.ids.get('btn-limpar-estados-oab').listeners.click();
    t.ids.get('btn-completos-estados-oab').listeners.click();
    assert.deepEqual(t.sel(), ['GO']);
    t.cards[0].listeners.click();
    t.ids.get('btn-completos-estados-oab').listeners.click();
    assert.deepEqual(t.sel(), ['SP', 'GO'], 'o atalho adiciona cobertura sem apagar estados já escolhidos');
});
