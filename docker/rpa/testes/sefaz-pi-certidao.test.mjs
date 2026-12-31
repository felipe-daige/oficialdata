import test from 'node:test';
import assert from 'node:assert/strict';
import { mkdtemp, rm } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { conferirIntencaoPi, criarAtendimentoPi, criarAutorizacaoAutonomaPi, criarCaptchaPi } from '../src/sefaz-pi/certidao.mjs';

const pedido = { documento: '63112970000107', pedido_id: '3655862b-5c4c-4e87-8f6f-f572c557dc6e', responsavel_id: '1' };
const id = 2600010035024812;
const host = 'https://siatweb.sefaz.pi.gov.br';
const certificado = {
    id, documento: pedido.documento, idTipoCertidao: 1, situacao: 'APROVADA', especieCertidao: 'NEGATIVA',
    emissao: '10/12/2026 06:48:04', validade: '08/02/2027', tipoSolicitacao: 'AUTOMÁTICA',
    caminhoArquivoCertidao: host + '/novosiat/publico/prod/3/certidao.pdf',
};
const conflito = { status: 409, data: { status: 'CONFLICT', message: 'Existe uma solicitação aprovada e não vencida para este CPF/CNPJ' } };
const pdfBytes = '%PDF-1.7 original';

async function fixture(t, { envio = { status: 201, data: { id } }, filtros = [[certificado]], sitekey = true,
    pdf = pdfBytes, autorizar = async () => true } = {}) {
    const base = await mkdtemp(join(tmpdir(), 'teste-cnd-pi-'));
    t.after(() => rm(base, { recursive: true, force: true }));
    const eventos = { telas: [], origem: [], tokens: [], esperas: [], downloads: [], entradas: [] };
    let url = host + '/certidao/';
    const page = {
        goto: async destino => { eventos.entradas.push(destino); },
        waitForFunction: async () => ({ dispose: async () => {} }),
        url: () => url,
        async evaluate(fn, args) {
            if (typeof args === 'string') {
                if (!args.startsWith('/')) return sitekey;
                eventos.telas.push(args);
                url = host + '/certidao' + args;
                return;
            }
            if ('limite' in args) {
                eventos.downloads.push(args.url);
                return Buffer.from(pdf).toString('base64');
            }
            const api = {
                post: async (url, dados, config) => {
                    eventos.origem.push({ url, dados, token: config.headers.tcr });
                    assert.equal(config.timeout, 20000);
                    if (envio.status !== 201) throw { response: envio };
                    return envio;
                },
                get: async (url, config) => {
                    eventos.origem.push({ url, dados: config.params, token: config.headers.tcr });
                    return { status: 200, data: { content: filtros.shift() } };
                },
            };
            globalThis.window = { $nuxt: { $api: api } };
            try { return await fn(args); } finally { delete globalThis.window; }
        },
    };
    const a = criarAtendimentoPi({ base, emitir: true, autorizar, agora: () => Date.parse('2026-12-15T05:00:00Z'),
        comChrome: async (_rotulo, fn) => fn(page), dormir: async ms => { eventos.esperas.push(ms); },
        captcha: async url => {
            eventos.tokens.push(url);
            return { token: 'token-' + eventos.tokens.length, custo_usd: '0.0155' };
        },
    });
    return { a, eventos };
}

test('intenção valida documento e vincula responsável e UUID', () => {
    assert.deepEqual(conferirIntencaoPi({ ...pedido, documento: '63.112.970/0001-07' }), pedido);
    for (const mudanca of [{ documento: '63112970000108' }, { pedido_id: 'x' }, { responsavel_id: '0' }, { outra: 1 }]) {
        assert.throws(() => conferirIntencaoPi({ ...pedido, ...mudanca }), /INTENCAO_PI_INVALIDA/);
    }
});

