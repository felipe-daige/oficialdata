import assert from 'node:assert/strict';
import { test } from 'node:test';

// Só a lógica pura: nenhum navegador, nenhuma chamada à origem.
const { proximoPasso, alvosManteveis, resumirManter, montarRelato } = await import('../ferramentas/govbr-manter.mjs');
const { ALVOS } = await import('../ferramentas/govbr-encadear.mjs');

const zero = { broker: 0, entrada: 0, depois: 0 };

test('autenticado encerra a visita como VIVO', () => {
  assert.deepEqual(proximoPasso(ALVOS.jucees, 'AUTENTICADO', zero, 0), { fim: 'VIVO' });
});

test('Keycloak com botao gov.br: segue o broker uma vez (reentrada silenciosa)', () => {
  assert.deepEqual(proximoPasso(ALVOS.jucemg, 'BROKER', zero, 0), { ir: 'broker' });
  // Já seguiu e voltou ao Keycloak: não fica em laço.
  assert.deepEqual(proximoPasso(ALVOS.jucemg, 'BROKER', { ...zero, broker: 1 }, 0), { fim: 'CAIU' });
});

test('tela de login do proprio alvo: reabre pela entrada, que dispara o SSO', () => {
  assert.deepEqual(proximoPasso(ALVOS.jucees, 'LOGIN', zero, 0), { ir: 'entrada' });
  assert.deepEqual(proximoPasso(ALVOS.jucees, 'LOGIN', { ...zero, entrada: 1 }, 0), { fim: 'CAIU' });
});

test('Sigfacil que volta para /home: vai para a aplicacao pelo depois', () => {
  assert.deepEqual(proximoPasso(ALVOS.jucees, 'OUTRO', zero, 0, 'www.simplifica.es.gov.br'), { ir: 'depois' });
  // Host de outro lugar enquanto carrega: esperar, não navegar.
  assert.deepEqual(proximoPasso(ALVOS.jucees, 'OUTRO', zero, 0, 'sso.acesso.gov.br'), { esperar: true });
});

test('parado no gov.br: so humano resolve — CAIU depois de dar tempo ao SSO', () => {
  assert.deepEqual(proximoPasso(ALVOS.jucemg, 'GOVBR', zero, 5000), { esperar: true });
  assert.deepEqual(proximoPasso(ALVOS.jucemg, 'GOVBR', zero, 20000), { fim: 'CAIU' });
});

test('WAF e erro de rede nao sao sessao caida', () => {
  assert.deepEqual(proximoPasso(ALVOS.jucees, 'BLOQUEADO', zero, 0), { fim: 'BLOQUEADO' });
  assert.deepEqual(proximoPasso(ALVOS.jucees, 'ERRO_REDE', zero, 0), { fim: 'ERRO_REDE' });
});

test('eproc fica de fora: ja tem keep-alive HTTP proprio', () => {
  assert.deepEqual(alvosManteveis('jucees,jucemg'), ['jucees', 'jucemg']);
  assert.throws(() => alvosManteveis('tjsp,jucees'), /tjsp/);
  assert.equal(alvosManteveis('juntas').length, 19);
});

test('resumo por alvo: ultimo estado, desde quando vivo, e quantas reentradas', () => {
  const m = (min, alvo, estado, reentrou = false) => ({ ts: new Date(Date.UTC(2026, 8, 24, 10, min)).toISOString(), alvo, estado, reentrou });
  const r = resumirManter([m(0, 'jucees', 'VIVO'), m(0, 'jucemg', 'VIVO'), m(5, 'jucemg', 'VIVO', true), m(10, 'jucees', 'CAIU')]);
  assert.deepEqual(r.jucemg, { estado: 'VIVO', ultimaLeitura: '2026-09-24T10:05:00.000Z', vivoDesde: '2026-09-24T10:00:00.000Z', reentradas: 1, leituras: 2 });
  assert.equal(r.jucees.estado, 'CAIU');
  assert.equal(r.jucees.vivoDesde, null);
});

test('relato ao Laravel leva so estado e reentrada, por junta', () => {
  const corpo = montarRelato([
    { ts: 'x', alvo: 'jucees', estado: 'VIVO', reentrou: false, onde: 'www.simplifica.es.gov.br/certidao-online/' },
    { ts: 'x', alvo: 'jucemg', estado: 'CAIU', reentrou: true, onde: 'sso.acesso.gov.br/login' },
  ]);
  assert.deepEqual(corpo, { alvos: { jucees: { estado: 'VIVO', reentrou: false }, jucemg: { estado: 'CAIU', reentrou: true } } });
  assert.ok(!JSON.stringify(corpo).includes('acesso.gov.br'));
});

test('relato ao Laravel leva juntas e ccc; alvo que o Laravel nao vigia fica de fora (senao 422)', () => {
  const corpo = montarRelato([
    { ts: 'x', alvo: 'jucees', estado: 'VIVO', reentrou: false },
    { ts: 'x', alvo: 'ccc', estado: 'CAIU', reentrou: false },
    { ts: 'x', alvo: 'tjsp', estado: 'VIVO', reentrou: false },
  ]);
  assert.deepEqual(corpo, { alvos: { jucees: { estado: 'VIVO', reentrou: false }, ccc: { estado: 'CAIU', reentrou: false } } });
});
