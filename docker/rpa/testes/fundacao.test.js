import assert from 'node:assert/strict';
import test from 'node:test';

import { ESTADO, CODIGO, FalhaRpa, comoFalha } from '../src/erros.js';
import { config } from '../src/config.js';
import { emFila, filaEstado } from '../src/fila.js';
import { estadoSessao } from '../src/sessao.js';
import { redigir } from '../src/log.js';

/**
 * Testes da fundação do container. Rodar:
  *   docker exec oficialdata-rpa-1 sh -c 'cd /app && node --test "testes/*.test.js"'
 *
 * Nenhum deles abre browser nem toca no portal — o portal é validado pelo canário, de graça.
 */
test('execução é SERIAL: duas tarefas na mesma conta não se sobrepõem', async () => {
  const eventos = [];
  const tarefa = (nome) => async () => {
    eventos.push(`${nome}:entrou`);
    await new Promise((r) => setTimeout(r, 25));
    eventos.push(`${nome}:saiu`);
  };

  await Promise.all([emFila('conta-a', 't', tarefa('a')), emFila('conta-a', 't', tarefa('b'))]);

  // Se houvesse sobreposição, apareceria "a:entrou, b:entrou, ..." — que é a sessão ASPX atropelada.
  assert.deepEqual(eventos, ['a:entrou', 'a:saiu', 'b:entrou', 'b:saiu']);
});

test('mutex por conta sobrevive a uma tarefa que explode', async () => {
  await assert.rejects(() => emFila('conta-b', 't', async () => { throw new Error('boom'); }));

  // A corrente não pode morrer na rejeição: se morresse, a conta ficaria travada para sempre.
  assert.equal(await emFila('conta-b', 't', async () => 'vivo'), 'vivo');
});

test('conta "cndt" roda em PARALELO consigo mesma — lane própria, sem mutex por conta', async () => {
  const eventos = [];
  const tarefa = (nome) => async () => {
    eventos.push(`${nome}:entrou`);
    await new Promise((r) => setTimeout(r, 25));
    eventos.push(`${nome}:saiu`);
  };

  await Promise.all([emFila('cndt', 't', tarefa('a')), emFila('cndt', 't', tarefa('b'))]);

  // A CNDT é stateless por request (contexto isolado, JSF próprio) — as duas se sobrepõem de
  // propósito. Se serializasse como as demais contas, sairia ['a:entrou','a:saiu','b:entrou',...].
  assert.deepEqual(eventos, ['a:entrou', 'b:entrou', 'a:saiu', 'b:saiu']);
});

test('lane CNDT respeita o teto de concorrência (default 2): a 3ª espera', async () => {
  const capacidade = Math.max(1, config.cndt.concorrencia);
  let emVoo = 0;
  let pico = 0;

  const tarefa = async () => {
    emVoo += 1;
    pico = Math.max(pico, emVoo);
    await new Promise((r) => setTimeout(r, 20));
    emVoo -= 1;
  };

  await Promise.all(Array.from({ length: capacidade + 2 }, () => emFila('cndt', 't', tarefa)));

  assert.equal(pico, capacidade, `o pico de execuções simultâneas não pode passar de ${capacidade}`);
});

test('CNDT não disputa o semáforo serial: uma consulta ONR e uma CNDT se sobrepõem', async () => {
  const eventos = [];
  const tarefa = (nome) => async () => {
    eventos.push(`${nome}:entrou`);
    await new Promise((r) => setTimeout(r, 25));
    eventos.push(`${nome}:saiu`);
  };

  await Promise.all([emFila('conta-onr', 't', tarefa('onr')), emFila('cndt', 't', tarefa('cndt'))]);

  // Se a CNDT passasse pelo semáforo serial (1 vaga), a segunda a entrar esperaria a primeira sair.
  assert.deepEqual(eventos, ['onr:entrou', 'cndt:entrou', 'onr:saiu', 'cndt:saiu']);
});

test('filaEstado expõe a lane CNDT com capacidade e teto de RSS', () => {
  const estado = filaEstado();
  assert.equal(estado.cndtLane.capacidade, Math.max(1, config.cndt.concorrencia));
  assert.equal(estado.cndtLane.rssTetoMb, config.cndt.rssTetoMb);
  assert.equal(typeof estado.cndtLane.rssMb, 'number');
});

