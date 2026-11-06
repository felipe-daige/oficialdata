import test from 'node:test';import assert from 'node:assert/strict';
import http2 from 'node:http2';
import { EventEmitter } from 'node:events';
import { gzipSync, deflateSync, brotliCompressSync } from 'node:zlib';
import { enviarPorH2, criarEnvioSp, semSuporteH2, alpnDoHost, cabecalhosNavegadorSp,
  descomprimirSp } from '../src/sefaz-sp/transporte-h2.mjs';

/** Servidor h2 em claro (h2c) no loopback: mede a mecânica do transporte sem TLS nem origem. */
async function servidorH2(manipular) {
  const servidor = http2.createServer();
  servidor.on('stream', manipular);
  await new Promise(ok => servidor.listen(0, '127.0.0.1', ok));

  return { base: 'http://127.0.0.1:' + servidor.address().port, fechar: () => servidor.close() };
}

test('SP h2 devolve http, headers e bytes no MESMO formato do cliente HTTP/1.1', async () => {
  const vistos = [];
  const s = await servidorH2((fluxo, cabecalhos) => {
    vistos.push(cabecalhos);
    fluxo.respond({ ':status': 200, 'content-type': 'text/html' });
    fluxo.end('<div id="formEmitir"></div>');
  });
  try {
    const r = await enviarPorH2({ url: s.base + '/SIDEB/EmitirECND', headers: { cookie: 'FedAuth=A' } });
    assert.equal(r.http, 200);
    assert.equal(r.headers['content-type'], 'text/html');
    assert.equal(Buffer.from(r.bytes).toString('utf8'), '<div id="formEmitir"></div>');
    // Pseudo-cabeçalhos montados pelo transporte, e o cookie chegou sem alteração.
    assert.equal(vistos[0][':method'], 'GET');
    assert.equal(vistos[0][':path'], '/SIDEB/EmitirECND');
    assert.equal(vistos[0].cookie, 'FedAuth=A');
  } finally { s.fechar(); }
});

test('SP h2 preserva set-cookie como lista e NÃO segue o redirect', async () => {
  const s = await servidorH2(fluxo => {
    fluxo.respond({ ':status': 303, location: 'https://sso.acesso.gov.br/login?client_id=x',
      'set-cookie': ['AUTH_SESSION_ID=a; Path=/auth/realms/idpsp/', 'KC_RESTART=' + 'z'.repeat(5888)] });
    fluxo.end();
  });
  try {
    const r = await enviarPorH2({ url: s.base + '/auth/realms/idpsp/protocol/openid-connect/auth?x=1' });
    assert.equal(r.http, 303);
    assert.equal(r.headers.location, 'https://sso.acesso.gov.br/login?client_id=x');
    assert.ok(Array.isArray(r.headers['set-cookie']));
    assert.equal(r.headers['set-cookie'].length, 2);
    // Quem decide o salto é a máquina da cadeia, com lista de hosts — o transporte não navega.
    assert.equal(Buffer.from(r.bytes).length, 0);
  } finally { s.fechar(); }
});

test('SP h2 carrega o Cookie de 6 KB e a URL de 3 KB que derrubaram o HTTP/1.1 em 431', async () => {
  // É a medição de 06/11,06h02: KC_RESTART de 5.888 B + URL de 3.4 KB = ~9,5 KB de pedido.
  const s = await servidorH2((fluxo, cabecalhos) => {
    fluxo.respond({ ':status': 200 });
    fluxo.end(String(cabecalhos.cookie.length) + ':' + String(cabecalhos[':path'].length));
  });
  try {
    const cookie = 'AUTH_SESSION_ID=' + 'a'.repeat(60) + '; KC_RESTART=' + 'z'.repeat(5888);
    const r = await enviarPorH2({ url: s.base + '/auth/realms/idpsp/broker/govbr/login?client_data=' + 'Z'.repeat(3300),
      headers: { cookie } });
    assert.equal(r.http, 200);
    const [bytesCookie, bytesCaminho] = Buffer.from(r.bytes).toString('utf8').split(':').map(Number);
    assert.ok(bytesCookie > 5900, 'cookie inteiro chegou: ' + bytesCookie);
    assert.ok(bytesCaminho > 3300, 'URL inteira chegou: ' + bytesCaminho);
  } finally { s.fechar(); }
});

test('SP h2 manda o POST com corpo e content-length', async () => {
  const s = await servidorH2((fluxo, cabecalhos) => {
    const pedacos = [];
    fluxo.on('data', b => pedacos.push(b));
    fluxo.on('end', () => {
      fluxo.respond({ ':status': 303, location: '/pronto' });
      fluxo.end(cabecalhos[':method'] + '|' + cabecalhos['content-length'] + '|' + Buffer.concat(pedacos));
    });
  });
  try {
    const corpo = 'operation=login-certificate&_csrf=TOKEN&accountId=';
    const r = await enviarPorH2({ url: s.base + '/login', metodo: 'POST', corpo,
      headers: { 'content-type': 'application/x-www-form-urlencoded' } });
    assert.equal(r.http, 303);
    assert.equal(Buffer.from(r.bytes).toString('utf8'), 'POST|' + corpo.length + '|' + corpo);
  } finally { s.fechar(); }
});

