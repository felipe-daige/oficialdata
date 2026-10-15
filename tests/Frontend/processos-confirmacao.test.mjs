import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { test } from 'node:test';
import vm from 'node:vm';

const codigo = readFileSync(new URL('../../public/js/processos.js', import.meta.url), 'utf8');
function tela(previa, ativacao = { ok: true, processo_id: 2712 }) {
    const chamadas = [], modais = [], destinos = [], avisos = [];
    const elementos = new Map();
    function elemento() {
        return { dataset: {}, textContent: '', disabled: false, style: {}, listeners: {},
            addEventListener(tipo, fn) { this.listeners[tipo] = fn; }, focus() {},
            querySelector: () => null, closest: () => null, classList: { remove() {} } };
    }
    const page = elemento();
    elementos.set('processos-page', page);
    for (const id of ['confirmar-monitoramento', 'cancelar-monitoramento', 'confirmar-monitoramento-erro',
        'confirmar-monitoramento-numero', 'confirmar-monitoramento-inicial', 'confirmar-monitoramento-preco',
        'confirmar-monitoramento-historico']) elementos.set(id, elemento());
    const card = elemento();
    const handle = { nos: { card }, atualizar: (d) => avisos.push(d), falhar: (d) => avisos.push(d), concluir() {} };
    vm.runInNewContext(codigo, {
        document: { readyState: 'complete', getElementById: (id) => elementos.get(id) || null,
            querySelector: (s) => s.startsWith('meta') ? null : card,
            addEventListener() {}, body: { contains: () => true } },
        window: { navigateTo: (url) => destinos.push(url), modalPainel: (id, aberto) => modais.push({ id, aberto }),
            ProgressoCard: { ligar: () => handle } },
        sessionStorage: { getItem: () => null, setItem() {}, removeItem() {} },
        fetch: async (url, opcoes) => {
            chamadas.push({ url, dados: JSON.parse(opcoes.body) });
            const dados = url.endsWith('verificar-cobertura') ? previa : ativacao;
            return { ok: dados.ok !== false, json: async () => dados };
        },
        setTimeout() {},
    });
    const botao = elemento();
    botao.dataset.monitorar = '00419136220068260224';
    botao.textContent = 'Monitorar também';
    const drenar = () => new Promise((r) => setImmediate(r));
    return { chamadas, modais, destinos, elementos, avisos, botao,
        async clicar() { page.listeners.click({ target: { closest: (s) => s === '[data-monitorar]' ? botao : null } }); await drenar(); },
        async confirmar() { await elementos.get('confirmar-monitoramento').listeners.click(); },
        cancelar() { elementos.get('cancelar-monitoramento').listeners.click(); },
    };
}
const previa = (preco, inicial = preco) => ({ coberto: true, numero_formatado: '0041913-62.2006.8.26.0224',
    preco_verificacao: preco, preco_inicial: inicial, consulta_inicial: inicial > 0 });

test('pago abre confirmacao sem contratar e so envia apos confirmar', async () => {
    const t = tela(previa(1));
    await t.clicar();
    assert.equal(t.chamadas.length, 1);
    assert.ok(t.modais.some((m) => m.aberto));
    assert.equal(t.elementos.get('confirmar-monitoramento-preco').textContent, 'R$ 1,00');
    await t.confirmar();
    assert.equal(t.chamadas[1].dados.preco_confirmado, 1);
    assert.deepEqual(t.destinos, ['/app/processos/2712']);
});
test('cancelar a confirmacao nao ativa nem cobra', async () => {
    const t = tela(previa(0.2));
    await t.clicar();
    t.cancelar();
    await t.confirmar();
    assert.equal(t.chamadas.length, 1);
    assert.equal(t.destinos.length, 0);
});
test('primeira gratuita com verificacoes pagas exige confirmacao', async () => {
    const t = tela(previa(0.2, 0));
    await t.clicar();
    assert.equal(t.chamadas.length, 1);
    assert.ok(t.modais.some((m) => m.aberto));
    assert.equal(t.elementos.get('confirmar-monitoramento-inicial').textContent, 'R$ 0,00');
    assert.match(t.elementos.get('confirmar-monitoramento-historico').textContent, /Não cobramos/);
});
test('gratuito agora e depois ativa diretamente com preco zero confirmado', async () => {
    const t = tela(previa(0));
    await t.clicar();
    assert.equal(t.chamadas.length, 2);
    assert.equal(t.chamadas[1].dados.preco_confirmado, 0);
    assert.ok(!t.modais.some((m) => m.aberto));
    assert.equal(t.destinos.length, 1);
});
test('preco ausente ou cobertura indisponivel nunca ativa', async () => {
    for (const dados of [{ coberto: true }, { coberto: false }]) {
        const t = tela(dados);
        await t.clicar();
        assert.equal(t.chamadas.length, 1);
        assert.equal(t.destinos.length, 0);
        assert.equal(t.botao.disabled, false);
    }
});
test('processo ja monitorado abre a ficha sem nova ativacao', async () => {
    const t = tela({ ...previa(1), ja_monitorado: true, processo_id: 2712 });
    await t.clicar();
    assert.equal(t.chamadas.length, 1);
    assert.equal(t.destinos.length, 1);
});
test('cliques repetidos nao duplicam preflight nem ativacao', async () => {
    const t = tela(previa(1));
    await Promise.all([t.clicar(), t.clicar()]);
    assert.equal(t.chamadas.length, 1);
    await Promise.all([t.confirmar(), t.confirmar()]);
    assert.equal(t.chamadas.length, 2);
});
test('mudanca de preco recusada pelo servidor permanece sem navegacao', async () => {
    const t = tela(previa(1), { ok: false, erro: 'O preço mudou.' });
    await t.clicar();
    await t.confirmar();
    assert.equal(t.destinos.length, 0);
    assert.equal(t.elementos.get('confirmar-monitoramento-erro').textContent, 'O preço mudou.');
});

