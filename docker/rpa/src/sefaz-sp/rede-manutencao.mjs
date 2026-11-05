/** Diagnóstico de sessão: somente rotas públicas e atributos; nunca URL/token/cookie bruto. */
const HOSTS = new Set(['www4.fazenda.sp.gov.br', 'www.identityprd.fazenda.sp.gov.br', 'idp.sp.gov.br', 'sso.acesso.gov.br', 'acesso.gov.br', 'contas.acesso.gov.br']);
const AUXILIARES = new Set(['hcaptcha.com', 'api.hcaptcha.com', 'newassets.hcaptcha.com', 'js.hcaptcha.com', 'www.google.com', 'www.recaptcha.net']);
const ROTAS = new Set(['/SIDEB/CertidaoNegativaDebitos/EmitirECND', '/SIDEB/CertidaoNegativaDebitos/Login',
  '/SIDEB/CertidaoNegativaDebitos/signin-wsfed', '/v003/Sefaz.Identity.STS.IDP_SP.SSO/LoginSSO.aspx',
  '/v003/Sefaz.Identity.STS.PortalSSO/LoginPortalSSO.aspx', '/v003/Sefaz.Identity.STS.PortalSSO/Account/Login.aspx',
  '/auth/realms/idpsp/protocol/openid-connect/auth', '/auth/realms/idpsp/broker/govbr/endpoint',
  '/auth/realms/idpsp/login-actions/restart', '/auth/realms/idpsp/protocol/openid-connect/token', '/login', '/authorize']);