test('SP h2 corta retorno acima do teto em vez de encher a memória', async () => {
  const s = await servidorH2(fluxo => { fluxo.respond({ ':status': 200 });fluxo.end('x'.repeat(5000)); });
  try {
    await assert.rejects(enviarPorH2({ url: s.base + '/grande', limiteBytes: 1000 }), /RETORNO_A1_SP_EXCESSIVO/);
  } finally { s.fechar(); }
});

test('SP h2 descarta cabeçalho proibido do HTTP/2 em vez de explodir', async () => {
  const s = await servidorH2((fluxo, cabecalhos) => {
    fluxo.respond({ ':status': 200 });
    fluxo.end(JSON.stringify(Object.keys(cabecalhos).filter(k => !k.startsWith(':'))));
  });
  try {
    const r = await enviarPorH2({ url: s.base + '/x',
      headers: { connection: 'keep-alive', host: '127.0.0.1', 'keep-alive': '1', 'transfer-encoding': 'chunked',
        upgrade: 'h2c', accept: 'text/html' } });
    const nomes = JSON.parse(Buffer.from(r.bytes).toString('utf8'));
    assert.deepEqual(nomes.filter(n => n !== 'accept'), []);
    assert.ok(nomes.includes('accept'));
  } finally { s.fechar(); }
});

test('SP h2 respeita o tempo máximo', async () => {
  const s = await servidorH2(() => {});
  try {
    await assert.rejects(enviarPorH2({ url: s.base + '/parado', timeoutMs: 120 }), /TEMPO_A1_SP/);
  } finally { s.fechar(); }
});

test('SP classifica falta de suporte a h2 e não confunde com falha real', () => {
  assert.equal(semSuporteH2(Object.assign(Error('x'), { code: 'ERR_HTTP2_ERROR' })), true);
  assert.equal(semSuporteH2(Object.assign(Error('x'), { code: 'EPROTO' })), true);
  assert.equal(semSuporteH2(Error('Client network socket disconnected before secure TLS ALPN')), true);
  assert.equal(semSuporteH2(Error('TEMPO_A1_SP')), false);
  assert.equal(semSuporteH2(Error('RETORNO_A1_SP_EXCESSIVO')), false);
  assert.equal(semSuporteH2(Object.assign(Error('x'), { code: 'ECONNREFUSED' })), false);
});

test('SP cai para HTTP/1.1 uma vez por host e lembra a escolha', async () => {
  const chamadas = { h2: 0, h1: 0 };
  const protocolos = [];
  const enviar = criarEnvioSp({
    enviarH2: async () => { chamadas.h2++;throw Object.assign(Error('sem h2'), { code: 'ERR_HTTP2_ERROR' }); },
    enviarH1: async () => { chamadas.h1++;return { http: 200, headers: {}, bytes: Buffer.alloc(0) }; },
    registrarProtocolo: (host, p) => protocolos.push(host + '=' + p),
  });

  assert.equal((await enviar({ url: 'https://idp.sp.gov.br/a' })).http, 200);
  assert.equal((await enviar({ url: 'https://idp.sp.gov.br/b' })).http, 200);
  // Sondou h2 UMA vez; o segundo pedido ao mesmo host já saiu direto no h1.
  assert.deepEqual(chamadas, { h2: 1, h1: 2 });
  assert.deepEqual(protocolos, ['idp.sp.gov.br=http/1.1']);
});

test('SP nunca repete um POST em outro protocolo — ato na origem não se duplica', async () => {
  let h1 = 0;
  const enviar = criarEnvioSp({
    enviarH2: async () => { throw Object.assign(Error('sem h2'), { code: 'ERR_HTTP2_ERROR' }); },
    enviarH1: async () => { h1++;return { http: 200, headers: {}, bytes: Buffer.alloc(0) }; },
  });

  // O POST do certificado pode ter chegado à origem antes do erro: reenviar por h1 autenticaria duas vezes.
  await assert.rejects(enviar({ url: 'https://certificado.sso.acesso.gov.br/login', metodo: 'POST', corpo: 'x=1' }),
    /sem h2/);
  assert.equal(h1, 0);
});

test('SP host já provado em h2 não baixa de protocolo depois', async () => {
  let h2 = 0, h1 = 0;
  const enviar = criarEnvioSp({
    enviarH2: async () => { if (h2++ === 0) return { http: 200, headers: {}, bytes: Buffer.alloc(0) };
      throw Object.assign(Error('queda no meio'), { code: 'ERR_HTTP2_ERROR' }); },
    enviarH1: async () => { h1++;return { http: 200, headers: {}, bytes: Buffer.alloc(0) }; },
  });

  await enviar({ url: 'https://idp.sp.gov.br/a' });
  await assert.rejects(enviar({ url: 'https://idp.sp.gov.br/b' }), /queda no meio/);
  assert.equal(h1, 0);
});

