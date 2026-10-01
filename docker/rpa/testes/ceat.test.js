import assert from 'node:assert/strict';
import { createServer } from 'node:net';
import { request } from 'node:http';
import test from 'node:test';

import { pedirCertidao, trtsAtendidos } from '../src/ceat/certidao.js';
import { abrirPonte, comPonte, ehFundoDoChrome, exigirProxy, formatarDocumento, guardarPdf, passarAws, proxyDoTrt, proxyResidencial } from '../src/ceat/comum.js';
import { emitirTrt18 } from '../src/ceat/trt18.js';

/**
 * CEAT física pelo nó `rpa-ceat` — o que não depende da origem. As emissões reais (negativa e
 * positiva de cada TRT) estão no Log de docs/plataforma/camada-consultas/ceat-trt-direta.md.
 *
 *   docker exec oficialdata-rpa-ceat-1 sh -c 'cd /app && node --test testes/ceat.test.js'
 */

const comEnv = async (vars, fn) => {
  const antes = {};
  for (const [k, v] of Object.entries(vars)) { antes[k] = process.env[k]; if (v === null) delete process.env[k]; else process.env[k] = v; }
  try { return await fn(); } finally {
    for (const [k, v] of Object.entries(antes)) { if (v === undefined) delete process.env[k]; else process.env[k] = v; }
  }
};

const PROXY = { RPA_CEAT_PROXY_HOST: 'geo.proxy.test', RPA_CEAT_PROXY_PORTA: '12321', RPA_CEAT_PROXY_USUARIO: 'u', RPA_CEAT_PROXY_SENHA: 's' };

test('rota atende exatamente os TRTs 5, 7, 11 e 18', () => {
  assert.deepEqual(trtsAtendidos().sort((a, b) => a - b), [5, 7, 11, 18]);
});

test('TRT fora da rota e documento inválido são recusados antes de qualquer navegador', async () => {
  await assert.rejects(pedirCertidao({ trt: 8, documento: '63112970000107' }), (e) => e.codigo === 'FORMA_INESPERADA');
  await assert.rejects(pedirCertidao({ trt: 7, documento: '123' }), (e) => e.codigo === 'FORMA_INESPERADA');
});

test('🔴 TRT18 sem requerente não pede nada — nunca inventa identidade', async () => {
  await assert.rejects(emitirTrt18({ documento: '63112970000107', requerenteNome: '', requerenteCpf: '' }), (e) => e.codigo === 'CREDENCIAL_AUSENTE');
  await assert.rejects(emitirTrt18({ documento: '63112970000107', requerenteNome: 'Fulano', requerenteCpf: '123' }), (e) => e.codigo === 'CREDENCIAL_AUSENTE');
});

test('proxy residencial: sessão NOVA por pedido, país e TTL na senha; sem env = null', async () => {
  await comEnv(PROXY, () => {
    const a = proxyResidencial();
    const b = proxyResidencial();
    assert.match(a.senha, /^s_country-br_session-ceat[0-9a-f]{8}_lifetime-30m$/);
    assert.notEqual(a.senha, b.senha);
    assert.equal(a.porta, 12321);
  });
  await comEnv({ RPA_CEAT_PROXY_HOST: null }, () => {
    assert.equal(proxyResidencial(), null);
    assert.throws(() => exigirProxy(5), (e) => e.codigo === 'CREDENCIAL_AUSENTE');
  });
});

const ISP = { RPA_CEAT_ISP_HOST: 'isp.proxy.test', RPA_CEAT_ISP_PORTA: '12323', RPA_CEAT_ISP_USUARIO: 'i', RPA_CEAT_ISP_SENHA: 'fixa' };

test('🔴 saída por TRT: 11 pelo ISP (senha PURA); 5 pelo residencial (bloqueia IP de fora do Brasil)', async () => {
  await comEnv({ ...PROXY, ...ISP, RPA_CEAT_ISP_TRTS: null }, () => {
    assert.deepEqual(proxyDoTrt(11), { host: 'isp.proxy.test', porta: 12323, usuario: 'i', senha: 'fixa', tipo: 'isp' });
    assert.equal(proxyDoTrt(5).tipo, 'residencial');
  });
  // Sem ISP configurado, o 11 cai no residencial em vez de ficar sem saída.
  await comEnv({ ...PROXY, RPA_CEAT_ISP_HOST: null }, () => {
    assert.equal(proxyDoTrt(11).tipo, 'residencial');
  });
});

test('documento formatado para os campos com máscara', () => {
  assert.equal(formatarDocumento('63112970000107'), '63.112.970/0001-07');
  assert.equal(formatarDocumento('52998224725'), '529.982.247-25');
});

test('guardarPdf recusa o que não é PDF (página de desafio, HTML do relatório)', () => {
  assert.throws(() => guardarPdf(Buffer.from('<html>'), 5, '63112970000107'), (e) => e.codigo === 'FORMA_INESPERADA');
});

