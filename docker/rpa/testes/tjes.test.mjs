/** Contrato do nó TJES: o que o pedido aceita, o que a certidão diz e o que o servidor responde. */
import test from 'node:test';
import assert from 'node:assert/strict';

import { connect, createServer } from 'node:net';

import { NATUREZAS_1G, NATUREZAS_2G, classificarRecusa, ehQuedaDeTransporte, extrairCertidao, extrairImpedimento, validarPedido } from '../src/tjes/pedido.mjs';
import { criarServidor } from '../src/tjes/servidor.mjs';
import { abrirPonte, ehFundoDoChrome, proxyResidencial } from '../src/tjes/ponte.mjs';
import { ehCaptchaDeImagem, validarPedidoWaf } from '../src/tjes/aws-waf.mjs';

const PJ = { pessoa: 'PJ', documento: '63.112.970/0001-07', nome: 'F. D. D. SERVICOS LTDA', instancia: '1', natureza: '99' };
const PF = { pessoa: 'PF', documento: '00000000191', nome: 'Maria Aparecida Souza', nome_mae: 'Joana Souza', instancia: '1', natureza: '1' };

test('PJ válido normaliza documento e carrega o rótulo da natureza', () => {
  const p = validarPedido(PJ);
  assert.equal(p.documento, '63112970000107');
  assert.equal(p.razaoSocial, 'F. D. D. SERVICOS LTDA');
  assert.equal(p.naturezaAux, NATUREZAS_1G[99]);
});

test('PF manda só o PRIMEIRO nome, porque é o campo da origem', () => {
  const p = validarPedido(PF);
  assert.equal(p.primeiroNome, 'Maria');
  assert.equal(p.nome, 'Maria Aparecida Souza');
  assert.equal(p.mae, 'Joana Souza');
  assert.equal(p.pai, null);
});

test('PF sem nome da mãe é recusado antes de abrir navegador', () => {
  assert.equal(validarPedido({ ...PF, nome_mae: '   ' }), null);
});

test('natureza de 1º grau não vale no 2º — a origem só tem cível e criminal lá', () => {
  assert.equal(validarPedido({ ...PJ, instancia: '2', natureza: '99' }), null);
  assert.equal(validarPedido({ ...PJ, instancia: '2', natureza: '98' }), null);
  assert.equal(validarPedido({ ...PJ, instancia: '2', natureza: '5' }).naturezaAux, NATUREZAS_2G[5]);
});

test('documento com tamanho errado para o tipo de pessoa é recusado', () => {
  assert.equal(validarPedido({ ...PJ, documento: '63112970' }), null);
  assert.equal(validarPedido({ ...PF, documento: '63112970000107' }), null);
});

test('instância fora do par 1/2 é recusada', () => {
  assert.equal(validarPedido({ ...PJ, instancia: '3' }), null);
});

test('extrai número, emissão e validade do texto real da certidão', () => {
  const texto = `CERTIDÃO NEGATIVA DE PRIMEIRA INSTÂNCIA CÍVEL • CRIMINAL ✓ NADA CONSTA CERTIFICA que,
    consultando a base de dados (E-Jud, SIEP, PROJUDI e PJe-1G) até a presente data e hora, NADA CONSTA
    contra o solicitante. DADOS DA CERTIDÃO Razão Social F. D. D. SERVICOS LTDA CNPJ 63.112.970/0001-07
    Data de Expedição 05/11/2026 19:17:12 Validade 30 DIAS Nº da Certidão * 2026626306 * Válida até 05/12/2026`;
  const r = extrairCertidao(texto);
  assert.equal(r.numero, '2026626306');
  assert.equal(r.nada_consta, true);
  assert.equal(r.emitida_em, '2026-11-05');
  assert.equal(r.validade_dias, 30);
  assert.equal(r.validade_ate, '2026-12-05');
});

test('sem a frase, veredito fica NULO — ausência de "nada consta" não é "consta"', () => {
  const r = extrairCertidao('DADOS DA CERTIDÃO Nº da Certidão * 2026626999 * Data de Expedição 05/11/2026');
  assert.equal(r.nada_consta, null);
  assert.equal(r.numero, '2026626999');
});