test('SP não trata falha real como falta de suporte', async () => {
  let h1 = 0;
  const enviar = criarEnvioSp({
    enviarH2: async () => { throw Error('TEMPO_A1_SP'); },
    enviarH1: async () => { h1++;return { http: 200, headers: {}, bytes: Buffer.alloc(0) }; },
  });

  await assert.rejects(enviar({ url: 'https://idp.sp.gov.br/a' }), /TEMPO_A1_SP/);
  assert.equal(h1, 0);
});

test('SP exige os dois transportes injetados', () => {
  assert.throws(() => criarEnvioSp({ enviarH2: async () => {} }), /TRANSPORTE_SP_AUSENTE/);
  assert.throws(() => criarEnvioSp({ enviarH1: async () => {} }), /TRANSPORTE_SP_AUSENTE/);
});

/** Soquete de mentira: o ALPN é lido de um handshake, então o teste encena o handshake. */
function soqueteFalso({ alpn, erro = null, mudo = false }) {
  const s = new EventEmitter();
  s.destroy = () => { s.destruido = true; };
  setImmediate(() => {
    if (mudo) return;
    if (erro) return s.emit('error', erro);
    s.alpnProtocol = alpn;
    s.emit('secureConnect');
  });

  return s;
}

test('SP lê o protocolo do host pelo ALPN, sem fazer pedido nenhum', async () => {
  let pedidoTls = null;
  assert.equal(await alpnDoHost('https://certificado.sso.acesso.gov.br', {
    conectar: o => { pedidoTls = o;return soqueteFalso({ alpn: 'h2' }); } }), 'h2');
  assert.equal(pedidoTls.host, 'certificado.sso.acesso.gov.br');
  assert.equal(pedidoTls.port, 443);
  assert.equal(pedidoTls.servername, 'certificado.sso.acesso.gov.br');
  assert.deepEqual(pedidoTls.ALPNProtocols, ['h2', 'http/1.1']);
});

test('SP trata ALPN ausente como HTTP/1.1, nunca como h2 presumido', async () => {
  assert.equal(await alpnDoHost('https://x.gov.br', { conectar: () => soqueteFalso({ alpn: undefined }) }), 'http/1.1');
  assert.equal(await alpnDoHost('https://x.gov.br', { conectar: () => soqueteFalso({ alpn: 'http/1.1' }) }), 'http/1.1');
});

test('SP propaga falha de TLS e respeita o tempo do ALPN', async () => {
  await assert.rejects(alpnDoHost('https://x.gov.br',
    { conectar: () => soqueteFalso({ erro: Error('certificado recusado') }) }), /certificado recusado/);
  await assert.rejects(alpnDoHost('https://x.gov.br',
    { conectar: () => soqueteFalso({ mudo: true }), timeoutMs: 80 }), /TEMPO_ALPN_SP/);
});

test('SP identidade de navegador honesto traz o que faltava no pedido minimo', () => {
  const h = cabecalhosNavegadorSp('153.0.8010.36');
  assert.match(h['user-agent'], /Chrome\/153\.0\.8010\.36 Safari\/537\.36/);
  assert.match(h['sec-ch-ua'], /"Google Chrome";v="153"/);
  assert.equal(h['sec-fetch-mode'], 'navigate');
  assert.match(h['accept-language'], /^pt-BR/);
  // Nada de cabeçalho que o HTTP/2 proíbe, senão o transporte teria de limpar a própria identidade.
  for (const proibido of ['connection', 'host', 'keep-alive', 'transfer-encoding', 'upgrade']) {
    assert.equal(proibido in h, false, proibido);
  }
});

test('SP descomprime o corpo nas codificacoes que pede', () => {
  const texto = '<div id="formEmitir"></div>';
  assert.equal(descomprimirSp(gzipSync(texto), 'gzip').toString(), texto);
  assert.equal(descomprimirSp(deflateSync(texto), 'deflate').toString(), texto);
  assert.equal(descomprimirSp(brotliCompressSync(texto), 'br').toString(), texto);
  assert.equal(descomprimirSp(Buffer.from(texto), 'identity').toString(), texto);
  assert.equal(descomprimirSp(Buffer.from(texto), undefined).toString(), texto);
  // Codificação desconhecida é erro, não corpo tratado como texto cru: HTML ilegível não pode
  // virar "a origem não serviu o formulário".
  assert.throws(() => descomprimirSp(Buffer.from(texto), 'exotica'), /CODIFICACAO_SP_DESCONHECIDA:exotica/);
});

test('SP h2 entrega o corpo ja descomprimido', async () => {
  const s = await servidorH2(fluxo => {
    fluxo.respond({ ':status': 200, 'content-encoding': 'gzip' });
    fluxo.end(gzipSync('<button name="operation" value="login-certificate">x</button>'));
  });
  try {
    const r = await enviarPorH2({ url: s.base + '/login' });
    assert.match(Buffer.from(r.bytes).toString('utf8'), /login-certificate/);
  } finally { s.fechar(); }
});
