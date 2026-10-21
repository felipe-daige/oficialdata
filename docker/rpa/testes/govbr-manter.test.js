import assert from 'node:assert/strict';
import { test } from 'node:test';

// Só a lógica pura: nenhum navegador, nenhuma chamada à origem.
const { proximoPasso, alvosManteveis, resumirManter, montarRelato, manterRodada, deveRelogar, RELOGIN_MAXIMO_DIA } = await import('../ferramentas/govbr-manter.mjs');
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
  assert.deepEqual(proximoPasso(ALVOS.jucees, 'OUTRO', zero, 0, 'simplifica.es.gov.br'), { ir: 'depois' });
  assert.deepEqual(proximoPasso(ALVOS.jucees, 'OUTRO', zero, 0, 'simplifica.es.gov.br.exemplo.test'), { esperar: true });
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

test('PDPJ participa do keep-alive e do mesmo relato sem expor URL ou tokens', () => {
  assert.deepEqual(alvosManteveis('pdpj'), ['pdpjprocessos', 'pdpjseeu']);
  assert.deepEqual(montarRelato([
    { alvo: 'pdpjprocessos', estado: 'VIVO', onde: 'segredo' },
    { alvo: 'pdpjseeu', estado: 'INDEFINIDO', onde: 'segredo' },
  ]), { alvos: {
    pdpjprocessos: { estado: 'VIVO', reentrou: false },
    pdpjseeu: { estado: 'INDEFINIDO', reentrou: false },
  } });
});

test('erro de um alvo nao vira SEM_CHROME dos outros e o sinal chega por alvo', async () => {
  const sinais = [];
  await manterRodada({}, ['pdpjprocessos', 'pdpjseeu'], async (l) => sinais.push(...l), async (_b, alvo) => {
    if (alvo === 'pdpjprocessos') throw new Error('aba indisponivel');
    return { estado: 'VIVO' };
  });
  assert.deepEqual(sinais.map((l) => [l.alvo, l.estado]), [['pdpjprocessos', 'INDEFINIDO'], ['pdpjseeu', 'VIVO']]);
});

test('falha técnica registra código e operação sem vazar mensagem ou tokens', async () => {
  const sinais = [];
  await manterRodada({}, ['jucees'], async linhas => sinais.push(...linhas), async () => {
    throw Object.assign(Error('https://sso.test/?token=privado'), { code: 'CDP_TIMEOUT', operacao: 'goto' });
  });
  assert.equal(sinais[0].estado, 'INDEFINIDO');
  assert.equal(sinais[0].motivo, 'CDP_TIMEOUT');
  assert.equal(sinais[0].operacao, 'goto');
  assert.equal(JSON.stringify(sinais).includes('privado'), false);
});
test('pausa humana é distinta de falha técnica no sinal de manutenção', async () => {
  const sinais = [];
  await manterRodada({}, ['ccc'], async linhas => sinais.push(...linhas), async () => { throw Error('INTERVENCAO_HUMANA'); });
  assert.equal(sinais[0].estado, 'AGUARDANDO_INTERVENCAO_HUMANA');
  assert.equal(sinais[0].motivo, 'PAUSA_OPERACIONAL');
});

test('Chrome desconectado por varias rodadas continua relatando e pode recuperar', async () => {
  const sinais = [];
  const registrar = async (l) => sinais.push(...l);
  for (let i = 0; i < 4; i++) await manterRodada(null, ['pdpjprocessos'], registrar);
  await manterRodada({}, ['pdpjprocessos'], registrar, async () => ({ estado: 'VIVO' }));
  assert.deepEqual(sinais.map((l) => l.estado), ['SEM_CHROME', 'SEM_CHROME', 'SEM_CHROME', 'SEM_CHROME', 'VIVO']);
});

const caiu = [{ alvo: 'jucees', estado: 'CAIU' }, { alvo: 'jucemg', estado: 'CAIU' }];
const agora = Date.UTC(2026, 9, 5, 23, 0);

test('relogin: só para alvo relogável que caiu', () => {
  assert.equal(deveRelogar(caiu, ['jucees'], [], agora), true);
  assert.equal(deveRelogar(caiu, [], [], agora), false);
  assert.equal(deveRelogar([{ alvo: 'jucees', estado: 'VIVO' }, { alvo: 'jucemg', estado: 'CAIU' }], ['jucees'], [], agora), false);
  // Chrome fora do ar não é queda de sessão: relogar não resolve.
  assert.equal(deveRelogar([{ alvo: 'jucees', estado: 'SEM_CHROME' }], ['jucees'], [], agora), false);
});

test('relogin: no máximo 1 tentativa a cada 30 min', () => {
  assert.equal(deveRelogar(caiu, ['jucees'], [agora - 29 * 60000], agora), false);
  assert.equal(deveRelogar(caiu, ['jucees'], [agora - 31 * 60000], agora), true);
});

test('relogin: teto diário de tentativas (recusa do gov.br não vira torneira)', () => {
  const dia = Array.from({ length: RELOGIN_MAXIMO_DIA }, (_, i) => agora - (i + 1) * 60 * 60000);
  assert.equal(deveRelogar(caiu, ['jucees'], dia, agora), false);
  assert.equal(deveRelogar(caiu, ['jucees'], dia.slice(1), agora), true);
});