test('tráfego de fundo do Chrome é reconhecido e sai fora do túnel pago', () => {
  assert.equal(ehFundoDoChrome('optimizationguide-pa.googleapis.com'), true);
  assert.equal(ehFundoDoChrome('redirector.gvt1.com'), true);
  assert.equal(ehFundoDoChrome('sistemas.tjes.jus.br'), false);
});

const subir = async (emitir) => {
  const s = criarServidor({ token: 'segredo', emitir });
  await new Promise((ok) => s.listen(0, '127.0.0.1', ok));
  const base = `http://127.0.0.1:${s.address().port}`;
  return { base, fechar: () => new Promise((ok) => s.close(() => ok())) };
};

test('servidor: /vivo abre sem token, rota errada é 404 e token errado é 401', async () => {
  const { base, fechar } = await subir(async () => ({ estado: 'SUCESSO' }));
  try {
    assert.equal((await fetch(`${base}/vivo`)).status, 200);
    assert.equal((await fetch(`${base}/tjes/certidao`, { method: 'POST', headers: { authorization: 'Bearer errado' } })).status, 401);
    assert.equal((await fetch(`${base}/tjes/nada`, { method: 'POST', headers: { authorization: 'Bearer segredo' } })).status, 404);
  } finally { await fechar(); }
});

test('servidor: pedido inválido para em 422 e o robô NÃO é chamado', async () => {
  let chamou = false;
  const { base, fechar } = await subir(async () => { chamou = true; return { estado: 'SUCESSO' }; });
  try {
    const r = await fetch(`${base}/tjes/certidao`, {
      method: 'POST', headers: { authorization: 'Bearer segredo', 'content-type': 'application/json' },
      body: JSON.stringify({ ...PJ, natureza: '7' }),
    });
    assert.equal(r.status, 422);
    assert.equal((await r.json()).codigo, 'PARAMETRO_INVALIDO');
    assert.equal(chamou, false);
  } finally { await fechar(); }
});

test('servidor: falha do robô vira 200 com estado FALHA e o código classificado', async () => {
  const { base, fechar } = await subir(async () => {
    const e = new Error('O TJES recusou o acesso ao formulário (HTTP 403).');
    e.codigo = 'DESAFIO_ANTIBOT';
    e.recuperavel = true;
    throw e;
  });
  try {
    const r = await fetch(`${base}/tjes/certidao`, {
      method: 'POST', headers: { authorization: 'Bearer segredo', 'content-type': 'application/json' },
      body: JSON.stringify(PJ),
    });
    assert.equal(r.status, 200);
    const corpo = await r.json();
    assert.equal(corpo.estado, 'FALHA');
    assert.equal(corpo.codigo, 'DESAFIO_ANTIBOT');
    assert.equal(corpo.recuperavel, true);
  } finally { await fechar(); }
});

test('servidor: pedido bom chega ao robô já normalizado', async () => {
  let recebido = null;
  const { base, fechar } = await subir(async (p) => { recebido = p; return { estado: 'SUCESSO', numero: '1' }; });
  try {
    const r = await fetch(`${base}/tjes/certidao`, {
      method: 'POST', headers: { authorization: 'Bearer segredo', 'content-type': 'application/json' },
      body: JSON.stringify(PJ),
    });
    assert.equal(r.status, 200);
    assert.equal(recebido.documento, '63112970000107');
    assert.equal(recebido.instancia, '1');
  } finally { await fechar(); }
});

