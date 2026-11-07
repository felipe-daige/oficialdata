import test from 'node:test';
import assert from 'node:assert/strict';
import { EventEmitter } from 'node:events';
import { lerProxySp, resumoEgressoSp, abrirTunelSp, conectarTlsPorTunel, agenteTunelSp,
  conferirEgressoSp } from '../src/sefaz-sp/tunel-proxy.mjs';
import { alpnDoHost } from '../src/sefaz-sp/transporte-h2.mjs';

const ISP = { RPA_SP_PROXY: 'isp', RPA_PROXY_ISP_HOST: '200.234.132.153', RPA_PROXY_ISP_PORTA: '12323',
  RPA_PROXY_ISP_USUARIO: 'u', RPA_PROXY_ISP_SENHA: 's' };

/** Soquete de mentira: encena `connect`, guarda o que foi escrito e devolve o que o proxy responde. */
function soqueteFalso({ resposta = null, erro = null, mudo = false } = {}) {
  const s = new EventEmitter();
  s.escrito = '';s.devolvido = [];s.destruido = false;
  s.destroy = () => { s.destruido = true; };
  s.setNoDelay = () => {};
  s.unshift = b => s.devolvido.push(b);
  s.write = txt => {
    s.escrito += txt;
    setImmediate(() => {
      if (mudo) return;
      if (erro) return s.emit('error', erro);
      s.emit('data', Buffer.from(resposta, 'latin1'));
    });
  };
  setImmediate(() => s.emit('connect'));

  return s;
}

test('SP escolhe o egresso pelo vocabulário do Laravel e nunca cai para direto em silêncio', () => {
  assert.equal(lerProxySp({}), null);
  assert.equal(lerProxySp({ RPA_SP_PROXY: 'direto' }), null);
  assert.deepEqual(lerProxySp(ISP),
    { nome: 'isp', host: '200.234.132.153', porta: 12323, usuario: 'u', senha: 's' });
  assert.throws(() => lerProxySp({ RPA_SP_PROXY: 'oracle' }), /EGRESSO_SP_DESCONHECIDO:oracle/);
  // 🔴 Pedir ISP sem endereço PARA. Seguir direto daria artefato que diz "medido pelo ISP".
  assert.throws(() => lerProxySp({ RPA_SP_PROXY: 'isp' }), /EGRESSO_SP_SEM_ENDERECO:isp/);
  assert.throws(() => lerProxySp({ ...ISP, RPA_PROXY_ISP_PORTA: '0' }), /EGRESSO_SP_SEM_ENDERECO/);
});

test('SP resumo de egresso mostra endereço e jamais a credencial', () => {
  const r = resumoEgressoSp(lerProxySp(ISP));
  assert.deepEqual(r, { nome: 'isp', host: '200.234.132.153', porta: 12323, autenticado: true });
  assert.equal(JSON.stringify(r).includes('s'), true); // "isp" tem 's'; o que não pode é a senha
  assert.equal(Object.keys(r).includes('senha'), false);
  assert.deepEqual(resumoEgressoSp(null), { nome: 'direto' });
});

test('SP abre CONNECT com Basic e devolve o soquete cru para o TLS', async () => {
  const proxy = lerProxySp(ISP);
  let visto = null;
  const s = await abrirTunelSp({ proxy, destino: 'https://certificado.sso.acesso.gov.br',
    conectar: o => { visto = o;return soqueteFalso({ resposta: 'HTTP/1.1 200 Connection established\r\n\r\n' }); } });
  assert.deepEqual(visto, { host: '200.234.132.153', port: 12323 });
  assert.match(s.escrito, /^CONNECT certificado\.sso\.acesso\.gov\.br:443 HTTP\/1\.1\r\n/);
  assert.match(s.escrito, /\r\nhost: certificado\.sso\.acesso\.gov\.br:443\r\n/);
  assert.match(s.escrito, new RegExp('proxy-authorization: Basic ' + Buffer.from('u:s').toString('base64')));
  assert.match(s.escrito, /\r\n\r\n$/);
  assert.equal(s.destruido, false);
  // 🔴 O ouvinte de dados tem de sair, senão rouba o primeiro byte do handshake TLS.
  assert.equal(s.listenerCount('data'), 0);
});

test('SP devolve à fila os bytes de TLS que vieram junto do fim do CONNECT', async () => {
  const s = await abrirTunelSp({ proxy: lerProxySp(ISP), destino: 'https://idp.sp.gov.br',
    conectar: () => soqueteFalso({ resposta: 'HTTP/1.1 200 OK\r\n\r\n\x16\x03\x01ola' }) });
  assert.equal(s.devolvido.length, 1);
  assert.equal(s.devolvido[0].toString('latin1'), '\x16\x03\x01ola');
});

test('SP separa assinatura vencida de alvo recusado, e ambos de silêncio', async () => {
  const proxy = lerProxySp(ISP);
  const comResposta = r => abrirTunelSp({ proxy, destino: 'https://x.gov.br',
    conectar: () => soqueteFalso({ resposta: r }) });
  await assert.rejects(comResposta('HTTP/1.1 407 Proxy Authentication Required\r\n\r\n'),
    /TUNEL_SP_AUTENTICACAO_RECUSADA:407/);
  await assert.rejects(comResposta('HTTP/1.1 403 Forbidden\r\n\r\n'), /TUNEL_SP_RECUSADO:403/);
  await assert.rejects(comResposta('lixo que nao e http\r\n\r\n'), /TUNEL_SP_RECUSADO:SEM_STATUS/);
  await assert.rejects(abrirTunelSp({ proxy, destino: 'https://x.gov.br', timeoutMs: 60,
    conectar: () => soqueteFalso({ mudo: true }) }), /TEMPO_TUNEL_SP/);
  await assert.rejects(abrirTunelSp({ proxy, destino: 'https://x.gov.br',
    conectar: () => soqueteFalso({ erro: Error('ECONNRESET') }) }), /ECONNRESET/);
  assert.throws(() => abrirTunelSp({ destino: 'https://x.gov.br' }), /TUNEL_SP_SEM_PROXY/);
});

