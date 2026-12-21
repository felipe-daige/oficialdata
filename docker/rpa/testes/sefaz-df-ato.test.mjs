import test from 'node:test';
import assert from 'node:assert/strict';
import { EventEmitter } from 'node:events';
import { mkdtemp, readdir, rm } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { planoDf, conferirPedidoDf, vigiarDf, capturarDf, EMISSAO_DF, RELATORIO_DF } from '../src/sefaz-df/ato.mjs';
import { pedirCertidaoDf } from '../src/sefaz-df/certidao.mjs';

const DOC = '63112970000107';
const corpo = doc => JSON.stringify({ Identificador: '2', ArgumentoPesquisa: doc, TipoCertidao: 'C',
  FinalidadeCertidao: '21', EmiteCertidao: 'N', AreaDeSolicitacao: 'P', TurnstileToken: 'token-local' });
const relatorio = doc => 'https://ww1.receita.fazenda.df.gov.br/WPI' + RELATORIO_DF
  + '?P_Argumento_Pesquisa=' + doc + '&P_Identificador=2&P_Tipo_Certidao=1&P_Finalidade_Certidao=21';
async function fixture(t) {
  const cdp = new EventEmitter(), comandos = [];
  cdp.send = async (m, a) => { comandos.push([m, a]);return m === 'Fetch.getResponseBody'
    ? { body: Buffer.from('%PDF-original-local').toString('base64'), base64Encoded: true } : {}; };
  cdp.detach = async () => {};
  const page = { target: () => ({ createCDPSession: async () => cdp }) };
  let marcadores = 0;
  const guarda = await vigiarDf(page, planoDf(DOC), { marcarInicio: async () => { marcadores++; } });
  t.after(() => guarda.fechar());
  const evento = async e => { for (const f of cdp.listeners('Fetch.requestPaused')) await f(e); };
  return { guarda, comandos, evento, marcadores: () => marcadores };
}
test('DF restringe alvo tipo finalidade e desafio; plano não exporta token', () => {
  // Qualquer CNPJ desde 08/12/2026; formato inválido continua recusado antes de abrir o Chrome.
  assert.equal(planoDf('19.131.243/0001-97').documento, '19131243000197');
  assert.throws(() => planoDf('123'), /ALVO_DF_INVALIDO/);assert.throws(() => planoDf('00000000000000'), /ALVO_DF_INVALIDO/);
  const p = planoDf(DOC);assert.equal(p.gate_aberto, false);assert.equal(p.custo_solver, 0);
  assert.equal(conferirPedidoDf(corpo(DOC), p), true);
  assert.throws(() => conferirPedidoDf(corpo('44230464000160'), p));
  assert.throws(() => conferirPedidoDf(corpo(DOC).replace('"21"', '"17"'), p));
  assert.throws(() => conferirPedidoDf(corpo(DOC).replace('token-local', ''), p));
});
test('DF captura bytes originais após um POST e um relatório conferido', async t => {
  const f = await fixture(t);
  await f.evento({ requestId: 'p', request: { url: EMISSAO_DF, method: 'POST', postData: corpo(DOC) } });
  await f.evento({ requestId: 'r', request: { url: relatorio(DOC), method: 'GET' } });
  await f.evento({ requestId: 'r', responseStatusCode: 200, request: { url: relatorio(DOC), method: 'GET' } });
  const r = await f.guarda.esperar();assert.equal(r.estado, 'SUCESSO');assert.equal(r.bytes.toString(), '%PDF-original-local');
  assert.equal(r.posts, 1);assert.equal(r.relatorios, 1);assert.equal(f.marcadores(), 1);
});
test('DF bloqueia POST concorrente adicional antes de transmitir', async t => {
  const f = await fixture(t), evento = id => ({ requestId: id,
    request: { url: EMISSAO_DF, method: 'POST', postData: corpo(DOC) } });
  await Promise.all([f.evento(evento('p1')), f.evento(evento('p2'))]);
  assert.equal(f.marcadores(), 1);assert.equal((await f.guarda.esperar()).estado, 'FALHA');
  assert.ok(f.comandos.some(([m, d]) => m === 'Fetch.failRequest' && d.requestId === 'p2'));
});
test('DF recusa relatório de outro alvo e preflight falho não clica em emitir', async t => {
  const f = await fixture(t);
  await f.evento({ requestId: 'x', request: { url: relatorio('44230464000160'), method: 'GET' } });
  assert.equal((await f.guarda.esperar()).estado, 'FALHA');assert.equal(f.marcadores(), 0);
  let cliques = 0, fechou = false;
  const r = await capturarDf({ evaluate: async () => { cliques++; } }, DOC, { confirmo: true,
    preparar: async () => ({ pronto: false, codigo: 'VERIFICACAO_NATIVA_NAO_CONCLUIDA' }),
    vigiar: async () => ({ estado: () => ({ posts: 0 }), fechar: async () => { fechou = true; } }) });
  assert.equal(r.posts, 0);assert.equal(cliques, 0);assert.equal(fechou, true);
});