/** Proxy "de cima" falso: responde ao CONNECT com `status` e guarda o que recebeu. */
const proxyFalso = async (status) => {
  const recebido = [];
  const srv = createServer((s) => s.once('data', (b) => { recebido.push(b.toString('latin1')); s.end(`HTTP/1.1 ${status} X\r\n\r\n`); }));
  await new Promise((ok) => srv.listen(0, '127.0.0.1', ok));
  return { srv, recebido, porta: srv.address().port };
};

const connectPela = (url, alvo) => new Promise((ok) => {
  const u = new URL(url);
  const req = request({ host: u.hostname, port: u.port, method: 'CONNECT', path: alvo });
  req.on('connect', (res, socket) => { socket.destroy(); ok(res.statusCode); });
  req.on('error', () => ok(null));
  req.end();
});

test('🔴 ponte manda a credencial JÁ no 1º CONNECT (o IPRoyal derruba o anônimo)', async () => {
  const cima = await proxyFalso(200);
  const ponte = await abrirPonte({ host: '127.0.0.1', porta: cima.porta, usuario: 'u', senha: 'p_session-x' });
  try {
    assert.equal(await connectPela(ponte.url, 'www.trt5.jus.br:443'), 200);
    assert.match(cima.recebido[0], /^CONNECT www\.trt5\.jus\.br:443 HTTP\/1\.1/);
    assert.match(cima.recebido[0], new RegExp(`Proxy-Authorization: Basic ${Buffer.from('u:p_session-x').toString('base64')}`));
    assert.equal(ponte.semSaldo(), false);
  } finally { await ponte.fechar(); cima.srv.close(); }
});

test('🔴 tráfego de fundo do Chrome NÃO passa pelo proxy pago (eram 49 MB por pedido, 2026-10-01)', async () => {
  for (const h of ['optimizationguide-pa.googleapis.com', 'edgedl.me.gvt1.com', 'r1---sn-8p8v-jo4d.gvt1.com', 'update.googleapis.com',
    'clients2.google.com', 'clients2.googleusercontent.com', 'mtalk.google.com', 'android.clients.google.com', 'safebrowsing.googleapis.com']) {
    assert.equal(ehFundoDoChrome(h), true, h);
  }
  // O reCAPTCHA e a origem continuam no proxy: o token é amarrado ao IP.
  for (const h of ['www.google.com', 'www.gstatic.com', 'www.recaptcha.net', 'ceat.trt1.jus.br', 'www.trt5.jus.br', 'fonts.gstatic.com']) {
    assert.equal(ehFundoDoChrome(h), false, h);
  }

  const cima = await proxyFalso(200);
  const ponte = await abrirPonte({ host: '127.0.0.1', porta: cima.porta, usuario: 'u', senha: 'p' });
  try {
    await connectPela(ponte.url, 'optimizationguide-pa.googleapis.com:443'); // sai direto (ou falha sem rede)
    assert.equal(cima.recebido.length, 0, 'o fundo do Chrome chegou ao proxy pago');
    assert.equal(ponte.bytes(), 0);

    assert.equal(await connectPela(ponte.url, 'ceat.trt1.jus.br:443'), 200);
    assert.match(cima.recebido[0], /^CONNECT ceat\.trt1\.jus\.br:443/);
    assert.ok(ponte.bytes() > 0, 'o consumo do pedido no proxy é contado');
  } finally { await ponte.fechar(); cima.srv.close(); }
});

test('🔴 402 do proxy vira CREDENCIAL_RECUSADA ("sem saldo"), não "o TRT não abriu"', async () => {
  const cima = await proxyFalso(402);
  await assert.rejects(
    comPonte({ host: '127.0.0.1', porta: cima.porta, usuario: 'u', senha: 'p' }, async ([arg]) => {
      assert.match(arg, /^--proxy-server=http:\/\/127\.0\.0\.1:\d+$/);
      assert.equal(await connectPela(arg.split('=')[1], 'certtrab.trt11.jus.br:443'), 402);
      throw new Error('a página não abriu');
    }),
    (e) => e.codigo === 'CREDENCIAL_RECUSADA' && /402/.test(e.message),
  );
  cima.srv.close();
});

test('🔴 sem prazo, não compra voucher: desiste na hora com DESAFIO_ANTIBOT e 0 vouchers', async () => {
  let chamadas = 0;
  const page = { evaluate: async () => { chamadas++; return 'captcha'; }, url: () => 'https://www.trt5.jus.br/' };
  await assert.rejects(
    passarAws(page, { host: 'x', porta: 1, usuario: 'u', senha: 's' }, { rotulo: 'TRT5', limite: Date.now() + 1000 }),
    (e) => e.codigo === 'DESAFIO_ANTIBOT' && e.contexto.vouchers === 0,
  );
  assert.equal(chamadas, 1); // só a leitura final do estado — nenhuma volta, nenhum gokuProps
});