test('SP não aceita cabeçalho de CONNECT sem fim — corta antes de crescer sem limite', async () => {
  const s = new EventEmitter();
  s.destroy = () => { s.destruido = true; };s.setNoDelay = () => {};s.unshift = () => {};
  s.write = () => setImmediate(() => s.emit('data', Buffer.alloc(9000, 0x41)));
  setImmediate(() => s.emit('connect'));
  await assert.rejects(abrirTunelSp({ proxy: lerProxySp(ISP), destino: 'https://x.gov.br', conectar: () => s }),
    /TUNEL_SP_RESPOSTA_EXCESSIVA/);
});

test('SP põe o A1 no TLS de cima do túnel e marca o handshake como já consumado', async () => {
  let pedidoTls = null;
  const seguro = new EventEmitter();
  seguro.destroy = () => {};seguro.alpnProtocol = 'h2';
  const r = await conectarTlsPorTunel({
    proxy: lerProxySp(ISP), url: 'https://certificado.sso.acesso.gov.br/login',
    opcoesTls: { key: 'CHAVE_A1', cert: 'CERT_A1' },
    abrir: async () => 'SOQUETE_CRU',
    conectarTls: o => { pedidoTls = o;setImmediate(() => seguro.emit('secureConnect'));return seguro; },
  });
  assert.equal(pedidoTls.socket, 'SOQUETE_CRU');
  assert.equal(pedidoTls.servername, 'certificado.sso.acesso.gov.br');
  assert.equal(pedidoTls.key, 'CHAVE_A1');
  assert.deepEqual(pedidoTls.ALPNProtocols, ['h2', 'http/1.1']);
  assert.equal(r.alpnJaNegociado, true);
});

test('SP ALPN por túnel não espera o evento que já passou', async () => {
  const seguro = new EventEmitter();
  seguro.destroy = () => {};seguro.alpnProtocol = 'h2';seguro.alpnJaNegociado = true;
  // Sem a marca, isto travaria até TEMPO_ALPN_SP: ninguém mais emite `secureConnect`.
  assert.equal(await alpnDoHost('https://certificado.sso.acesso.gov.br',
    { conectar: async () => seguro, timeoutMs: 300 }), 'h2');
  const sem = new EventEmitter();
  sem.destroy = () => {};sem.alpnProtocol = false;sem.alpnJaNegociado = true;
  assert.equal(await alpnDoHost('https://x.gov.br', { conectar: async () => sem, timeoutMs: 300 }), 'http/1.1');
});

test('SP agente HTTP/1.1 abre um túnel por conexão, com ALPN travado em http/1.1', async () => {
  const pedidos = [];
  const agente = agenteTunelSp({ proxy: lerProxySp(ISP), opcoesTls: { cert: 'CERT_A1' },
    conectar: async p => { pedidos.push(p);return 'SOQUETE_TLS'; } });
  const soquete = await new Promise((ok, falha) =>
    agente.createConnection({ host: 'certificado.sso.acesso.gov.br', port: 443 }, (e, s) => e ? falha(e) : ok(s)));
  assert.equal(soquete, 'SOQUETE_TLS');
  assert.equal(pedidos[0].url, 'https://certificado.sso.acesso.gov.br:443');
  assert.deepEqual(pedidos[0].alpn, ['http/1.1']);
  assert.equal(pedidos[0].opcoesTls.cert, 'CERT_A1');
  assert.equal(agente.options.keepAlive, false);
  agente.destroy();
});

test('SP agente propaga falha do túnel para quem pediu a conexão', async () => {
  const agente = agenteTunelSp({ proxy: lerProxySp(ISP),
    conectar: async () => { throw Error('TUNEL_SP_AUTENTICACAO_RECUSADA:407'); } });
  await assert.rejects(new Promise((ok, falha) =>
    agente.createConnection({ host: 'x.gov.br', port: 443 }, (e, s) => e ? falha(e) : ok(s))),
  /TUNEL_SP_AUTENTICACAO_RECUSADA:407/);
  agente.destroy();
});

test('SP controle neutro confere o IP de saída e acusa quando não bate', async () => {
  const proxy = lerProxySp(ISP);
  const certo = await conferirEgressoSp({ proxy,
    buscar: async () => ({ status: 200, json: async () => ({ ip: '200.234.132.153', org: 'AS10704 ML Telecom', country: 'BR' }) }) });
  assert.equal(certo.confere, true);assert.equal(certo.ip, '200.234.132.153');assert.equal(certo.pais, 'BR');
  // 🔴 Túnel que cai e deixa sair direto: o IP do datacenter aparece e a medição é descartada.
  const errado = await conferirEgressoSp({ proxy,
    buscar: async () => ({ status: 200, json: async () => ({ ip: '179.199.144.223' }) }) });
  assert.equal(errado.confere, false);assert.equal(errado.esperado, '200.234.132.153');
  const falhou = await conferirEgressoSp({ proxy, buscar: async () => { throw Error('ECONNRESET'); } });
  assert.equal(falhou.confere, false);assert.match(falhou.erro, /ECONNRESET/);
  const direto = await conferirEgressoSp({ proxy: null,
    buscar: async () => ({ status: 200, json: async () => ({ ip: '179.199.144.223' }) }) });
  assert.equal(direto.confere, null);assert.equal(direto.ip, '179.199.144.223');
});