test('emite uma vez, usa o cliente Nuxt com tcr, confere o PDF e recupera sem novo ato', async t => {
    const { a, eventos } = await fixture(t);
    const r = await a.consultar(pedido);
    const api = host + '/certidao-ws/certidao/publico';
    assert.equal(r.estado, 'SUCESSO');
    assert.equal(r.emissao_nova, true);
    assert.equal(r.id, String(id));
    assert.equal(Buffer.from(r.pdf_base64, 'base64').toString(), pdfBytes);
    assert.equal(r.custo_usd, 0.031);
    assert.deepEqual(eventos.entradas, [host + '/portal-publico/aplicacao/certido/103']);
    assert.deepEqual(eventos.tokens, [
        host + '/certidao/situacao-fiscal-tributaria/solicitacao-certidao',
        host + '/certidao/consultas/consultar-solicitacao-certidao',
    ]);
    assert.deepEqual(eventos.origem, [
        { url: api + '/solicitar/situacaoFiscal', dados: { documento: pedido.documento }, token: 'token-1' },
        { url: api + '/filtro', dados: { page: 0, size: 10, documento: pedido.documento, id: String(id) }, token: 'token-2' },
    ]);
    assert.deepEqual(eventos.esperas, [5000]);
    assert.deepEqual(eventos.downloads, [certificado.caminhoArquivoCertidao]);
    assert.equal((await a.consultar(pedido)).emissao_nova, false);
    assert.equal((await a.recuperar({ ...pedido, responsavel_id: '7' })).codigo, 'INTENCAO_PI_CONFLITANTE');
    assert.equal(eventos.origem.length, 2);
});

test('409 de certidão vigente consulta sem ID e escolhe a aprovação válida mais recente da CND', async t => {
    const maisNova = { ...certificado, id: id + 1, emissao: '14/12/2026 07:00:00', validade: '15/12/2026',
        caminhoArquivoCertidao: host + '/novosiat/publico/prod/3/mais-nova.pdf' };
    const { a, eventos } = await fixture(t, { envio: conflito, filtros: [[
        certificado, { ...maisNova, id: id + 2, validade: '14/12/2026' }, maisNova,
        { ...maisNova, id: id + 3, emissao: '14/12/2026 08:00:00', idTipoCertidao: 2 },
        { ...maisNova, id: id + 4, emissao: '14/12/2026 08:00:00', situacao: 'PENDENTE' },
        { ...maisNova, id: id + 5, emissao: '31/11/2026 08:00:00' },
        { ...maisNova, id: id + 6, emissao: '15/12/2026 01:00:00', documento: '11222333000181' },
    ]] });
    const r = await a.consultar(pedido);
    assert.equal(r.id, String(maisNova.id));
    assert.equal(r.reemissao_vigente, true);
    assert.equal(r.emissao_nova, false);
    assert.equal(r.recuperacao, 'CERTIDAO_VIGENTE');
    assert.deepEqual(eventos.origem[1].dados, { page: 0, size: 10, documento: pedido.documento });
    assert.deepEqual(eventos.downloads, [maisNova.caminhoArquivoCertidao]);
    assert.equal(eventos.origem.length, 2);
});

test('409 com outro motivo não consulta a vigente', async t => {
    const { a, eventos } = await fixture(t, { envio: { status: 409, data: { message: 'Outro conflito' } } });
    assert.equal((await a.consultar(pedido)).codigo, 'PI_SOLICITACAO_RECUSADA');
    assert.equal(eventos.tokens.length, 1);
});

test('pedido sem PDF para na segunda consulta, com número e sem novo envio', async t => {
    const { a, eventos } = await fixture(t, { filtros: [[{ ...certificado, situacao: 'EM ANÁLISE' }], []] });
    const r = await a.consultar(pedido);
    assert.equal(r.codigo, 'NAO_EMITIU_AUTOMATICA');
    assert.equal(r.id, String(id));
    assert.equal(r.recuperavel, false);
    assert.equal(r.tokens, 3);
    assert.deepEqual(eventos.esperas, [5000, 20000]);
    assert.deepEqual(await a.consultar(pedido), r);
    assert.equal(eventos.origem.filter(q => q.url.endsWith('/solicitar/situacaoFiscal')).length, 1);
});

test('não compra captcha com sitekey diferente ou orçamento indisponível', async t => {
    for (const [opts, codigo] of [[{ sitekey: false }, 'ORIGEM_MUDOU'], [{ autorizar: async () => false }, 'PI_TETO_CAPTCHA_ATINGIDO']]) {
        const { a, eventos } = await fixture(t, opts);
        assert.equal((await a.consultar(pedido)).codigo, codigo);
        assert.deepEqual(eventos.tokens, []);
        assert.deepEqual(eventos.origem, []);
    }
});

test('recusa conteúdo que não é PDF e URL fora da SEFAZ', async t => {
    const semPdf = await fixture(t, { pdf: '<html>Erro</html>' });
    assert.equal((await semPdf.a.consultar(pedido)).codigo, 'PI_PDF_INVALIDO');
    const fora = await fixture(t, { filtros: [[{ ...certificado, caminhoArquivoCertidao: 'https://example.test/certidao.pdf' }]] });
    assert.equal((await fora.a.consultar(pedido)).codigo, 'PI_PDF_INVALIDO');
    assert.deepEqual(fora.eventos.downloads, []);
});

