import assert from 'node:assert/strict';
import { test } from 'node:test';
import { vistoriar, classificar, relogar, RELOGAVEIS } from '../ferramentas/govbr-relogar-certificado.mjs';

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
  assert.deepEqual(RELOGAVEIS, ['jucees', 'jucese', 'mte']);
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
