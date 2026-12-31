import test from 'node:test';
import assert from 'node:assert/strict';
import { mkdtemp, readFile, rm } from 'node:fs/promises';
import { join } from 'node:path';
import { tmpdir } from 'node:os';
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

const semEspera = async () => {};
const navFalso = (telas) => {
  const fechadas = [];
  let i = 0;
  const page = {
    observarNavegacao: async () => {},
    usarAgenteNoHost: async () => new AbortController().signal,
    goto: async () => {}, close: async () => fechadas.push('page'),
    lerUrl: async () => telas[Math.min(i, telas.length - 1)].url,
    content: async () => telas[Math.min(i++, telas.length - 1)].html ?? '',
    cookiesDe: async (urls) => [{ name: 'certidao_session', value: 'v', domain: new URL(urls[0]).hostname }],
  };
  return { fechadas, page, conectar: async () => ({ newPage: async () => page, disconnect: async () => fechadas.push('nav') }) };
};

test('Login Único → relogin → portal autenticado → importa só os cookies do host', { timeout: 20000 }, async () => {
  const f = navFalso([{ url: 'https://sso.acesso.gov.br/login' }, { url: 'https://certidoes.tjsp.jus.br/x', html: '<a href="/logout">' }]);
  const importados = [];
  const r = await relogar('tjsp', { conectar: f.conectar, esperar: semEspera, relogin: async () => ({ ok: true }), importar: async (c) => { importados.push(c); return { estado: 'SUCESSO', sessao: { expiraEm: 'e' } }; } });
  assert.equal(r.ok, true);
  assert.equal(importados[0][0].domain, 'certidoes.tjsp.jus.br');
  assert.deepEqual(f.fechadas, ['page', 'nav']);
});

test('sem relogin ligado, para no Login Único sem gastar', { timeout: 20000 }, async () => {
  const f = navFalso([{ url: 'https://sso.acesso.gov.br/login' }]);
  const r = await relogar('tjsc', { conectar: f.conectar, esperar: semEspera, relogin: null, importar: async () => assert.fail('não importa') });
  assert.equal(r.ok, false);
  assert.match(r.motivo, /sem relogin/);
});

test('TJMS entra no vigia (21/11/2026): mesmo portal de certidões', async () => {
  const { TRIBUNAIS, entradaDe } = await import('../ferramentas/eproc-certidoes-relogar.mjs');
  assert.deepEqual([...TRIBUNAIS], ['tjsp', 'tjsc', 'tjms']);
  assert.equal(entradaDe('tjms'), 'https://certidoes.tjms.jus.br/login');
});

const login = { url: 'https://sso.acesso.gov.br/login?state=privado&nonce=secreto' };

test('instala o agente antes de abrir o TJSP e deixa TJMS e TJSC sem interceptação', async () => {
  for (const uf of ['tjsp', 'tjms', 'tjsc']) {
    const f = navFalso([login]);
    const eventos = [];
    f.page.usarAgenteNoHost = async (host, agente) => {
      eventos.push([host, agente]);
      return new AbortController().signal;
    };
    f.page.goto = async url => eventos.push(url);
    const r = await relogar(uf, { conectar: f.conectar, relogin: null, esperar: semEspera });
    assert.deepEqual(eventos, uf === 'tjsp' ? [['certidoes.tjsp.jus.br', 'GuzzleHttp/7'], entradaDe(uf)] : [entradaDe(uf)]);
    assert.equal(r.chegouGovbr, true);
    assert.match(r.motivo, /sem relogin/);
  }
});

test('conexão cortada registra o host e o erro do Chrome de imediato, sem URL, state ou nonce', async () => {
  const f = navFalso([login]);
  f.page.goto = async () => {
    throw Object.assign(Error(login.url), { code: 'CDP_NAVEGACAO', erroChrome: 'net::ERR_EMPTY_RESPONSE' });
  };
  const r = await relogar('tjsp', { conectar: f.conectar, esperar: () => assert.fail('não precisa esperar') });
  assert.equal(r.ok, false);
  assert.equal(r.chegouGovbr, false);
  assert.equal(r.relogin, null);
  assert.match(r.motivo, /certidoes\.tjsp\.jus\.br.*net::ERR_EMPTY_RESPONSE/);
  assert.doesNotMatch(JSON.stringify(r), /state|privado|nonce|secreto|\?/);
  assert.deepEqual(f.fechadas, ['page', 'nav']);
});