test('🔴 ponte fecha mesmo com túnel VIVO — foi o que travou o nó em TJES_OCUPADO', async () => {
  // Medido em 2026-11-05 no primeiro pedido real: com uma conexão de pé, `servidor.close()` não
  // chama o callback, o `finally` do pedido nunca termina e TODA consulta seguinte é recusada com
  // o portal no ar. O proxy residencial mantém keep-alive, então esse socket existe de verdade.
  //
  // O falso proxy aqui ACEITA e não responde nada: é o que mantém cliente e upstream vivos.
  const presos = new Set();
  const acima = createServer((s) => { presos.add(s); /* aceita e segura de propósito */ });
  await new Promise((ok) => acima.listen(0, '127.0.0.1', ok));

  const ponte = await abrirPonte({ host: '127.0.0.1', porta: acima.address().port, usuario: 'u', senha: 's', tipo: 'residencial' });

  const cliente = connect({ host: '127.0.0.1', port: Number(new URL(ponte.url).port) }, () => {
    cliente.write('CONNECT sistemas.tjes.jus.br:443 HTTP/1.1\r\nHost: sistemas.tjes.jus.br:443\r\n\r\n');
  });
  cliente.on('error', () => {});
  await new Promise((ok) => setTimeout(ok, 250));

  const t0 = Date.now();
  await ponte.fechar();
  assert.ok(Date.now() - t0 < 2500, `fechar() levou ${Date.now() - t0}ms: ficou preso no socket de terceiro`);

  cliente.destroy();
  for (const s of presos) s.destroy();
  await new Promise((ok) => acima.close(() => ok()));
});

test('🔴 recusa de CADASTRO não é retry — repetir com o mesmo dado falha para sempre', () => {
  // Frase real da origem, medida em 2026-11-05 com o CPF do dono.
  const tela = 'Emissão de Certidão Negativa O nome da mãe informado não corresponde ao cadastro. '
    + 'Verifique a grafia e tente novamente. Tipo de Pessoa Pessoa Física CPF * Primeiro Nome *';
  const r = classificarRecusa(tela);

  assert.equal(r.codigo, 'CADASTRO_DIVERGENTE');
  assert.match(r.mensagem, /nome da mãe informado não corresponde ao cadastro/);
});

test('tela sem recusa conhecida não inventa classificação', () => {
  assert.equal(classificarRecusa('Emissão de Certidão Negativa Tipo de Pessoa CPF Primeiro Nome'), null);
  assert.equal(classificarRecusa(''), null);
});

test('campo obrigatório em branco é recusa de entrada, não divergência de cadastro', () => {
  assert.equal(classificarRecusa('Preencha o campo Nome da Mãe').codigo, 'ENTRADA_RECUSADA');
});

test('🔴 IMPEDIMENTO é o POSITIVO do TJES, com a contagem de processos', () => {
  // Tela real, medida em 2026-11-05 com um CNPJ que o DJEN mostra como parte em processo do ES.
  const tela = 'Certidão Negativa de Nada Consta ✓ Dados ✓ Resultado ⚠ IMPEDIMENTO ENCONTRADO '
    + 'O sistema identificou registros em 26 processos que impossibilitam a emissão online de '
    + 'certidão negativa para TRANSPORTADORA JOLIVAN LTDA. Revise os dados informados e realize '
    + 'uma nova consulta.';
  const r = extrairImpedimento(tela);

  assert.equal(r.impedimento, true);
  assert.equal(r.processos, 26);
  assert.match(r.mensagem, /identificou registros em 26 processos/);
});

test('tela de nada consta NÃO é impedimento, e a de impedimento não traz número de certidão', () => {
  assert.equal(extrairImpedimento('✓ NADA CONSTA CERTIFICA que ... Nº da Certidão * 2026626318'), null);
  assert.equal(extrairCertidao('⚠ IMPEDIMENTO ENCONTRADO O sistema identificou registros em 3 processos.').numero, null);
});

test('impedimento sem contagem legível ainda é impedimento', () => {
  const r = extrairImpedimento('⚠ IMPEDIMENTO ENCONTRADO Não foi possível emitir pela internet.');
  assert.equal(r.impedimento, true);
  assert.equal(r.processos, null);
});

