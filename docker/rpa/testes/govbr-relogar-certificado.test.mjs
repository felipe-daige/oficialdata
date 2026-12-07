import assert from 'node:assert/strict';
import { test } from 'node:test';
import { vistoriar, classificar, relogar, RELOGAVEIS, solverPodeTentarDeNovo } from '../ferramentas/govbr-relogar-certificado.mjs';

test('vistoria recusa antes de qualquer gasto e diz exatamente o que falta', () => {
  assert.deepEqual(vistoriar({ alvo: 'jucees', perfil: '/p', chave2c: 'k' }),
    { pronto: true, faltas: [], entrada: 'https://www.simplifica.es.gov.br/certidao-online/login' });
  // Sem chave: a falta é nomeada, não um erro genérico.
  assert.equal(vistoriar({ alvo: 'jucees', perfil: '/p', chave2c: '' }).faltas.some(f => /TWOCAPTCHA_KEY/.test(f)), true);
  // 🔴 Sem perfil não há conexão possível: o Chrome que o gov.br aceita logar NÃO tem a porta de
  // automação, então conectar por porta é impossível por construção, não por preferência.
  assert.equal(vistoriar({ alvo: 'jucees', perfil: null, chave2c: 'k' }).faltas.some(f => /perfil/.test(f)), true);
  assert.equal(vistoriar({ alvo: 'inventado', perfil: '/p', chave2c: 'k' }).pronto, false);
});

test('MTE está entre os alvos: é o único destes com fonte consumidora em produção', () => {
  assert.deepEqual(RELOGAVEIS, ['jucees', 'jucese', 'mte', 'pdpjprocessos']); // PDPJ desde 19/11/2026
  assert.match(vistoriar({ alvo: 'mte', perfil: '/p', chave2c: 'k' }).entrada, /eprocesso\.sit\.trabalho\.gov\.br/);
});

test('sem --autorizado NÃO conecta, NÃO chama solver e NÃO gasta', async () => {
  // Se encostasse em rede ou Chrome, estes dois estourariam o teste.
  const fetchOriginal = globalThis.fetch;
  globalThis.fetch = () => { throw new Error('a ferramenta NAO pode tocar a rede sem autorizacao'); };
  try {
    const r = await relogar({ perfil: '/perfil/que/nao/existe', alvo: 'jucees', chave2c: 'k', autorizado: false });
    assert.equal(r.ok, false);
    assert.equal(r.custoEstimadoBrl, 0);
    assert.equal(r.rodadas, 0);
    assert.match(r.motivo, /SEM_AUTORIZACAO_DE_GASTO/);
  } finally { globalThis.fetch = fetchOriginal; }
});

test('a vistoria vem ANTES da autorização: falta de chave não é mascarada pelo gate de gasto', async () => {
  await assert.rejects(
    relogar({ perfil: '/p', alvo: 'jucees', chave2c: '', autorizado: true }),
    /TWOCAPTCHA_KEY/,
  );
});

test('o solver só CLASSIFICA: recebe imagem e devolve índices, nunca credencial', async () => {
  const vistos = [];
  const buscar = async (url, opcoes) => {
    const corpo = JSON.parse(opcoes.body);
    vistos.push({ url, corpo });
    if (/createTask/.test(url)) return { json: async () => ({ taskId: 7 }) };
    return { json: async () => ({ status: 'ready', solution: { click: [1, 5, '9', 42, 0] } }) };
  };
  const cliques = await classificar('CHAVE', 'BASE64DAGRADE', 'clique nos barcos', null, buscar);
  // Índices fora de 1..9 são descartados: ladrilho 42 não existe numa grade 3x3.
  assert.deepEqual(cliques, [1, 5, 9]);
  const criar = vistos.find(v => /createTask/.test(v.url));
  assert.equal(criar.corpo.task.type, 'GridTask');
  assert.equal(criar.corpo.task.rows, 3);
  assert.equal(criar.corpo.task.columns, 3);
  assert.equal(criar.corpo.task.body, 'BASE64DAGRADE');
  // 🔴 O que NÃO vai: nada de certificado, senha, cookie ou token. Só a imagem e a instrução.
  const serializado = JSON.stringify(vistos);
  for (const proibido of ['certificad', 'senha', 'cookie', 'token', 'nssdb', '63112970000107']) {
    assert.equal(serializado.toLowerCase().includes(proibido), false, `vazou "${proibido}" para o solver`);
  }
});