async function atendimento(t, { falha, verificar, emitir } = {}) {
  const base = await mkdtemp(join(tmpdir(), 'df-local-'));
  t.after(() => rm(base, { recursive: true, force: true }));
  const eventos = [], cdp = new EventEmitter();
  cdp.send = async () => ({ body: '%PDF-local', base64Encoded: false });
  cdp.detach = async () => {};
  const page = Object.assign(new EventEmitter(), {
    target: () => ({ createCDPSession: async () => cdp }),
    goto: async () => { if (falha) throw falha; },
    waitForSelector: async () => {}, type: async () => {}, $eval: async () => true,
    waitForFunction: async fn => { if (String(fn).includes('cf-turnstile')) await verificar?.(page); },
    evaluate: async fn => {
      if (String(fn).includes('seletores')) return { documento: DOC, gerar: 1, seletores: ['Junto ao GDF', 'Certidão de Débitos'] };
      if (String(fn).includes('BOTAO_DF')) {
        const pausa = cdp.listeners('Fetch.requestPaused')[0];
        await pausa({ requestId: 'p', request: { url: EMISSAO_DF, method: 'POST', postData: corpo(DOC) } });
        await emitir(pausa);
      }
    },
  });
  const r = await pedirCertidaoDf({ documento: DOC }, {
    base, comChrome: async (_rotulo, fn) => fn(page), registrar: e => eventos.push(e),
  });
  const [dir] = await readdir(base);
  return { r, eventos, arquivos: await readdir(join(base, dir)) };
}

test('DF registra a verificação nativa sem POST e sem dados da sessão', async t => {
  const x = await atendimento(t, { verificar() { throw Error('cookie=privado ' + DOC); } });
  assert.deepEqual(x.arquivos, []);
  assert.equal(x.r.codigo, 'VERIFICACAO_NATIVA_NAO_CONCLUIDA');
  assert.deepEqual(x.eventos, [{ evento: 'SEFAZ_DF_FALHA', etapa: 'VERIFICACAO_NATIVA', codigo: x.r.codigo, posts: 0, relatorios: 0 }]);
});

test('DF só indica queda da página quando ela é observada na própria sessão', async t => {
  const x = await atendimento(t, { verificar(page) {
    page.emit('error', Error('cookie=privado ' + DOC));
    throw Error('Target closed');
  } });
  assert.deepEqual(x.eventos, [{ evento: 'SEFAZ_DF_FALHA', etapa: 'VERIFICACAO_NATIVA',
    codigo: 'VERIFICACAO_NATIVA_NAO_CONCLUIDA', posts: 0, relatorios: 0, pagina_interrompida: true }]);
  assert.deepEqual(x.arquivos, []);
});

test('DF mantém a exceção de infraestrutura da reserva para o servidor e omite o caminho do journal', async t => {
  const base = await mkdtemp(join(tmpdir(), 'df-reserva-'));
  t.after(() => rm(base, { recursive: true, force: true }));
  const eventos = [];
  await assert.rejects(pedirCertidaoDf({ documento: DOC }, {
    base: join(base, DOC + '\0'), comChrome: () => assert.fail('sem navegador'), registrar: e => eventos.push(e),
  }), { code: 'ERR_INVALID_ARG_VALUE' });
  assert.deepEqual(eventos, [{ evento: 'SEFAZ_DF_FALHA', etapa: 'RESERVA', codigo: 'ATENDIMENTO_INTERROMPIDO', posts: 0, relatorios: 0 }]);
});

test('DF distingue recusa após o marcador de exceção na navegação, sem registrar texto livre', async t => {
  const x = await atendimento(t, { emitir: pausa => pausa({ requestId: 'p', responseStatusCode: 503,
    request: { url: EMISSAO_DF, method: 'POST', postData: corpo(DOC) } }) });
  assert.deepEqual(x.arquivos, ['post-iniciado.json']);
  assert.equal(x.r.codigo, 'ORIGEM_DF_RECUSOU_PEDIDO');
  assert.deepEqual(x.eventos, [{ evento: 'SEFAZ_DF_FALHA', etapa: 'EMISSAO', codigo: x.r.codigo, posts: 1, relatorios: 0 }]);
  const y = await atendimento(t, { falha: Error('COOKIE_' + DOC) });
  assert.equal(y.r.codigo, 'ATO_DF_NAO_CONFERIDO_SEM_REPETICAO');
  assert.deepEqual(y.eventos, [{ evento: 'SEFAZ_DF_FALHA', etapa: 'ENTRADA', codigo: y.r.codigo, posts: 0, relatorios: 0 }]);
});

test('DF registra o tempo limite da entrada sem URL e sem alterar a resposta pública', async t => {
  const x = await atendimento(t, { falha: Object.assign(Error('https://privado.invalid/' + DOC), { name: 'TimeoutError' }) });
  assert.equal(x.r.codigo, 'ATO_DF_NAO_CONFERIDO_SEM_REPETICAO');
  assert.deepEqual(x.eventos, [{ evento: 'SEFAZ_DF_FALHA', etapa: 'ENTRADA', codigo: 'TEMPO_LIMITE_DF', posts: 0, relatorios: 0 }]);
});

test('DF identifica a falha de contrato no journal e preserva o código genérico na resposta', async t => {
  const x = await atendimento(t, { emitir: pausa => pausa({ requestId: 'r', request: { url: relatorio('44230464000160'), method: 'GET' } }) });
  assert.equal(x.r.codigo, 'ATO_DF_NAO_CONFERIDO_SEM_REPETICAO');
  assert.deepEqual(x.eventos, [{ evento: 'SEFAZ_DF_FALHA', etapa: 'RELATORIO', codigo: 'RELATORIO_DF_DIVERGENTE', posts: 1, relatorios: 0 }]);
});

test('DF não registra falha na entrega com um POST e um relatório', async t => {
  const x = await atendimento(t, { emitir: async pausa => {
    const e = { requestId: 'r', request: { url: relatorio(DOC), method: 'GET' } };
    await pausa(e);await pausa({ ...e, responseStatusCode: 200 });
  } });
  assert.equal(x.r.estado, 'SUCESSO');
  assert.deepEqual(x.eventos, []);
  assert.deepEqual(x.arquivos.sort(), ['documento-original.pdf', 'post-iniciado.json', 'resultado.json']);
});
