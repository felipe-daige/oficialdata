import test from 'node:test';
import assert from 'node:assert/strict';
import { mkdtemp, readFile, rm } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { prepararDf } from '../src/sefaz-df/ato.mjs';
import { criarOrcamentoTurnstileDf, criarSolverTurnstileDf, ENTRADA_TURNSTILE_DF, GANCHO_TURNSTILE_DF,
  SITEKEY_DF, turnstilePagoDoAmbiente } from '../src/sefaz-df/turnstile.mjs';

const DOC = '63112970000107';
const CHAVE = 'k'.repeat(32);
const TOKEN = '0.' + 'x'.repeat(200);

function api(respostas) {
  const chamadas = [];
  const fetchImpl = async (url, op) => {
    const corpo = JSON.parse(op.body);
    chamadas.push({ rota: url.split('/').pop(), corpo });
    const r = respostas.shift();
    return { ok: true, json: async () => r };
  };
  return { chamadas, fetchImpl };
}
const solver = fetchImpl => criarSolverTurnstileDf({ chave: CHAVE, fetchImpl, dormir: async () => {} });

test('solver compra uma tarefa TurnstileTaskProxyless sem documento e devolve o token', async () => {
  const { chamadas, fetchImpl } = api([{ errorId: 0, taskId: 7 }, { status: 'processing' },
    { errorId: 0, status: 'ready', cost: '0.00145', solution: { token: TOKEN } }]);
  const r = await solver(fetchImpl)({ url: ENTRADA_TURNSTILE_DF, sitekey: SITEKEY_DF, action: null, cdata: null });
  assert.deepEqual(r, { token: TOKEN, custo_usd: '0.00145', codigo: null });
  assert.equal(chamadas.filter(c => c.rota === 'createTask').length, 1);
  assert.deepEqual(chamadas[0].corpo.task, { type: 'TurnstileTaskProxyless', websiteURL: ENTRADA_TURNSTILE_DF, websiteKey: SITEKEY_DF });
  assert.ok(!JSON.stringify(chamadas).includes(DOC));
});

test('solver devolve o código do 2Captcha sem token e recusa sitekey estranha antes de pagar', async () => {
  const { fetchImpl } = api([{ errorId: 0, taskId: 8 }, { errorId: 12, errorCode: 'ERROR_CAPTCHA_UNSOLVABLE' }]);
  const r = await solver(fetchImpl)({ url: ENTRADA_TURNSTILE_DF, sitekey: SITEKEY_DF });
  assert.deepEqual(r, { token: null, custo_usd: null, codigo: 'ERROR_CAPTCHA_UNSOLVABLE' });
  const vazio = api([]);
  await assert.rejects(solver(vazio.fetchImpl)({ url: ENTRADA_TURNSTILE_DF, sitekey: '0xOUTRA' }), /TAREFA_DF_INVALIDA/);
  assert.equal(vazio.chamadas.length, 0);
});

test('solver sem chave não é criado e o ambiente sem chave mantém o DF só nativo', () => {
  assert.throws(() => criarSolverTurnstileDf({ chave: '' }), /SOLVER_DF_NAO_CONFIGURADO/);
  assert.equal(turnstilePagoDoAmbiente('/estado/sefaz-df/atos', {}), undefined);
});

test('livro mensal reserva antes de pagar e respeita o teto', async () => {
  const dir = await mkdtemp(join(tmpdir(), 'df-livro-'));
  try {
    const livro = join(dir, 'turnstile-livro.jsonl');
    const reservar = criarOrcamentoTurnstileDf({ livro, tetoUsd: 0.006, agora: () => Date.parse('2026-12-21T20:00:00Z') });
    assert.equal(await reservar(), true);
    assert.equal(await reservar(), true);
    assert.equal(await reservar(), false);
    const linhas = (await readFile(livro, 'utf8')).trim().split('\n').map(l => JSON.parse(l));
    assert.equal(linhas.length, 2);
    assert.deepEqual(Object.keys(linhas[0]).sort(), ['mes', 'reserva_usd', 'ts']);
  } finally { await rm(dir, { recursive: true, force: true }); }
});

// Página falsa: formulário pronto, widget nativo sem token e um render explícito capturado pelo gancho.
function paginaDf({ widgets = [{ sitekey: SITEKEY_DF, action: null, cdata: null, callback: true }] } = {}) {
  const estado = { ganchos: [], tokenEntregue: null, typed: '' };
  const page = {
    on() {}, off() {},
    evaluateOnNewDocument: async s => { estado.ganchos.push(s); },
    goto: async () => {},
    waitForSelector: async () => {},
    $eval: async () => true,
    type: async (_s, v) => { estado.typed = v; },
    evaluate: async (fn, arg) => {
      const f = String(fn);
      if (f.includes('Gerar PDF') && f.includes('seletores')) {
        return { documento: estado.typed, seletores: ['Junto ao GDF', 'Certidão de Débitos'], gerar: 1 };
      }
      if (f.includes('__dfTurnstile') && arg === undefined) return widgets;
      if (typeof arg === 'string') { estado.tokenEntregue = arg; return widgets.filter(w => w.callback).length; }
      return undefined;
    },
    waitForFunction: async (fn) => {
      const f = String(fn);
      if (f.includes('cf-turnstile-response') && !estado.tokenEntregue) {
        const e = Error('tempo'); e.name = 'TimeoutError'; throw e;
      }
    },
  };
  return { page, estado };
}