test('nenhum caminho usa a API HTTP /json/*: ela é 404 em Chrome sem a porta de automação', async () => {
  const bruto = await (await import('node:fs/promises')).readFile(
    new URL('../ferramentas/govbr-relogar-certificado.mjs', import.meta.url), 'utf8');
  // Tira comentários: o docblock CITA `/json/list` para explicar por que ele saiu, e citar não é usar.
  const fonte = bruto.replace(/\/\*[\s\S]*?\*\//g, '').replace(/^\s*\/\/.*$/gm, '');
  assert.equal(/\/json\/(list|version|new|close)/.test(fonte), false, 'ainda USA a API HTTP');
  assert.equal(/127\.0\.0\.1/.test(fonte), false, 'ainda fala com o endpoint HTTP local');
  // E a conexão é pelo perfil, que é a rota consentida por WebSocket.
  assert.match(fonte, /conectarPorPerfil/);
});

// 20/11/2026: uma aspa sem escape no seletor do "novo desafio" quebrou o JS enviado ao iframe e as
// seis rodadas falharam com "Expressão CDP falhou". O texto que vai ao navegador precisa compilar.
test('a leitura do desafio (geo) é JavaScript válido', async () => {
  const { readFile } = await import('node:fs/promises');
  const fonte = await readFile(new URL('../ferramentas/govbr-relogar-certificado.mjs', import.meta.url), 'utf8');
  const m = fonte.match(GEO);
  assert.ok(m, 'expressão geo não encontrada');
  const js = (0, eval)('`' + m[1] + '`');
  assert.doesNotThrow(() => new Function(js));
});

const GEO = /const lerGeo = \(\) => f\.avaliar\(`([\s\S]*?)`\);/;

// 07/12/2026: depois de pedir outro desafio, o relogin do PDPJ fotografou a grade ainda recarregando e caiu em
// "Cannot take screenshot with 0 width". Elemento presente mas sem tamanho é "ainda não apareceu", não um retângulo.
test('a leitura do desafio devolve nulo para elemento ainda sem tamanho, e o retângulo quando já tem', async () => {
  const { readFile } = await import('node:fs/promises');
  const fonte = await readFile(new URL('../ferramentas/govbr-relogar-certificado.mjs', import.meta.url), 'utf8');
  const js = (0, eval)('`' + fonte.match(GEO)[1] + '`');
  const caixa = (w, h = w) => ({ getBoundingClientRect: () => ({ x: 1, y: 2, width: w, height: h }), innerText: 'barcos' });
  const ler = (gradeW, refW) => {
    const doc = {
      querySelector: (sel) => ({ '.prompt-text': caixa(10), '.task-grid': caixa(gradeW), '.challenge-example .image-wrapper': caixa(refW),
        '.button-submit': caixa(20), '.refresh.button,.refresh': caixa(20) })[sel] ?? null,
      querySelectorAll: (sel) => (sel === '.task-image' ? Array.from({ length: 9 }, () => caixa(50)) : []),
    };
    return new Function('document', 'getComputedStyle', `return ${js}`)(doc, () => ({ backgroundImage: '' }));
  };
  const recarregando = ler(0, 0);
  assert.equal(recarregando.grade, null);
  assert.equal(recarregando.ref, null);
  const pronta = ler(300, 100);
  assert.deepEqual(pronta.grade, { x: 1, y: 2, w: 300, h: 300 });
  assert.equal(pronta.tiles.length, 9);
});

test('captcha recusado pelo gov.br: nova volta com as rodadas que sobraram, sem estourar a reserva', async () => {
  const { entrarPeloCertificado } = await import('../ferramentas/govbr-relogar-certificado.mjs');
  const pedidas = [];
  const respostas = [
    { ok: false, rodadas: 2, custoEstimadoBrl: 0.04, motivo: 'nenhum desafio visível e ainda no gov.br: Captcha. Tente novamente. (FERL0010000)' },
    { ok: true, rodadas: 1, custoEstimadoBrl: 0.02, motivo: null },
  ];
  const r = await entrarPeloCertificado({ rodadasMax: 6, entrarUmaVez: async (o) => { pedidas.push(o.rodadasMax); return respostas.shift(); } });
  assert.equal(r.ok, true); assert.equal(r.rodadas, 3); assert.equal(r.custoEstimadoBrl, 0.06);
  assert.deepEqual(pedidas, [6, 4]);
});

test('outro erro não repete a volta', async () => {
  const { entrarPeloCertificado } = await import('../ferramentas/govbr-relogar-certificado.mjs');
  let n = 0;
  const r = await entrarPeloCertificado({ entrarUmaVez: async () => { n++; return { ok: false, rodadas: 1, custoEstimadoBrl: 0.02, motivo: 'gov.br não liberou' }; } });
  assert.equal(n, 1); assert.equal(r.ok, false);
});

// 07/12/2026: o 2Captcha devolveu uma página HTML no meio do relogin do CCC e do JUCEMG ("Unexpected token '<'"), e o
// erro de leitura derrubava o login inteiro em vez de só pedir outro desafio.
const html = { status: 502, json: async () => { throw new SyntaxError('Unexpected token \'<\', "<!DOCTYPE "... is not valid JSON'); } };

test('solver: página no lugar da resposta ao criar a tarefa vira falha recuperável, não erro de leitura', async () => {
  const buscar = async () => html;
  await assert.rejects(classificar('CHAVE', 'G', 'barcos', null, buscar), (e) => {
    assert.match(e.message, /RESPOSTA_INVALIDA/);
    assert.match(e.message, /HTTP 502/);
    assert.equal(solverPodeTentarDeNovo(e), true);
    return true;
  });
});

test('solver: página no meio da espera não perde a tarefa já paga; a consulta seguinte responde', async () => {
  let consultas = 0;
  const buscar = async (url) => {
    if (/createTask/.test(url)) return { json: async () => ({ taskId: 7 }) };
    consultas++;
    return consultas === 1 ? html : { json: async () => ({ status: 'ready', solution: { click: [2, 4] } }) };
  };
  assert.deepEqual(await classificar('CHAVE', 'G', 'barcos', null, buscar), [2, 4]);
  assert.equal(consultas, 2);
});

test('solver: só "não resolveu" e resposta inválida pedem outro desafio; o resto encerra', () => {
  assert.equal(solverPodeTentarDeNovo(new Error('2captcha ERROR_CAPTCHA_UNSOLVABLE')), true);
  assert.equal(solverPodeTentarDeNovo(new Error('2captcha createTask ERROR_ZERO_BALANCE')), false);
  assert.equal(solverPodeTentarDeNovo(new Error('2captcha sem resposta em 90 s')), false);
});
