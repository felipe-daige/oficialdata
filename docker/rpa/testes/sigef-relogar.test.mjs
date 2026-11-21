import assert from 'node:assert/strict';
import { test } from 'node:test';

const { conferir, onde } = await import('../ferramentas/sigef-relogar.mjs');

// Aba falsa: `roteiro` é a sequência de URLs que `lerUrl` devolve depois do clique em "Entrar".
const montar = ({ roteiro, botao = true, aposRelogin = [] }) => {
  const eventos = [];
  let fila = [];
  const page = {
    goto: async () => {}, close: async () => eventos.push('close'),
    avaliar: async () => { fila = [...roteiro]; return botao; },
    lerUrl: async () => (fila.length > 1 ? fila.shift() : fila[0] ?? 'https://sigef.incra.gov.br/'),
    _apos: () => { fila = [...aposRelogin]; },
  };
  const nav = { newPage: async () => page, disconnect: async () => eventos.push('disconnect') };
  return { page, eventos, conectar: async () => nav };
};
const rapido = { dormir: async () => {}, passos: 5 };

test('onde: SIGEF, Login Único ou caminho', () => {
  assert.equal(onde('https://sigef.incra.gov.br/consultar/parcelas/'), 'SIGEF');
  assert.equal(onde('https://sso.acesso.gov.br/login?client_id=x'), 'LOGIN_UNICO');
  assert.equal(onde('https://sso.acesso.gov.br/authorize'), 'CAMINHO');
  assert.equal(onde('lixo'), 'CAMINHO');
});

test('sessão viva: Entrar volta ao SIGEF, sem relogin', async () => {
  const m = montar({ roteiro: ['https://sigef.incra.gov.br/'] });
  let chamou = false;
  const r = await conferir({ conectar: m.conectar, relogin: async () => { chamou = true; return { ok: true }; }, ...rapido });
  assert.equal(r.ok, true); assert.equal(r.relogou, false); assert.equal(chamou, false);
  assert.deepEqual(m.eventos, ['close', 'disconnect']);
});

test('sessão caída: Login Único → relogin → volta ao SIGEF', async () => {
  const m = montar({ roteiro: ['https://sso.acesso.gov.br/login'], aposRelogin: ['https://sigef.incra.gov.br/'] });
  const r = await conferir({ conectar: m.conectar, ...rapido, relogin: async (p) => { p._apos(); return { ok: true }; } });
  assert.equal(r.ok, true); assert.equal(r.relogou, true);
});

test('relogin recusado ou ausente: não ok, com motivo', async () => {
  const m = montar({ roteiro: ['https://sso.acesso.gov.br/login'] });
  const r = await conferir({ conectar: m.conectar, ...rapido, relogin: async () => ({ ok: false, motivo: 'FREIO_INTERVALO_MINIMO' }) });
  assert.equal(r.ok, false); assert.match(r.motivo, /FREIO/);
  const m2 = montar({ roteiro: ['https://sso.acesso.gov.br/login'] });
  assert.match((await conferir({ conectar: m2.conectar, relogin: null, ...rapido })).motivo, /sem relogin/);
});

test('sem o botão Entrar: não ok e fecha a aba', async () => {
  const m = montar({ roteiro: [], botao: false });
  const r = await conferir({ conectar: m.conectar, relogin: null, ...rapido });
  assert.equal(r.ok, false); assert.match(r.motivo, /Entrar/); assert.deepEqual(m.eventos, ['close', 'disconnect']);
});