test('🔴 alvo gigante: a ORIGEM encerra a conexão, e isso não é defeito nosso', () => {
  // Medido em 2026-11-05 com um banco: ~4 min montando a resposta e ERR_CONNECTION_CLOSED.
  assert.equal(ehQuedaDeTransporte('chrome-error://chromewebdata/', 'ERR_CONNECTION_CLOSED'), true);
  assert.equal(ehQuedaDeTransporte('https://sistemas.tjes.jus.br/certidao-negativa/emitir',
    'sistemas.tjes.jus.br encerrou a conexão inesperadamente'), true);
  assert.equal(ehQuedaDeTransporte('https://sistemas.tjes.jus.br/certidao-negativa/resultado', '✓ NADA CONSTA'), false);
});

// ---- token do AWS WAF (`POST /aws-waf/token`, 13/11/2026) ----

test('aws-waf: só https em *.jus.br e sessão alfanumérica — o nó não navega para qualquer lugar', () => {
  assert.deepEqual(validarPedidoWaf({ url: 'https://pje.trt12.jus.br/consultaprocessual/', sessao: 'waf1a2b3c4d' }),
    { url: 'https://pje.trt12.jus.br/consultaprocessual/', sessao: 'waf1a2b3c4d' });
  assert.equal(validarPedidoWaf({ url: 'http://pje.trt12.jus.br/', sessao: 'waf1a2b3c4d' }), null);
  assert.equal(validarPedidoWaf({ url: 'https://exemplo.com/', sessao: 'waf1a2b3c4d' }), null);
  assert.equal(validarPedidoWaf({ url: 'https://jus.br.exemplo.com/', sessao: 'waf1a2b3c4d' }), null);
  assert.equal(validarPedidoWaf({ url: 'https://pje.trt12.jus.br/', sessao: 'a_b' }), null);
});

test('aws-waf: página com captcha.js é CAPTCHA de imagem (TRT3); só challenge.js não é (TRT12)', () => {
  assert.equal(ehCaptchaDeImagem('<div id="captcha-container"></div><script src="https://x.captcha.awswaf.com/a/captcha.js">'), true);
  assert.equal(ehCaptchaDeImagem('<script src="https://x.token.awswaf.com/a/challenge.js"></script>'), false);
});

test('aws-waf: a sessão pedida vira o sufixo do proxy — é ela que prende o IP do token', () => {
  const antes = { ...process.env };
  Object.assign(process.env, { RPA_TJES_PROXY_HOST: 'h', RPA_TJES_PROXY_PORTA: '1', RPA_TJES_PROXY_USUARIO: 'u', RPA_TJES_PROXY_SENHA: 's' });
  try {
    assert.match(proxyResidencial('waf1a2b3c4d').senha, /_session-waf1a2b3c4d_/);
    assert.match(proxyResidencial().senha, /_session-tjes[0-9a-f]{8}_/);
  } finally { process.env = antes; }
});

test('servidor: /aws-waf/token valida, chama o robô e devolve falha classificada', async () => {
  let recebido = null;
  const s = criarServidor({ token: 'segredo', emitir: async () => ({}), tokenWaf: async (p) => {
    recebido = p;
    if (p.sessao === 'falha123') { const e = new Error('captcha'); e.codigo = 'CAPTCHA_VISIVEL'; e.recuperavel = false; throw e; }
    return { estado: 'SUCESSO', token: 't', sessao: p.sessao };
  } });
  await new Promise((ok) => s.listen(0, '127.0.0.1', ok));
  const base = `http://127.0.0.1:${s.address().port}`;
  const post = (corpo) => fetch(`${base}/aws-waf/token`, { method: 'POST', headers: { authorization: 'Bearer segredo' }, body: JSON.stringify(corpo) });
  try {
    assert.equal((await post({ url: 'https://exemplo.com/', sessao: 'abc123' })).status, 422);
    assert.equal(recebido, null);
    const ok = await (await post({ url: 'https://pje.trt12.jus.br/consultaprocessual/', sessao: 'abc123' })).json();
    assert.equal(ok.token, 't');
    const falha = await (await post({ url: 'https://pje.trt12.jus.br/consultaprocessual/', sessao: 'falha123' })).json();
    assert.equal(falha.codigo, 'CAPTCHA_VISIVEL');
    assert.equal(falha.recuperavel, false);
  } finally { await new Promise((ok) => s.close(() => ok())); }
});