test('livro reserva três tokens por intenção e recusa ao atingir o teto mensal', async () => {
    let livro = '';
    const autorizar = criarAutorizacaoAutonomaPi({ livro: '/livro', tetoUsd: 0.12, ler: async () => livro,
        anexar: async (_arquivo, linha) => { livro += linha; } });
    assert.equal(await autorizar(pedido), true);
    assert.equal(await autorizar(pedido), true);
    assert.equal(await autorizar(pedido), false);
    livro += 'INVÁLIDO\n';
    await assert.rejects(() => autorizar(pedido));
});

test('livro devolve a sobra da reserva pelo custo real e libera mais pedidos no mês', async () => {
    let livro = '';
    const autorizar = criarAutorizacaoAutonomaPi({ livro: '/livro', tetoUsd: 0.13, ler: async () => livro,
        anexar: async (_arquivo, linha) => { livro += linha; } });
    assert.equal(await autorizar(pedido), true);
    assert.equal(await autorizar.conciliar(pedido, 0.031), true);
    assert.equal(await autorizar(pedido), true);
    assert.equal(await autorizar.conciliar(pedido, 0.031), true);
    // Sem a conciliação seriam 0,18 > 0,13; com ela, 0,062 + 0,06 cabe.
    assert.equal(await autorizar(pedido), true);
    assert.equal(await autorizar.conciliar(pedido, 0.06), false, 'custo igual à reserva não grava');
    assert.equal(await autorizar.conciliar(pedido, 0.09), false, 'nunca cobra acima da reserva');
    assert.equal(await autorizar.conciliar(pedido, -1), false);
    const ajustes = livro.trim().split('\n').map(l => JSON.parse(l)).filter(l => 'ajuste_usd' in l);
    assert.deepEqual(ajustes.map(l => l.ajuste_usd), [-0.029, -0.029]);
    livro += JSON.stringify({ mes: '2026-12', pedido_id: pedido.pedido_id, ajuste_usd: 0.5 }) + '\n';
    await assert.rejects(() => autorizar(pedido), /LIVRO_PI_INVALIDO/);
});

test('atendimento concilia o livro com o custo real ao terminar', async t => {
    const conciliados = [];
    const autorizar = Object.assign(async () => true, { conciliar: async (_p, custo) => { conciliados.push(custo); } });
    const { a } = await fixture(t, { autorizar });
    assert.equal((await a.consultar(pedido)).estado, 'SUCESSO');
    assert.equal(conciliados.length, 1);
    assert.ok(conciliados[0] > 0 && conciliados[0] < 0.06, String(conciliados[0]));

    const semReserva = [];
    const negado = Object.assign(async () => false, { conciliar: async (_p, custo) => { semReserva.push(custo); } });
    const f2 = await fixture(t, { autorizar: negado });
    assert.equal((await f2.a.consultar(pedido)).codigo, 'PI_TETO_CAPTCHA_ATINGIDO');
    assert.deepEqual(semReserva, [], 'sem reserva não há o que conciliar');
});

test('2Captcha inicia uma tarefa v2 para a URL exata e consulta a mesma tarefa', async () => {
    const chamadas = [];
    const resolver = criarCaptchaPi({ chave: 'k'.repeat(32), dormir: async () => {},
        fetchImpl: async (url, config) => {
            const { clientKey, ...dados } = JSON.parse(config.body);
            assert.equal(clientKey.length, 32);
            chamadas.push([url.split('/').at(-1), dados]);
            return { json: async () => url.endsWith('createTask')
                ? { taskId: 19 } : { status: 'ready', cost: '0.0155', solution: { gRecaptchaResponse: 'x'.repeat(24) } } };
        },
    });
    const websiteURL = host + '/certidao/consultas/consultar-solicitacao-certidao';
    assert.deepEqual(await resolver(websiteURL, 'sitekey'), { token: 'x'.repeat(24), custo_usd: '0.0155' });
    assert.deepEqual(chamadas, [
        ['createTask', { task: { type: 'RecaptchaV2TaskProxyless', websiteURL, websiteKey: 'sitekey' } }],
        ['getTaskResult', { taskId: 19 }],
    ]);
});