test('config.cndt: sessoesMax cobre a lane (não adianta 2 em voo com 1 sessão pendurável)', () => {
  assert.ok(config.cndt.concorrencia >= 1, 'a lane precisa de pelo menos 1 vaga');
  assert.ok(
    config.cndt.sessoesMax >= config.cndt.concorrencia,
    'sessoesMax tem de comportar ao menos uma sessão pendurada por vaga da lane',
  );
  assert.ok(config.cndt.rssTetoMb > 0, 'o teto de RSS precisa ser um número positivo de MB');
});

test('erro desconhecido vira FALHA classificada, nunca sucesso', () => {
  const f = comoFalha(new Error('qualquer coisa'));
  assert.equal(f.estado, ESTADO.FALHA);
  assert.equal(f.codigo, CODIGO.DESCONHECIDO);
  assert.equal(f.recuperavel, false);
});

test('timeout é reconhecido e marcado como recuperável', () => {
  assert.equal(comoFalha(new Error('Navigation timeout of 45000 ms exceeded')).codigo, CODIGO.TIMEOUT);
  assert.equal(comoFalha(new Error('Navigation timeout of 45000 ms exceeded')).recuperavel, true);
});

test('FalhaRpa serializa com estado FALHA sempre', () => {
  const json = new FalhaRpa(CODIGO.CAPTCHA_VISIVEL, 'apareceu').paraJson();
  assert.equal(json.estado, ESTADO.FALHA);
  assert.equal(json.codigo, CODIGO.CAPTCHA_VISIVEL);
  assert.equal(json.recuperavel, false);
});

test('sessão sem jar pede renovação', () => {
  const s = estadoSessao(null);
  assert.equal(s.viva, false);
  assert.equal(s.renovar, true);
});

/**
 * A janela do RI Digital é de 4 h e ROLANTE — medida em 2026-08-19 contra o `verify_token` da API
 * do PNB, que devolve o vencimento e o empurra a cada requisição. A suposição anterior era 20 min
 * (default do ASP.NET) e fazia o container relogar de 14 em 14 minutos sem necessidade — caro do
 * jeito que importa, porque cada login é uma chance de captcha.
 */
test('renovação é PROATIVA: sessão viva mas perto do fim já pede troca', () => {
  const agora = new Date('2026-08-19T03:30:00Z');
  const jar = {
    cookies: [{ name: 'ASP.NET_SessionId', value: 'x' }],
    renovadaEm: '2026-08-18T23:59:00Z', // 3h31 de 4h = 88% da janela
    expiraEm: '2026-08-19T03:59:00Z',
  };

  const s = estadoSessao(jar, agora);
  assert.equal(s.viva, true);
  assert.equal(s.renovar, true, 'descobrir a sessão morta no meio de um pedido pago é o que deixa órfão');
});

test('sessão no meio da janela de 4 h NÃO pede troca', () => {
  const agora = new Date('2026-08-19T01:00:00Z');
  const jar = {
    cookies: [{ name: 'ASP.NET_SessionId', value: 'x' }],
    renovadaEm: '2026-08-19T00:00:00Z', // 1h de 4h = 25%
    expiraEm: '2026-08-19T04:00:00Z',
  };

  // Relogar aqui seria trocar uma sessão boa por um risco de captcha.
  assert.equal(estadoSessao(jar, agora).renovar, false);
});

test('jar vazio nunca conta como sessão viva', () => {
  assert.equal(estadoSessao({ cookies: [], expiraEm: '2099-01-01T00:00:00Z' }).viva, false);
});

test('log redige senha, token e credencial em query string', () => {
  process.env.SEGREDO_DE_TESTE = '1';
  const saida = redigir({ senha: 'seja-o-que-for', url: 'https://x/y?token=abc123&uf=SP', nested: { password: 'p' } });

  assert.equal(saida.senha, '***');
  assert.equal(saida.nested.password, '***');
  assert.equal(saida.url, 'https://x/y?token=***&uf=SP');
});

test('log redige o JWT que o portal passa para app.onr.org.br (carrega CPF do titular)', () => {
  const url = 'https://app.onr.org.br/pesquisa-previa/protected?accessTokenRIDigital=eyJhbGciOi.PAYLOAD.SIG';
  assert.equal(redigir(url), 'https://app.onr.org.br/pesquisa-previa/protected?accessTokenRIDigital=***');
});
