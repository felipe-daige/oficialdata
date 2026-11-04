/** Diagnóstico de sessão: somente rotas públicas e atributos; nunca URL/token/cookie bruto. */
const HOSTS = new Set(['www4.fazenda.sp.gov.br', 'www.identityprd.fazenda.sp.gov.br', 'idp.sp.gov.br', 'sso.acesso.gov.br']);
const ROTAS = new Set(['/SIDEB/CertidaoNegativaDebitos/EmitirECND', '/SIDEB/CertidaoNegativaDebitos/Login',
  '/SIDEB/CertidaoNegativaDebitos/signin-wsfed', '/v003/Sefaz.Identity.STS.IDP_SP.SSO/LoginSSO.aspx',
  '/auth/realms/idpsp/protocol/openid-connect/auth', '/auth/realms/idpsp/broker/govbr/endpoint',
  '/auth/realms/idpsp/login-actions/restart', '/login', '/authorize']);
export function rotaPublicaSp(url) {
  let u;try { u = new URL(url); } catch { return null; }
  if (!HOSTS.has(u.hostname) || u.protocol !== 'https:') return null;
  return { host: u.hostname, rota: ROTAS.has(u.pathname) ? u.pathname : 'OUTRA_ROTA_OMITIDA' };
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
  const ids = new Map(), respostas = [], bloqueados = [];let total = 0;
  const resposta = (id, http, headers, url) => {
    const rota = rotaPublicaSp(url ?? ids.get(id));
    if (rota && respostas.length < 40) respostas.push({ ...rota, http,
      cookies_recebidos: cookiesRecebidosSp(headers), observado_em: new Date().toISOString() });
  };
  const remover = cdp.ouvir(e => {
    if (e.sessionId !== sessao) return;
    const p = e.params;
    if (e.method === 'Network.requestWillBeSent') {
      total++;
      if (ids.size < 80 && rotaPublicaSp(p.request?.url)) ids.set(p.requestId, p.request.url);
      if (p.redirectResponse) resposta(p.requestId, p.redirectResponse.status, p.redirectResponse.headers, p.redirectResponse.url);
    }
    if (e.method === 'Network.responseReceivedExtraInfo') resposta(p.requestId, p.statusCode, p.headers);
  });
  return { registrarBloqueio: (url, metodo) => {
    const r = rotaPublicaSp(url);
    if (bloqueados.length < 20) bloqueados.push({ ...(r ?? { host: 'TERCEIRO_OMITIDO', rota: 'OMITIDA' }), metodo });
  }, resumo: () => ({ requisicoes_observadas: total, respostas, bloqueados,
    renovacao_servidor: respostas.some(r => r.cookies_recebidos.some(c => /^FedAuth/.test(c.nome)))
      ? 'SET_COOKIE_OBSERVADO_NAO_PROVA_EXTENSAO_DE_PRAZO' : 'NAO_COMPROVADA',
    limites: 'Ausência de Set-Cookie não determina TTL interno. Não captura corpos ou valores de cookies.' }),
    fechar() { remover();ids.clear(); } };
}
