import test from 'node:test';import assert from 'node:assert/strict';
import { conferirSaltoSp, criarPoteCookies, extrairEntradaCertificadoSp, classificarDesfechoCadeiaSp,
  percorrerCadeiaSp, ENTRADA_SIDEB_SP } from '../src/sefaz-sp/autenticacao-a1.mjs';

const LOGIN = 'https://sso.acesso.gov.br/login?client_id=sideb.fazenda.sp.gov.br&authorization_id=abc123';
const htmlLogin = (extra = '') => `<form method="post"><input name="_csrf" value="TOKEN-CSRF"/>`
  + `<button name="operation" value="login-certificate">Seu certificado digital</button>${extra}</form>`;

test('SP recusa salto fora da cadeia, sem https ou com credencial embutida', () => {
  assert.equal(conferirSaltoSp(ENTRADA_SIDEB_SP).hostname, 'www4.fazenda.sp.gov.br');
  assert.throws(() => conferirSaltoSp('https://exemplo.com/x'), /HOST_FORA_DA_CADEIA/);
  assert.throws(() => conferirSaltoSp('http://sso.acesso.gov.br/login'), /ENDERECO_RECUSADO/);
  assert.throws(() => conferirSaltoSp('https://u:s@sso.acesso.gov.br/login'), /ENDERECO_RECUSADO/);
  assert.throws(() => conferirSaltoSp('sso.acesso.gov.br'), /ENDERECO_INVALIDO/);
});

test('SP pote de cookies acumula por dominio, apaga o expirado e nao vaza valor', () => {
  const pote = criarPoteCookies();
  pote.guardar('www4.fazenda.sp.gov.br', ['FedAuth=SEGREDO; path=/', 'FedAuthC1=SEGREDO2; path=/']);
  pote.guardar('sso.acesso.gov.br', ['SessionGovProd=SEGREDO3; Domain=.acesso.gov.br']);
  assert.match(pote.cabecalho('www4.fazenda.sp.gov.br'), /FedAuth=SEGREDO; FedAuthC1=SEGREDO2/);
  assert.match(pote.cabecalho('certificado.sso.acesso.gov.br'), /SessionGovProd=SEGREDO3/);
  assert.equal(pote.cabecalho('idp.sp.gov.br'), null);

  pote.guardar('www4.fazenda.sp.gov.br', ['FedAuth=; expires=Thu, 01 Jan 1970 00:00:00 GMT']);
  assert.equal(pote.cabecalho('www4.fazenda.sp.gov.br'), 'FedAuthC1=SEGREDO2');
  assert.equal(JSON.stringify(pote.resumo()).includes('SEGREDO'), false);
});

test('SP extrai a entrada nativa do certificado sem fabricar nada', () => {
  const pedido = extrairEntradaCertificadoSp(htmlLogin(), LOGIN);
  assert.equal(pedido.url, 'https://certificado.sso.acesso.gov.br/login?client_id=sideb.fazenda.sp.gov.br&authorization_id=abc123');
  assert.equal(pedido.corpo, 'operation=login-certificate&_csrf=TOKEN-CSRF&accountId=');
});

test('SP para quando o orgao exige captcha no formulario do certificado', () => {
  // É o limite do ÓRGÃO, e tem de se distinguir do widget que o navegador convocava.
  assert.throws(() => extrairEntradaCertificadoSp(
    htmlLogin('<input name="h-captcha-response" value=""/>'), LOGIN), /CAPTCHA_EXIGIDO_NA_ENTRADA_CERTIFICADO/);
});

test('SP recusa pagina sem entrada de certificado, sem csrf ou sem parametros do login', () => {
  assert.throws(() => extrairEntradaCertificadoSp('<form><input name="accountId"></form>', LOGIN), /ENTRADA_CERTIFICADO_SP_AUSENTE/);
  assert.throws(() => extrairEntradaCertificadoSp('<button value="login-certificate">x</button>', LOGIN), /CSRF_CERTIFICADO_SP_AUSENTE/);
  assert.throws(() => extrairEntradaCertificadoSp(htmlLogin(), 'https://sso.acesso.gov.br/login'), /PARAMETROS_LOGIN_SP_AUSENTES/);
});

test('SP classifica o desfecho pelo que a origem devolveu', () => {
  assert.equal(classificarDesfechoCadeiaSp({ host: 'www4.fazenda.sp.gov.br', html: '<div id="formEmitir"><select id="tipoDocumento">' }),
    'SESSAO_SIDEB_COM_FORMULARIO');
  assert.equal(classificarDesfechoCadeiaSp({ host: 'www4.fazenda.sp.gov.br', html: 'Problema (20)' }), 'SIDEB_SEM_FORMULARIO_CONFERIVEL');
  assert.equal(classificarDesfechoCadeiaSp({ host: 'sso.acesso.gov.br', caminho: '/login' }), 'VOLTOU_AO_LOGIN_SEM_AUTENTICAR');
  assert.equal(classificarDesfechoCadeiaSp({ host: 'idp.sp.gov.br', caminho: '/auth' }), 'INDETERMINADO_SEM_REPETICAO');
});

