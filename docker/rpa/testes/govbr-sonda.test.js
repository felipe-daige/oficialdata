import assert from 'node:assert/strict';
import { test } from 'node:test';

// Só a lógica pura: nenhum navegador, nenhuma chamada ao gov.br.
const { classificarSonda, cookiesSemValor, resumir, comTeto } = await import('../ferramentas/govbr-sonda.mjs');

test('pagina da conta = sessao gov.br VIVA; tela de identificacao = MORTA', () => {
  assert.equal(classificarSonda('https://contas.acesso.gov.br/'), 'VIVO');
  assert.equal(classificarSonda('https://contas.acesso.gov.br/privacidade'), 'VIVO');
  // Com login real a conta leva à área de serviços.
  assert.equal(classificarSonda('https://servicos.acesso.gov.br/'), 'VIVO');
  assert.equal(classificarSonda('https://sso.acesso.gov.br/login?client_id=contas.acesso.gov.br'), 'MORTO');
  // Carregando, erro de rede ou outro host: não conclui nada.
  assert.equal(classificarSonda('https://sso.acesso.gov.br/authorize?x=1'), 'INDEFINIDO');
  assert.equal(classificarSonda('chrome-error://chromewebdata/'), 'INDEFINIDO');
  assert.equal(classificarSonda('lixo'), 'INDEFINIDO');
});

test('cookies do gov.br saem so com nome, dominio e validade — nunca o valor', () => {
  const agora = Date.UTC(2026, 8, 23, 12, 0, 0) / 1000;
  const saida = cookiesSemValor([
    { name: 'Session_Gov_Br_Prod', value: 'SEGREDO', domain: 'sso.acesso.gov.br', expires: -1 },
    { name: 'lembrar', value: 'SEGREDO', domain: '.acesso.gov.br', expires: agora + 3600 },
    { name: 'certidao_session', value: 'SEGREDO', domain: 'certidoes.tjsp.jus.br', expires: agora },
  ]);
  assert.deepEqual(saida, [
    { nome: 'Session_Gov_Br_Prod', dominio: 'sso.acesso.gov.br', expira: 'sessao' },
    { nome: 'lembrar', dominio: '.acesso.gov.br', expira: '2026-09-23T13:00:00.000Z' },
  ]);
  assert.ok(!JSON.stringify(saida).includes('SEGREDO'));
});

test('resumo mede quanto a sessao viveu, e so declara morte com 2 leituras seguidas', () => {
  const m = (min, estado) => ({ ts: new Date(Date.UTC(2026, 8, 23, 10, min)).toISOString(), estado });
  assert.deepEqual(resumir([m(0, 'VIVO'), m(10, 'VIVO'), m(20, 'INDEFINIDO'), m(30, 'VIVO')]), {
    leituras: 4, estado: 'VIVO', primeiraVivo: '2026-09-23T10:00:00.000Z', ultimaVivo: '2026-09-23T10:30:00.000Z',
    morteConfirmada: null, viveuMinutos: 30,
  });
  // Um MORTO isolado (instabilidade) não é morte.
  assert.equal(resumir([m(0, 'VIVO'), m(10, 'MORTO'), m(20, 'VIVO')]).morteConfirmada, null);
  const morto = resumir([m(0, 'VIVO'), m(10, 'VIVO'), m(20, 'MORTO'), m(30, 'MORTO')]);
  assert.equal(morto.estado, 'MORTO');
  assert.equal(morto.morteConfirmada, '2026-09-23T10:20:00.000Z');
  // Viveu ATÉ a última leitura boa; a morte está entre ela e a primeira ruim.
  assert.equal(morto.viveuMinutos, 10);
});

test('resumo sem leituras nao inventa numero', () => {
  assert.deepEqual(resumir([]), { leituras: 0, estado: 'SEM_DADOS', primeiraVivo: null, ultimaVivo: null, morteConfirmada: null, viveuMinutos: null });
});

test('leitura que nao volta vira a reserva no teto, sem travar o laco', async () => {
  const nunca = new Promise(() => {});
  assert.deepEqual(await comTeto(nunca, 20, { estado: 'TRAVADA' }), { estado: 'TRAVADA' });
  assert.equal(await comTeto(Promise.resolve('ok'), 1000, 'reserva'), 'ok');
});