/** Só valores de protocolo conhecidos; claims, CPF, state, nonce e códigos nunca saem. */
export function parametrosAutenticacaoSp(u) {
  if (!(u instanceof URL)) u = new URL(u);
  const q = u.searchParams, r = {};
  for (const [nome, permitidos] of [['prompt', ['none', 'login', 'consent', 'select_account']], ['response_type', ['code', 'id_token', 'token']]]) {
    if (!q.has(nome)) continue;
    if (nome === 'prompt' && q.get(nome) === '') { r.prompt = '';r.prompt_vazio = true;continue; }
    const valores = q.get(nome).split(' ');
    r[nome] = valores.length <= 4 && valores.every(v => permitidos.includes(v)) ? valores.join(' ') : 'VALOR_OMITIDO';
  }
  for (const nome of ['max_age', 'wfresh']) if (q.has(nome)) r[nome] = /^\d{1,7}$/.test(q.get(nome)) ? Number(q.get(nome)) : 'VALOR_OMITIDO';
  if (q.has('scope')) r.escopos = ['openid', 'offline_access'].filter(v => q.get('scope').split(' ').includes(v));
  if (q.has('client_id')) r.client_id_presente = true;
  if (q.has('redirect_uri')) {
    try { const d = new URL(q.get('redirect_uri'));r.retorno = rotaPublicaSp(d.origin + d.pathname); } catch { r.retorno = null; }
  }
  if (q.has('wa')) r.wa = q.get('wa') === 'wsignin1.0' ? 'wsignin1.0' : 'VALOR_OMITIDO';
  return Object.keys(r).length ? r : null;
}
/** Diagnóstico de prazos anunciados na federação; não valida nem reutiliza uma assertion. */
export function metadadosFederacaoSp(corpo) {
  if (typeof corpo !== 'string' || corpo.length > 1024 * 1024) return null;
  const p = new URLSearchParams(corpo);if (p.getAll('wresult').length !== 1) return null;
  const xml = p.get('wresult'), prazos = {};
  for (const nome of ['NotBefore', 'NotOnOrAfter', 'AuthnInstant', 'AuthenticationInstant', 'SessionNotOnOrAfter']) {
    const encontrados = [...xml.matchAll(new RegExp('\\b' + nome + '=["\']([^"\']{1,40})["\']', 'g'))]
      .slice(0, 8).map(m => m[1]).filter(v => /^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\d(?:\.\d{1,7})?Z$/.test(v) && Number.isFinite(Date.parse(v)))
      .map(v => new Date(v).toISOString());
    if (encontrados.length) prazos[nome] = [...new Set(encontrados)];
  }
  return { wresult_presente: true, prazos, assinatura_validada: false,
    limite: 'Prazos anunciados pela federação não demonstram TTL efetivo do SIDEB nem renovação.' };
}
export function rotaPublicaSp(url) {
  let u;try { u = new URL(url); } catch { return null; }
  if (!HOSTS.has(u.hostname) || u.protocol !== 'https:') return null;
  return { host: u.hostname, rota: ROTAS.has(u.pathname) ? u.pathname : 'OUTRA_ROTA_OMITIDA', autenticacao: parametrosAutenticacaoSp(u) };
}
export function cookiesRecebidosSp(headers) {
  const header = Object.entries(headers ?? {}).find(([k]) => k.toLowerCase() === 'set-cookie')?.[1];
  if (typeof header !== 'string') return [];
  return header.split(/\n|,(?=\s*[\w.-]+=)/).flatMap(linha => {
    const [par, ...atributos] = linha.split(';'), i = par.indexOf('='), nome = par.slice(0, i).trim();
    if (i < 1 || !/^(?:FedAuth(?:C?\d+)?|KEYCLOAK_SESSION|KEYCLOAK_IDENTITY|AUTH_SESSION_ID|ASP.NET_SessionId)$/.test(nome)) return [];
    const r = { nome, expires: null, max_age: null, httponly: false, secure: false };
    for (const a of atributos) {
      const [n, ...vs] = a.trim().split('='), v = vs.join('=').trim();
      if (n.toLowerCase() === 'expires' && Number.isFinite(Date.parse(v))) r.expires = new Date(v).toISOString();
      if (n.toLowerCase() === 'max-age' && /^-?\d{1,9}$/.test(v)) r.max_age = Number(v);
      if (n.toLowerCase() === 'httponly') r.httponly = true;
      if (n.toLowerCase() === 'secure') r.secure = true;
    }
    return [r];
  });
}
export function observarRedeManutencaoSp(cdp, sessao) {
  const ids = new Map(), respostas = [], bloqueados = [], pedidos = [], cookiesEnviados = [];let total = 0, seq = 0;
  const resposta = (id, http, headers, url) => {
    const rota = rotaPublicaSp(url ?? ids.get(id));
    if (rota && respostas.length < 40) respostas.push({ ordem: ++seq, ...rota, http, destino_redirecionamento: (() => {
      const location = Object.entries(headers ?? {}).find(([k]) => k.toLowerCase() === 'location')?.[1];
      if (typeof location !== 'string') return null;
      try { return rotaPublicaSp(new URL(location, url ?? ids.get(id)).href); } catch { return null; }
    })(),
      cookies_recebidos: cookiesRecebidosSp(headers), observado_em: new Date().toISOString() });
  };
  const remover = cdp.ouvir(e => {
    if (e.sessionId !== sessao) return;
    const p = e.params;
    if (e.method === 'Network.requestWillBeSent') {
      total++;
      if (ids.size < 80 && rotaPublicaSp(p.request?.url)) {
        ids.set(p.requestId, p.request.url);
        if (pedidos.length < 80) pedidos.push({ ordem: ++seq, ...rotaPublicaSp(p.request.url), metodo: p.request.method,
          federacao: rotaPublicaSp(p.request.url).rota === '/SIDEB/CertidaoNegativaDebitos/signin-wsfed' && p.request.method === 'POST' ? metadadosFederacaoSp(p.request.postData) : null,
          iniciador: ['script', 'parser', 'other', 'preload'].includes(p.initiator?.type) ? p.initiator.type : 'OUTRO',
          observado_em: new Date().toISOString() });
      }
      if (p.redirectResponse) resposta(p.requestId, p.redirectResponse.status, p.redirectResponse.headers, p.redirectResponse.url);
    }
    if (e.method === 'Network.requestWillBeSentExtraInfo' && ids.has(p.requestId) && cookiesEnviados.length < 80) {
      const cookies = (p.associatedCookies ?? []).filter(x => /^(?:FedAuth(?:C?\d+)?|KEYCLOAK_SESSION|KEYCLOAK_IDENTITY|AUTH_SESSION_ID|ASP.NET_SessionId)$/.test(x.cookie?.name ?? ''))
        .map(x => ({ nome: x.cookie.name, enviado: !(x.blockedReasons?.length), bloqueios: (x.blockedReasons ?? []).filter(x => /^[A-Za-z]{1,50}$/.test(x)).slice(0, 8) }));
      cookiesEnviados.push({ ordem: ++seq, ...rotaPublicaSp(ids.get(p.requestId)), cookies });
    }
    if (e.method === 'Network.responseReceivedExtraInfo') resposta(p.requestId, p.statusCode, p.headers);
  });
  return { registrarBloqueio: (url, metodo) => {
    let r = rotaPublicaSp(url);
    if (!r) { try { const u = new URL(url);if (AUXILIARES.has(u.hostname)) r = { host: u.hostname, rota: 'AUXILIAR_CAPTCHA_CAMINHO_OMITIDO' }; } catch {} }
    if (bloqueados.length < 20) bloqueados.push({ ...(r ?? { host: 'TERCEIRO_OMITIDO', rota: 'OMITIDA' }), metodo });
  }, resumo: () => ({ requisicoes_observadas: total, pedidos, cookies_enviados: cookiesEnviados, respostas, bloqueados,
    renovacao_servidor: respostas.some(r => r.cookies_recebidos.some(c => /^FedAuth/.test(c.nome)))
      ? 'SET_COOKIE_OBSERVADO_NAO_PROVA_EXTENSAO_DE_PRAZO' : 'NAO_COMPROVADA',
    limites: 'Ausência de Set-Cookie não determina TTL interno. Não captura corpos ou valores de cookies.' }),
    fechar() { remover();ids.clear(); } };
}