/** Cadeia completa num transporte de mentira: mede a mecânica e o tempo sem tocar na origem. */
function cadeiaFalsa({ depoisDoCertificado = 'sideb' } = {}) {
  const vistos = [];
  const buscar = async ({ url, headers }) => {
    vistos.push({ url, cookie: headers?.cookie ?? null });
    const u = new URL(url);
    if (u.hostname === 'www4.fazenda.sp.gov.br' && vistos.length === 1) {
      return { http: 302, headers: { location: 'https://www.identityprd.fazenda.sp.gov.br/wsfed?wa=signin',
        'set-cookie': ['FedAuth=A; path=/'] } };
    }
    if (u.hostname === 'www.identityprd.fazenda.sp.gov.br') {
      return { http: 302, headers: { location: 'https://idp.sp.gov.br/auth/realms/idpsp/protocol/openid-connect/auth?x=1' } };
    }
    if (u.hostname === 'idp.sp.gov.br') return { http: 302, headers: { location: LOGIN } };
    if (u.hostname === 'sso.acesso.gov.br') {
      return { http: 200, headers: { 'set-cookie': ['SessionGovProd=B; Domain=.acesso.gov.br'] }, corpo: htmlLogin() };
    }

    return { http: 200, headers: {}, corpo: '<div id="formEmitir"><select id="tipoDocumento"></select></div>' };
  };
  const postCertificado = async pedido => {
    vistos.push({ url: pedido.url, metodo: 'POST', corpo: pedido.corpo, cookie: pedido.headers?.cookie ?? null });

    return depoisDoCertificado === 'sideb'
      ? { http: 303, headers: { location: ENTRADA_SIDEB_SP, 'set-cookie': ['FedAuthC1=C; path=/'] } }
      : { http: 303, headers: { location: LOGIN } };
  };

  return { buscar, postCertificado, vistos };
}

test('SP percorre a cadeia inteira com UM POST de certificado e mede cada salto', async () => {
  const { buscar, postCertificado, vistos } = cadeiaFalsa();
  let t = 1000;
  const r = await percorrerCadeiaSp({ buscar, postCertificado, relogio: () => (t += 7) });

  assert.equal(r.desfecho, 'SESSAO_SIDEB_COM_FORMULARIO');
  assert.equal(r.post_certificado, 1);
  // 4 GETs na ida + 1 POST + 1 GET final do SIDEB.
  assert.deepEqual(r.marcos.map(m => m.etapa), ['GET', 'GET', 'GET', 'GET', 'POST_CERTIFICADO_MTLS', 'GET']);
  assert.ok(r.marcos.every(m => Number.isFinite(m.ms)));
  assert.ok(Number.isFinite(r.total_ms) && r.total_ms > 0);

  // Cookie da camada certa em cada salto: o gov.br nunca recebe o FedAuth do SIDEB.
  const login = vistos.find(v => v.url.startsWith('https://sso.acesso.gov.br'));
  assert.equal(login.cookie, null);
  const post = vistos.find(v => v.metodo === 'POST');
  assert.match(post.cookie, /SessionGovProd=B/);
  assert.equal(post.corpo.includes('login_senha'), false);
  assert.equal(post.corpo, 'operation=login-certificate&_csrf=TOKEN-CSRF&accountId=');
  // E o SIDEB final recebe o FedAuth, não o cookie do gov.br.
  const final = vistos.at(-1);
  assert.match(final.cookie, /FedAuth=A/);
  assert.equal(final.cookie.includes('SessionGovProd'), false);
});

test('SP recusa repetir o certificado quando a cadeia volta ao login', async () => {
  const { buscar, postCertificado } = cadeiaFalsa({ depoisDoCertificado: 'login' });
  await assert.rejects(percorrerCadeiaSp({ buscar, postCertificado }), /CERTIFICADO_SP_SEM_REPETICAO/);
});

test('SP para por teto de saltos em vez de girar na cadeia', async () => {
  const buscar = async () => ({ http: 302, headers: { location: ENTRADA_SIDEB_SP } });
  await assert.rejects(percorrerCadeiaSp({ buscar, postCertificado: async () => ({ http: 500, headers: {} }) }),
    /CADEIA_SP_SALTOS_EXCEDIDOS/);
});

test('SP exige transporte injetado, nunca um default de rede', async () => {
  await assert.rejects(percorrerCadeiaSp({}), /TRANSPORTE_SP_AUSENTE/);
});
