/** Metadados somente. Validade do cookie no cliente não comprova autenticação no servidor. */
const DOMINIOS = new Map([
  ['www4.fazenda.sp.gov.br', 'SIDEB'],
  ['www.identityprd.fazenda.sp.gov.br', 'SSO_SEFAZ'],
  ['idp.sp.gov.br', 'IDP_SP'], ['sso.acesso.gov.br', 'GOVBR'], ['acesso.gov.br', 'GOVBR'],
]);
const NOMES = /^(?:FedAuth(?:C?\d+)?|KEYCLOAK_SESSION|KEYCLOAK_IDENTITY|KEYCLOAK_REMEMBER_ME|AUTH_SESSION_ID|AUTH_SESSION_ID_LEGACY|KC_RESTART|ASP.NET_SessionId|JSESSIONID|SESSION|session|sessionid|INGRESSCOOKIE|INGRESS_COOKIE)$/;
const CAMINHOS = new Set(['/', '/SIDEB/CertidaoNegativaDebitos', '/auth/realms/idpsp/', '/auth/realms/govbr/', '/auth/realms/']);
export function metadadosCamadasSp(cookies, anteriores = [], agora = Date.now()) {
  return [...DOMINIOS].map(([dominio, camada]) => {
    const todos = cookies.filter(c => c.domain?.replace(/^\./, '') === dominio);
    return { camada, dominio, cookies_omitidos: todos.filter(c => !NOMES.test(c.name)).length,
      cookies: todos.filter(c => NOMES.test(c.name)).slice(0, 40).map(c => {
        const anterior = anteriores.find(a => a.name === c.name && a.domain === c.domain && a.path === c.path);
        const prazo = Number.isFinite(c.expires) && c.expires > 0 ? c.expires * 1000 : null;
        return { nome: c.name, caminho: CAMINHOS.has(c.path) ? c.path : 'OUTRO_CAMINHO_OMITIDO',
          sessao_cliente: c.session === true, expira_cliente_em: prazo === null ? null : new Date(prazo).toISOString(),
          expirado_no_cliente: prazo === null ? null : prazo <= agora, secure: c.secure === true, httponly: c.httpOnly === true,
          alterado_nesta_rodada: anterior ? anterior.value !== c.value : null };
      }), autentica_servidor: 'NAO_DETERMINADO_POR_COOKIE' };
  });
}
