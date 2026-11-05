/** Diagnóstico pareado do widget: detalhes só no registrador cifrado; resumo sem URLs. */
const HOSTS = new Set(['sso.acesso.gov.br', 'certificado.sso.acesso.gov.br', 'www4.fazenda.sp.gov.br',
  'www.identityprd.fazenda.sp.gov.br', 'idp.sp.gov.br']);
export function dominioCapturaSp(url) {
  try {
    const u = new URL(url);
    if (u.protocol !== 'https:') return 'TERCEIRO_OMITIDO';
    if (u.hostname.endsWith('.w.hcaptcha.com')) return 'SUBDOMINIO_WIDGET_HCAPTCHA_OMITIDO';
    return HOSTS.has(u.hostname) || ['hcaptcha.com', 'api.hcaptcha.com', 'api2.hcaptcha.com',
      'js.hcaptcha.com', 'newassets.hcaptcha.com', 'imgs.hcaptcha.com'].includes(u.hostname) ? u.hostname : 'TERCEIRO_OMITIDO';
  } catch { return 'TERCEIRO_OMITIDO'; }
}
/** Preflight medido na captura; não muda captcha, payload, OAuth ou destino do certificado. */
export function preflightCaptchaCertificadoSp({ url, metodo, headers = {} }) {
  try {
    const u = new URL(url);
    return ['https://api.hcaptcha.com', 'https://hcaptcha.com'].includes(u.origin) && !u.username && !u.password && !u.hash
      && u.href.length <= 16384
      && (/^\/getcaptcha\/[a-f0-9-]{36}$/.test(u.pathname)
        || /^\/checkcaptcha\/[a-f0-9-]{36}\/[A-Za-z0-9_.-]{16,8192}$/.test(u.pathname)) && metodo === 'OPTIONS'
      && headers.origin === 'https://newassets.hcaptcha.com'
      && headers['access-control-request-method'] === 'POST'
      && headers['access-control-request-headers'] === 'content-type';
  } catch { return false; }
}
const ERROS = new Set(['net::ERR_FAILED', 'net::ERR_ABORTED', 'net::ERR_BLOCKED_BY_CLIENT',
  'net::ERR_CONNECTION_RESET', 'net::ERR_CONNECTION_CLOSED', 'net::ERR_CONNECTION_TIMED_OUT',
  'net::ERR_TIMED_OUT', 'net::ERR_NAME_NOT_RESOLVED', 'net::ERR_CERT_AUTHORITY_INVALID',
  'net::ERR_HTTP2_PROTOCOL_ERROR', 'net::ERR_INTERNET_DISCONNECTED']);
export function criarCapturaCertificadoSp({ registrar, limite = 600 }) {
  const locais = new WeakSet(), contagens = new Map();let eventos = 0, omitidos = 0;
  const contar = (tipo, url, extra = {}) => {
    const item = { tipo, dominio: dominioCapturaSp(url), ...extra }, chave = JSON.stringify(item);
    const atual = contagens.get(chave) ?? { ...item, total: 0 };atual.total++;contagens.set(chave, atual);
  };
  const privado = async (tipo, dados) => {
    if (eventos++ >= limite) { omitidos++;return; }
    await registrar('REDE_' + tipo, { ...dados, observado_em: new Date().toISOString() });
  };
  return {
    async pedido(q) {
      contar('PEDIDO', q.url());
      await privado('PEDIDO', { url: q.url(), metodo: q.method(), corpo: q.postData(), headers: q.headers() });
    },
    async bloqueio(q) {
      locais.add(q);contar('ABORTO_LOCAL_GUARDA', q.url());
      await privado('ABORTO_LOCAL_GUARDA', { url: q.url(), metodo: q.method() });
    },
    async falha(q) {
      const erro = q.failure()?.errorText, local = locais.has(q);
      contar(local ? 'FALHA_APOS_ABORTO_LOCAL' : 'FALHA_SEM_ABORTO_LOCAL', q.url(),
        { codigo: ERROS.has(erro) ? erro : 'OUTRO_OMITIDO' });
      await privado('FALHA', { url: q.url(), metodo: q.method(), erro, aborto_local: local });
    },
    async resposta(r) {
      contar('RESPOSTA', r.url(), { http: r.status() });
      await privado('RESPOSTA', { url: r.url(), http: r.status(), headers: r.headers() });
    },
    async cdp(tipo, dados) {
      // IDs, URLs, mensagens e detalhes de transporte nunca entram no resumo público.
      await privado('CDP_' + tipo, dados);
    },
    resumo: () => ({ eventos: [...contagens.values()], eventos_omitidos: omitidos,
      limite: 'Falha sem aborto local não determina causa remota; HTTP e CDP precisam ser correlacionados na captura cifrada.' }),
  };
}

export function conferirHistoricoCapturaSp(resultados, nomes) {
  const estados = ['INDETERMINADO_SEM_REPETICAO', 'DESAFIO_VISUAL_IDENTIFICADO_SEM_RESOLVER',
    'DESAFIO_VISUAL_IDENTIFICADO_SEM_RESOLVER'];
  return resultados.length === 3 && resultados.every((r, i) => r?.estado === estados[i]
    && r.post_certificado === 0 && r.emissao === false && r.gasto_externo_reais === 0)
    && !nomes.some(n => /CERTIFICADO_POST_RESERVADO|certificado-post-unico-reserva/.test(n));
}