test('falha da interceptação na volta do gov.br impede a importação e explica o motivo', async () => {
  const f = navFalso([login, { url: entradaDe('tjsp'), html: '<a href="/logout">' }]);
  const controle = new AbortController();
  f.page.usarAgenteNoHost = async () => controle.signal;
  let importacoes = 0;
  const r = await relogar('tjsp', {
    conectar: f.conectar, esperar: semEspera,
    relogin: async () => {
      controle.abort(Object.assign(Error('Falha de interceptação CDP (Fetch.continueRequest)'), { code: 'CDP_INTERCEPCAO' }));
      return { ok: true, onde: login.url, motivo: 'retornou por ' + login.url };
    },
    importar: async () => { importacoes++; return { estado: 'SUCESSO' }; },
  });
  assert.equal(r.ok, false);
  assert.equal(importacoes, 0);
  assert.equal(r.chegouGovbr, true);
  assert.match(r.motivo, /certidoes\.tjsp\.jus\.br.*intercepta.*Fetch\.continueRequest/i);
  assert.doesNotMatch(JSON.stringify(r), /state|privado|nonce|secreto|\?/);
  assert.deepEqual(f.fechadas, ['page', 'nav']);
});

test('três falhas antes do gov.br espaçam apenas aquele tribunal, com batimento em cada ciclo', async (t) => {
  const { criarCiclo } = await import('../ferramentas/eproc-certidoes-relogar.mjs');
  const dir = await mkdtemp(join(tmpdir(), 'vigia-eproc-'));
  t.after(() => rm(dir, { recursive: true, force: true }));
  const status = join(dir, 'status.json');
  const tentativas = { tjsp: 0, tjsc: 0, tjms: 0 };
  const avisos = [];
  let minuto = 0;
  const agora = () => Date.UTC(2026, 11, 21, 12, minuto);
  const ciclo = criarCiclo({
    esperar: semEspera,
    conectar: async () => {
      const f = navFalso([login]);
      f.page.goto = async (url) => {
        const uf = new URL(url).hostname.split('.')[1];
        tentativas[uf]++;
        if (uf === 'tjsp' && minuto !== 70) throw Error('Falha ' + login.url);
      };
      return f.conectar();
    },
    relogin: async () => ({ ok: false, motivo: 'FREIO_INTERVALO_MINIMO' }),
  }, {
    agora, status, registrar: async (_, r) => avisos.push(r),
    manter: async uf => uf === 'tjsp' && minuto === 90 ? { estado: 'SUCESSO' } : { codigo: 'SESSAO_EXPIRADA' },
  });
  const conferir = async (min, sp) => {
    minuto = min;
    await ciclo();
    const batimento = JSON.parse(await readFile(status, 'utf8'));
    assert.equal(batimento.ts, new Date(agora()).toISOString());
    assert.equal(batimento.ok, true);
    assert.equal(batimento.tribunais.tjsp, min === 90 ? 'VIVA' : 'CAIDA');
    assert.equal(tentativas.tjsp, sp, 'tentativas de SP no minuto ' + min);
  };
  await conferir(0, 1);
  await conferir(5, 2);
  await conferir(10, 3);
  await conferir(15, 3);
  await conferir(39, 3);
  await conferir(40, 4); // ainda falha e espera mais meia hora
  await conferir(69, 4);
  await conferir(70, 5); // chegou ao gov.br, mesmo com o freio de gasto
  await conferir(75, 6);
  await conferir(80, 7);
  await conferir(85, 8);
  await conferir(90, 8); // manutenção achou sessão viva e limpou a espera
  await conferir(95, 9);
  assert.deepEqual(tentativas, { tjsp: 9, tjsc: 13, tjms: 13 });
  assert.doesNotMatch(JSON.stringify(avisos), /state|privado|nonce|secreto|\?/);
});

test('passagem instantânea pelo gov.br não entra nas falhas de abertura do portal', async () => {
  const f = navFalso([login]);
  let registrar;
  f.page.observarNavegacao = async fn => { registrar = fn; };
  f.page.goto = async () => {
    registrar('sso.acesso.gov.br');
    registrar('certidoes.tjsp.jus.br', 'net::ERR_CONNECTION_RESET');
  };
  const r = await relogar('tjsp', { conectar: f.conectar, esperar: semEspera });
  assert.equal(r.chegouGovbr, true);
  assert.equal(r.relogin, null);
  assert.match(r.motivo, /certidoes\.tjsp\.jus\.br.*net::ERR_CONNECTION_RESET/);
});

test('um erro bruto do Chrome também fica restrito ao host e ao código de rede', async () => {
  const f = navFalso([login]);
  f.page.goto = async () => { throw Error('net::ERR_CONNECTION_CLOSED at ' + login.url); };
  const r = await relogar('tjms', { conectar: f.conectar, esperar: semEspera });
  assert.match(r.motivo, /certidoes\.tjms\.jus\.br.*net::ERR_CONNECTION_CLOSED/);
  assert.doesNotMatch(JSON.stringify(r), /state|privado|nonce|secreto|\?/);
});
