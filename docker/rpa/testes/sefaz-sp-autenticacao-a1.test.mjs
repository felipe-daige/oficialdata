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

test('SP descarta cookie acima de 4096 B, como qualquer navegador faz', () => {
  // 🔴 Medido em 06/11,16h12: o Keycloak do idp.sp.gov.br emite KC_RESTART com 5.930 B. A RFC 6265
  // §6.1 só obriga o cliente a guardar 4096 B por cookie, e os navegadores DESCARTAM o que passa
  // disso — é por isso que o Chrome atravessa a camada e nós levávamos 431: nosso pote guardava um
  // cookie que navegador nenhum guarda, e o pedido ia a ~9,6 KB contra um teto de 8 KB da borda.
  const pote = criarPoteCookies();
  pote.guardar('idp.sp.gov.br', [
    'AUTH_SESSION_ID=abc; Version=1;Path=/auth/realms/idpsp/;Secure;HttpOnly;SameSite=None',
    'KC_RESTART=' + 'z'.repeat(5930) + '; Version=1;Path=/auth/realms/idpsp/;Secure;HttpOnly',
    'afinidade=xyz; path=/',
  ]);
  const cabecalho = pote.cabecalho('idp.sp.gov.br');
  assert.equal(cabecalho.includes('KC_RESTART'), false, 'KC_RESTART de 5.930 B nao pode ser guardado');
  assert.match(cabecalho, /AUTH_SESSION_ID=abc/);
  assert.match(cabecalho, /afinidade=xyz/);
  assert.ok(Buffer.byteLength(cabecalho) < 4096, 'cabecalho cabe no teto da borda: ' + Buffer.byteLength(cabecalho));
});

test('SP guarda cookie exatamente no limite e recusa o primeiro byte acima', () => {
  const pote = criarPoteCookies();
  const nome = 'C';
  pote.guardar('idp.sp.gov.br', [nome + '=' + 'z'.repeat(4096 - nome.length - 1)]);
  assert.match(pote.cabecalho('idp.sp.gov.br'), /^C=z+$/);

  const outro = criarPoteCookies();
  outro.guardar('idp.sp.gov.br', [nome + '=' + 'z'.repeat(4096 - nome.length)]);
  assert.equal(outro.cabecalho('idp.sp.gov.br'), null);
});

test('SP cookie grande nao apaga o que ja estava guardado', () => {
  // Recusar o novo valor nao pode virar remocao silenciosa do anterior.
  const pote = criarPoteCookies();
  pote.guardar('idp.sp.gov.br', ['KC_RESTART=pequeno']);
  pote.guardar('idp.sp.gov.br', ['KC_RESTART=' + 'z'.repeat(5000)]);
  assert.match(pote.cabecalho('idp.sp.gov.br'), /KC_RESTART=pequeno/);
});

test('SP honra o ULTIMO Domain quando a origem manda o atributo duas vezes', () => {
  // 🔴 Linha real do gov.br, medida em 06/11,16h15 — dois `domain=` no mesmo Set-Cookie:
  // `INGRESSCOOKIE=...; path=/; domain=certificado.sso.acesso.gov.br; domain=sso.acesso.gov.br; ...`
  // A RFC 6265 §5.3 processa os atributos em ordem e o último sobrescreve; ler o PRIMEIRO fazia o
  // cookie parecer de terceiro e ser descartado. Sem ele a afinidade de pod do ingress se perde e o
  // login do gov.br devolve 500 — foi exatamente o que aconteceu.
  const pote = criarPoteCookies();
  pote.guardar('sso.acesso.gov.br', [
    'INGRESSCOOKIE=1c144a70a0d61fe0; path=/; domain=certificado.sso.acesso.gov.br; domain=sso.acesso.gov.br; HttpOnly; Secure; SameSite=None',
  ]);
  assert.match(pote.cabecalho('sso.acesso.gov.br'), /INGRESSCOOKIE=1c144a70a0d61fe0/);
  // E o mesmo cookie precisa chegar ao host do POST do certificado, que é subdomínio do declarado.
  assert.match(pote.cabecalho('certificado.sso.acesso.gov.br'), /INGRESSCOOKIE=1c144a70a0d61fe0/);
});

test('SP ainda descarta Domain de terceiro quando o ultimo tambem nao casa', () => {
  const pote = criarPoteCookies();
  pote.guardar('sso.acesso.gov.br', ['X=1; domain=sso.acesso.gov.br; domain=exemplo.com']);
  assert.equal(pote.cabecalho('sso.acesso.gov.br'), null);
  assert.equal(pote.cabecalho('exemplo.com'), null);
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
