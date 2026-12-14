import assert from 'node:assert/strict';
import { test } from 'node:test';

const { garantirSessao } = await import('../ferramentas/govbr-garantir-sessao.mjs');

const alvo = {
  familia: 'teste', host: 'portal.exemplo.gov.br', entrada: 'https://portal.exemplo.gov.br/entrar',
  autenticado: (caminho) => caminho === '/painel',
};
// Página falsa: cada `goto`/relogin empurra a URL seguinte do roteiro.
const pagina = (roteiro) => {
  let url = 'about:blank';
  return {
    visitas: [],
    goto: async function (u) { this.visitas.push(u); url = roteiro[u] ?? u; },
    lerUrl: async () => url,
    content: async () => '',
    ir: (u) => { url = u; },
  };
};
const rapido = { dormir: async () => {} };

test('já logado: não reloga', async () => {
  const p = pagina({ 'https://portal.exemplo.gov.br/entrar': 'https://portal.exemplo.gov.br/painel' });
  let chamadas = 0;
  const r = await garantirSessao(p, { alvo, relogin: async () => { chamadas++; return { ok: true }; }, ...rapido });
  assert.equal(r.ok, true); assert.equal(r.relogou, false); assert.equal(chamadas, 0);
});

test('caiu no Login Único: reloga uma vez e confirma no portal', async () => {
  const p = pagina({ 'https://portal.exemplo.gov.br/entrar': 'https://sso.acesso.gov.br/login?client_id=x' });
  const r = await garantirSessao(p, { alvo, ...rapido,
    relogin: async (pg) => { pg.ir('https://portal.exemplo.gov.br/painel'); return { ok: true, rodadas: 1 }; } });
  assert.equal(r.ok, true); assert.equal(r.relogou, true);
});

test('relogin falhou: devolve o motivo, sem segunda tentativa', async () => {
  const p = pagina({ 'https://portal.exemplo.gov.br/entrar': 'https://sso.acesso.gov.br/login' });
  let chamadas = 0;
  const r = await garantirSessao(p, { alvo, ...rapido, relogin: async () => { chamadas++; return { ok: false, motivo: 'freio' }; } });
  assert.equal(r.ok, false); assert.match(r.motivo, /freio/); assert.equal(chamadas, 1);
});

test('sem relogin ligado: não fica preso no Login Único', async () => {
  const p = pagina({ 'https://portal.exemplo.gov.br/entrar': 'https://sso.acesso.gov.br/login' });
  const r = await garantirSessao(p, { alvo, relogin: null, ...rapido });
  assert.equal(r.ok, false); assert.match(r.motivo, /sem relogin/);
});

test('portal com botão "entrar com gov.br": segue a entrada de login do alvo', async () => {
  const p = pagina({
    'https://portal.exemplo.gov.br/entrar': 'https://portal.exemplo.gov.br/login',
  });
  let n = 0;
  const r = await garantirSessao(p, { alvo, ...rapido, passos: 6,
    relogin: async () => ({ ok: true }),
    seguirLogin: async (pg) => { n++; pg.ir('https://portal.exemplo.gov.br/painel'); } });
  assert.equal(r.ok, true); assert.equal(n, 1);
});

test('nunca autentica: sai pelo teto de passos', async () => {
  const p = pagina({ 'https://portal.exemplo.gov.br/entrar': 'https://portal.exemplo.gov.br/outra' });
  const r = await garantirSessao(p, { alvo, relogin: async () => ({ ok: true }), ...rapido, passos: 3 });
  assert.equal(r.ok, false); assert.match(r.motivo, /não autenticou/);
});

test('seguirEm: tela que o detector lê como OUTRO pode seguir o login (SIGEF)', async () => {
  const p = pagina({ 'https://portal.exemplo.gov.br/entrar': 'https://portal.exemplo.gov.br/consulta' });
  let n = 0;
  const r = await garantirSessao(p, { alvo, ...rapido, passos: 6, seguirEm: ['LOGIN', 'BROKER', 'OUTRO'],
    relogin: async (pg) => { pg.ir('https://portal.exemplo.gov.br/painel'); return { ok: true }; },
    seguirLogin: async (pg) => { n++; pg.ir('https://sso.acesso.gov.br/login'); } });
  assert.equal(r.ok, true); assert.equal(r.relogou, true); assert.equal(n, 1);
});

test('relogin dentro da lease: sem navegador explícito, a própria página vai no lugar (CCC, 06/12/2026)', async () => {
  // O CCC chama sem `nav` (a página da lease traz `alvos` e `sessaoDeIframe`); com `null` repassado, o relogin pelo
  // certificado caía em "Cannot read properties of null (reading 'alvos')" ao ver o desafio.
  const p = pagina({ 'https://portal.exemplo.gov.br/entrar': 'https://sso.acesso.gov.br/login' });
  let recebido = 'nada';
  const r = await garantirSessao(p, { alvo, ...rapido,
    relogin: async (pg, _rotulo, nav) => { recebido = nav; pg.ir('https://portal.exemplo.gov.br/painel'); return { ok: true }; } });
  assert.equal(r.ok, true);
  assert.equal(recebido, p);
});
