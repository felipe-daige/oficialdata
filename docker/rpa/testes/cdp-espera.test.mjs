import assert from 'node:assert/strict';
import { test } from 'node:test';
import { avaliarFuncao, esperarCondicao, esperarSeletor, existeSeletor, iframesSrc, buscarNaPagina }
  from '../ferramentas/cdp-espera.mjs';

/** Página de mentira: registra cada expressão e devolve o que o teste programar. */
const pagina = (respostas) => {
  const vistas = [];
  return {
    vistas,
    async avaliar(expressao) {
      vistas.push(expressao);
      const r = typeof respostas === 'function' ? respostas(expressao, vistas.length) : respostas;
      if (r instanceof Error) throw r;
      return r;
    },
  };
};

test('avaliarFuncao serializa função e argumento numa expressão única', async () => {
  const p = pagina(7);
  const r = await avaliarFuncao(p, ({ a, b }) => a + b, { a: 3, b: 4 });
  assert.equal(r, 7);
  assert.equal(p.vistas.length, 1);
  // O argumento precisa chegar como literal, não como referência a nome de fora da página.
  assert.match(p.vistas[0], /\{"a":3,"b":4\}/);
  assert.equal(eval(p.vistas[0]), 7, 'a expressão gerada tem de ser avaliável e dar o mesmo valor');
});

test('avaliarFuncao sem argumento não injeta undefined', async () => {
  const p = pagina('ok');
  await avaliarFuncao(p, () => 'ok');
  assert.equal(eval(p.vistas[0]), 'ok');
});

test('avaliarFuncao recusa função que depende de closure', () => {
  const fora = 1;
  assert.throws(() => avaliarFuncao(pagina(1), () => fora, undefined, { proibirClosure: true }), /CLOSURE/);
});

test('esperarSeletor devolve ao aparecer e conta as tentativas', async () => {
  const p = pagina((_, n) => n >= 3);
  await esperarSeletor(p, '#cpf', { timeout: 5000, intervalo: 1 });
  assert.equal(p.vistas.length, 3);
  assert.match(p.vistas[0], /document\.querySelector\("#cpf"\)/);
});

test('esperarSeletor estoura o teto com o seletor no erro', async () => {
  const p = pagina(false);
  await assert.rejects(
    esperarSeletor(p, '#txtCpfCnpj', { timeout: 60, intervalo: 10 }),
    e => e.code === 'ESPERA_ESGOTADA' && /#txtCpfCnpj/.test(e.message),
  );
  assert.ok(p.vistas.length >= 2, 'tem de ter tentado mais de uma vez');
});

test('esperarCondicao aceita função e estoura com rótulo próprio', async () => {
  const p = pagina((_, n) => n >= 2);
  await esperarCondicao(p, () => document.readyState === 'complete', { timeout: 5000, intervalo: 1, rotulo: 'readyState' });
  assert.equal(p.vistas.length, 2);
  const q = pagina(false);
  await assert.rejects(
    esperarCondicao(q, () => false, { timeout: 40, intervalo: 10, rotulo: 'jQuery' }),
    e => e.code === 'ESPERA_ESGOTADA' && /jQuery/.test(e.message),
  );
});

test('erro da página durante a espera não aborta: a tentativa seguinte vale', async () => {
  // Durante navegação o Runtime.evaluate falha; isso é transitório, não veredito.
  const p = pagina((_, n) => (n === 1 ? new Error('Cannot find context') : true));
  await esperarSeletor(p, '#cpf', { timeout: 5000, intervalo: 1 });
  assert.equal(p.vistas.length, 2);
});

test('esperarSeletor propaga falha de CDP_TIMEOUT em vez de insistir', async () => {
  const p = pagina(() => Object.assign(new Error('Teto CDP Runtime.evaluate'), { code: 'CDP_TIMEOUT' }));
  await assert.rejects(esperarSeletor(p, '#cpf', { timeout: 5000, intervalo: 1 }), e => e.code === 'CDP_TIMEOUT');
  assert.equal(p.vistas.length, 1, 'teto de protocolo não se resolve tentando de novo');
});

test('existeSeletor é uma leitura só, sem laço', async () => {
  const p = pagina(false);
  assert.equal(await existeSeletor(p, '#cpf'), false);
  assert.equal(p.vistas.length, 1);
});

test('iframesSrc devolve os src do DOM, que é de onde sai o sitekey', async () => {
  const p = pagina(['https://www.google.com/recaptcha/api2/anchor?k=6LxAbC', 'about:blank']);
  const srcs = await iframesSrc(p);
  assert.deepEqual(srcs, ['https://www.google.com/recaptcha/api2/anchor?k=6LxAbC', 'about:blank']);
  assert.match(p.vistas[0], /querySelectorAll\("iframe"\)/);
});

test('buscarNaPagina traz status E corpo — o goto do cdp-cru não dá status', async () => {
  const p = pagina({ http: 404, corpo: 'nao encontrado' });
  const r = await buscarNaPagina(p, 'https://eproc1.tjto.jus.br/x', { timeout: 30000 });
  assert.deepEqual(r, { http: 404, corpo: 'nao encontrado' });
  assert.match(p.vistas[0], /"https:\/\/eproc1\.tjto\.jus\.br\/x"/);
  assert.match(p.vistas[0], /credentials:\s*'same-origin'|credentials:"same-origin"/, 'sem cookie a ficha volta deslogada');
});
