import test from 'node:test';
import assert from 'node:assert/strict';
import { etapa, entradaDe, precisaRelogar, relogar } from '../ferramentas/eproc-certidoes-relogar.mjs';

test('entrada só para os tribunais da lista', () => {
  assert.equal(entradaDe('tjsc'), 'https://certidoes.tjsc.jus.br/identificarSolicitante');
  assert.throws(() => entradaDe('tjrs'));
  assert.throws(() => entradaDe('evil.com/x'));
});

test('etapa: portal autenticado só com o link de logout do PRÓPRIO tribunal', () => {
  assert.equal(etapa('tjsp', 'https://certidoes.tjsp.jus.br/identificarSolicitante', '<a href="/logout">Sair</a>'), 'AUTENTICADO');
  assert.equal(etapa('tjsp', 'https://certidoes.tjsp.jus.br/identificarSolicitante', '<a href="/entrar">'), 'PORTAL');
  assert.equal(etapa('tjsp', 'https://certidoes.tjsc.jus.br/x', '<a href="/logout">'), 'OUTRO');
  assert.equal(etapa('tjsp', 'https://sso.acesso.gov.br/login?client_id=x', ''), 'LOGIN_UNICO');
  assert.equal(etapa('tjsp', 'https://certificado.sso.acesso.gov.br/login', ''), 'GOVBR');
  assert.equal(etapa('tjsp', 'lixo', ''), 'OUTRO');
});

test('reloga sem jar ou com sessão expirada; falha técnica não reloga', () => {
  assert.equal(precisaRelogar({ estado: 'SUCESSO', semSessao: true }), true);
  assert.equal(precisaRelogar({ estado: 'FALHA', codigo: 'SESSAO_EXPIRADA' }), true);
  assert.equal(precisaRelogar({ estado: 'SUCESSO', sessao: { expiraEm: 'x' } }), false);
  assert.equal(precisaRelogar({ estado: 'FALHA', codigo: 'TIMEOUT' }), false);
});

const navFalso = (telas) => {
  const fechadas = [];
  let i = 0;
  const page = {
    goto: async () => {}, close: async () => fechadas.push('page'),
    lerUrl: async () => telas[Math.min(i, telas.length - 1)].url,
    content: async () => telas[Math.min(i++, telas.length - 1)].html ?? '',
    cookiesDe: async (urls) => [{ name: 'certidao_session', value: 'v', domain: new URL(urls[0]).hostname }],
  };
  return { fechadas, conectar: async () => ({ newPage: async () => page, disconnect: async () => fechadas.push('nav') }) };
};

test('Login Único → relogin → portal autenticado → importa só os cookies do host', { timeout: 20000 }, async () => {
  const f = navFalso([{ url: 'https://sso.acesso.gov.br/login' }, { url: 'https://certidoes.tjsp.jus.br/x', html: '<a href="/logout">' }]);
  const importados = [];
  const r = await relogar('tjsp', { conectar: f.conectar, relogin: async () => ({ ok: true }), importar: async (c) => { importados.push(c); return { estado: 'SUCESSO', sessao: { expiraEm: 'e' } }; } });
  assert.equal(r.ok, true);
  assert.equal(importados[0][0].domain, 'certidoes.tjsp.jus.br');
  assert.deepEqual(f.fechadas, ['page', 'nav']);
});

test('sem relogin ligado, para no Login Único sem gastar', { timeout: 20000 }, async () => {
  const f = navFalso([{ url: 'https://sso.acesso.gov.br/login' }]);
  const r = await relogar('tjsc', { conectar: f.conectar, relogin: null, importar: async () => assert.fail('não importa') });
  assert.equal(r.ok, false);
  assert.match(r.motivo, /sem relogin/);
});

test('TJMS entra no vigia (21/11/2026): mesmo portal de certidões', async () => {
  const { TRIBUNAIS, entradaDe } = await import('../ferramentas/eproc-certidoes-relogar.mjs');
  assert.deepEqual([...TRIBUNAIS], ['tjsp', 'tjsc', 'tjms']);
  assert.equal(entradaDe('tjms'), 'https://certidoes.tjms.jus.br/login');
});