test('sem fallback pago a página não recebe gancho e a falha nativa segue igual', async () => {
  const { page, estado } = paginaDf();
  const diag = {};
  assert.deepEqual(await prepararDf(page, DOC, diag), { pronto: false, codigo: 'VERIFICACAO_NATIVA_NAO_CONCLUIDA' });
  assert.equal(estado.ganchos.length, 0);
  assert.equal(diag.turnstile.pago, undefined);
});

test('falha nativa compra um token e o entrega ao callback do app', async () => {
  const { page, estado } = paginaDf();
  const pedidos = [];
  const diag = {};
  const r = await prepararDf(page, DOC, diag, { turnstilePago: async d => { pedidos.push(d); return { token: TOKEN, custo_usd: '0.00145', codigo: null }; } });
  assert.deepEqual(r, { pronto: true, pago: true });
  assert.deepEqual(estado.ganchos, [GANCHO_TURNSTILE_DF]);
  assert.deepEqual(pedidos, [{ url: ENTRADA_TURNSTILE_DF, sitekey: SITEKEY_DF, action: null, cdata: null }]);
  assert.equal(estado.tokenEntregue, TOKEN);
  assert.deepEqual(diag.turnstile.pago, { resolvido: true, custo_usd: '0.00145', codigo: null });
  assert.ok(!JSON.stringify(diag).includes(TOKEN));
});

test('sem callback capturado ou com sitekey divergente não paga', async () => {
  for (const [widgets, codigo] of [[[], 'TURNSTILE_DF_SEM_GANCHO'],
    [[{ sitekey: '0xOUTRA', action: null, cdata: null, callback: true }], 'TURNSTILE_DF_CHAVE_DIVERGENTE']]) {
    const { page } = paginaDf({ widgets });
    let pagos = 0;
    const diag = {};
    const r = await prepararDf(page, DOC, diag, { turnstilePago: async () => { pagos++; return { token: TOKEN }; } });
    assert.deepEqual(r, { pronto: false, codigo: 'VERIFICACAO_PAGA_NAO_CONCLUIDA' });
    assert.equal(pagos, 0);
    assert.equal(diag.turnstile.pago.codigo, codigo);
  }
});

test('token ausente ou erro do solver não libera o formulário', async () => {
  for (const [fn, codigo] of [[async () => ({ token: null, custo_usd: null, codigo: 'ERROR_CAPTCHA_UNSOLVABLE' }), 'ERROR_CAPTCHA_UNSOLVABLE'],
    [async () => ({ token: null, codigo: 'TETO_DF_ESGOTADO' }), 'TETO_DF_ESGOTADO'],
    [async () => { throw Error('rede https://x?clientKey=segredo'); }, 'SOLVER_DF_INDISPONIVEL']]) {
    const { page, estado } = paginaDf();
    const diag = {};
    const r = await prepararDf(page, DOC, diag, { turnstilePago: fn });
    assert.deepEqual(r, { pronto: false, codigo: 'VERIFICACAO_PAGA_NAO_CONCLUIDA' });
    assert.equal(estado.tokenEntregue, null);
    assert.equal(diag.turnstile.pago.codigo, codigo);
    assert.ok(!JSON.stringify(diag).includes('segredo'));
  }
});

test('gancho não cria window.turnstile e captura o render feito no onload do app', () => {
  const janela = {};
  new Function('window', GANCHO_TURNSTILE_DF.replace(/^\(\(\) => \{/, '{').replace(/\}\)\(\);$/, '}'))(janela);
  assert.equal('turnstile' in janela, false);
  const original = Object.freeze({ render: () => 'w1', reset() { return this === original; } });
  let devolvido;
  janela.onloadTurnstileCallback = () => { devolvido = janela.turnstile.render('el', { sitekey: SITEKEY_DF, callback: () => {} }); };
  janela.turnstile = original;
  janela.onloadTurnstileCallback();
  assert.equal(devolvido, 'w1');
  assert.equal(janela.turnstile, original);
  assert.equal(janela.__dfTurnstile.length, 1);
  assert.equal(typeof janela.__dfTurnstile[0].callback, 'function');
});
