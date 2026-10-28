import test from 'node:test';
import assert from 'node:assert/strict';
import vm from 'node:vm';
import { lerSondaMteNoBrowser, sondarSessaoMte } from '../ferramentas/mte-atendente.mjs';

async function executar({ status = 200, type = 'basic', formulario = true, html = '', falhar = false } = {}) {
  const pedidos = [];
  const contexto = {
    AbortSignal: { timeout: ms => ({ ms }) },
    fetch: async (url, opcoes) => {
      pedidos.push({ url, opcoes });
      if (falhar) throw Error('url e credenciais privadas');
      return { status, type, text: async () => html };
    },
    DOMParser: class { parseFromString() { return { querySelector: () => formulario ? {} : null }; } },
  };
  const resultado = JSON.parse(JSON.stringify(await vm.runInNewContext(`(${lerSondaMteNoBrowser.toString()})()`, contexto)));
  return { resultado, pedidos };
}

test('renova por GET same-origin, sem seguir SSO, exportar HTML ou emitir', async () => {
  const { resultado, pedidos } = await executar({ html: 'privado window.dtExpiraMs = JSON.parse("63928026722000"); privado' });
  assert.equal(resultado.sessao, 'VIVA');
  assert.equal(resultado.prazoBruto, 63928026722000);
  assert.equal(pedidos.length, 1);
  assert.equal(pedidos[0].url, '/Certidao/Emitir');
  assert.equal(pedidos[0].opcoes.redirect, 'manual');
  assert.equal(pedidos[0].opcoes.credentials, 'same-origin');
  assert.equal(pedidos[0].opcoes.cache, 'no-store');
  assert.equal(pedidos[0].opcoes.body, undefined);
  assert.equal(JSON.stringify(resultado).includes('privado'), false);
});

test('HTML antigo ou HTTP 200 sem formulário nunca sustentam VIVA', async () => {
  assert.equal((await executar({ formulario: false })).resultado.motivo, 'FORMULARIO_AUSENTE');
  assert.equal((await executar({ type: 'opaqueredirect', status: 0 })).resultado.motivo, 'REDIRECIONAMENTO');
  assert.equal((await executar({ status: 401 })).resultado.sessao, 'EXPIRADA');
  for (const status of [403, 429, 500, 503]) assert.equal((await executar({ status })).resultado.sessao, 'SEM_CONEXAO');
  assert.deepEqual((await executar({ falhar: true })).resultado, { sessao: 'SEM_CONEXAO', motivo: 'REDE_OU_TIMEOUT', http: null });
});

test('prazo ausente não inventa renovação nem executa código da resposta', async () => {
  for (const html of ['', 'window.dtExpiraMs = roubarCookies()', 'window.dtExpiraMs = "99999999999999999"']) {
    const { resultado } = await executar({ html });
    assert.equal(resultado.sessao, 'VIVA');
    assert.equal(resultado.prazoBruto, null);
  }
});

test('sonda preserva aba same-origin e não navega login humano em outra origem', async () => {
  let navegacoes = 0, leituras = 0;
  const page = { goto: async () => { navegacoes++; }, avaliar: async expr => {
    if (expr === 'location.origin') return 'https://eprocesso.sit.trabalho.gov.br';
    leituras++; return { sessao: 'VIVA', motivo: 'FORMULARIO_CONFIRMADO', http: 200 };
  } };
  assert.equal((await sondarSessaoMte(page)).sessao, 'VIVA');
  assert.equal(navegacoes, 0); assert.equal(leituras, 1);
  page.avaliar = async () => 'https://sso.acesso.gov.br';
  assert.equal((await sondarSessaoMte(page)).motivo, 'FORA_DA_ORIGEM');
  assert.equal(navegacoes, 0);
});

test('aba própria vazia inicializa uma vez e resposta CDP ausente não vira VIVA', async () => {
  let vazia = true, navegacoes = 0;
  const page = { goto: async () => { vazia = false; navegacoes++; },
    avaliar: async expr => expr === 'location.origin' ? (vazia ? 'null' : 'https://eprocesso.sit.trabalho.gov.br') : undefined };
  await assert.rejects(sondarSessaoMte(page), /SONDA_INVALIDA/);
  assert.equal(navegacoes, 1);
});
