/** Contrato diagnóstico: distingue validação hCaptcha do consumo do token pelo gov.br. */
import { createHash } from 'node:crypto';
const digest = s => typeof s === 'string' && s ? createHash('sha256').update(s).digest('hex') : null;
export function snapshotSessaoGovSp({ url, csrf, cookies = [] }) {
  const u = new URL(url);
  if (u.origin !== 'https://sso.acesso.gov.br' || u.pathname !== '/login') throw Error('SNAPSHOT_GOV_SP_FORA_ESCOPO');
  const sessao = cookies.find(c => c.name === 'Session_Gov_Br_Prod' && ['sso.acesso.gov.br', '.sso.acesso.gov.br'].includes(c.domain));
  return { csrf_sha256: digest(csrf), sessao_sha256: digest(sessao?.value), authorization_sha256: digest(u.searchParams.get('authorization_id')),
    observado_em: new Date().toISOString(), autenticacao_servidor_comprovada: false };
}
export function metadadosHeadersGovSp(url, headers = {}, associados = []) {
  const u = new URL(url), h = Object.fromEntries(Object.entries(headers).map(([k,v]) => [k.toLowerCase(),v]));
  if (u.origin !== 'https://sso.acesso.gov.br' || u.pathname !== '/login') throw Error('HEADERS_GOV_SP_FORA_ESCOPO');
  let ref;try { if (h.referer) ref = new URL(h.referer); } catch {}
  const cookies = associados.filter(c => ['sso.acesso.gov.br', '.sso.acesso.gov.br'].includes(c.cookie?.domain)).map(c => ({
    nome: ['Session_Gov_Br_Prod','INGRESSCOOKIE'].includes(c.cookie.name) ? c.cookie.name : 'OUTRO_COOKIE_OMITIDO',
    enviado: Array.isArray(c.blockedReasons) ? c.blockedReasons.length === 0 : null, bloqueios: (c.blockedReasons ?? []).filter(s => /^[A-Za-z]{1,60}$/.test(s)).slice(0,8),
    secure: c.cookie.secure === true, httpOnly: c.cookie.httpOnly === true, sessao: c.cookie.session === true,
    sessao_sha256: c.cookie.name === 'Session_Gov_Br_Prod' ? digest(c.cookie.value) : null,
  }));
  return { origin_confere: h.origin ? h.origin === u.origin : null,
    referer_client_confere: ref ? ref.origin === u.origin && ref.searchParams.get('client_id') === u.searchParams.get('client_id') : null,
    referer_authorization_confere: ref ? ref.origin === u.origin && ref.searchParams.get('authorization_id') === u.searchParams.get('authorization_id') : null,
    conteudo_formulario: typeof h['content-type'] === 'string' ? h['content-type'].startsWith('application/x-www-form-urlencoded') : null,
    cookie_header_presente: Object.hasOwn(h,'cookie') ? typeof h.cookie === 'string' && h.cookie.length > 0 : null, cookies };
}
export function metadadosRetornoGovSp(headers = {}) {
  const h = Object.fromEntries(Object.entries(headers).map(([k,v])=>[k.toLowerCase(),v]));
  const raw=typeof h['set-cookie']==='string'?h['set-cookie']:'';
  const cookies=raw.split(/\n|,(?=\s*[\w.-]+=)/).flatMap(l=>{
    const [par,...attrs]=l.split(';'),nome=par.slice(0,par.indexOf('=')).trim();
    if(!['Session_Gov_Br_Prod','INGRESSCOOKIE'].includes(nome))return[];
    const r={nome,expira:null,max_age:null,secure:false,httpOnly:false};
    for(const a of attrs){const[n,...v]=a.trim().split('='),s=v.join('=');
      if(n.toLowerCase()==='expires'&&Number.isFinite(Date.parse(s)))r.expira=new Date(s).toISOString();
      if(n.toLowerCase()==='max-age'&&/^-?\d{1,9}$/.test(s))r.max_age=Number(s);
      if(n.toLowerCase()==='secure')r.secure=true;if(n.toLowerCase()==='httponly')r.httpOnly=true;
    }return[r];
  });
  return {date_servidor:typeof h.date==='string'&&Number.isFinite(Date.parse(h.date))?new Date(h.date).toISOString():null,cookies};
}
export function compararContinuidadeGovSp(snapshot, pedido, headers) {
  const sessao = headers.cookies?.find(c=>c.nome==='Session_Gov_Br_Prod'&&c.enviado===true);
  return { csrf_igual_ao_dom: snapshot?.csrf_sha256 && pedido.csrf_sha256 ? snapshot.csrf_sha256===pedido.csrf_sha256 : null,
    cookie_sessao_igual_ao_snapshot: snapshot?.sessao_sha256 && sessao?.sessao_sha256 ? snapshot.sessao_sha256===sessao.sessao_sha256 : null };
}
export function etapaCaptchaSp(url) {
  try {
    const u = new URL(url);
    if (u.protocol !== 'https:' || u.username || u.password) return null;
    if (['api.hcaptcha.com', 'hcaptcha.com'].includes(u.hostname) && u.pathname.startsWith('/checkcaptcha/')) return 'VALIDACAO_HCAPTCHA';
    if (u.hostname === 'sso.acesso.gov.br' && u.pathname === '/login') return 'CONSUMO_GOVBR';
  } catch {}
  return null;
}
export function metadadosPedidoCaptchaSp(corpo) {
  if (typeof corpo !== 'string' || Buffer.byteLength(corpo) > 256 * 1024) return { corpo_disponivel: false };
  const p = new URLSearchParams(corpo), nomes = [...p.keys()];
  const token = ['h-captcha-response', 'g-recaptcha-response'].map(k => p.get(k)).find(v => typeof v === 'string' && v.length > 0);
  return { corpo_disponivel: true, campos: [...new Set(nomes)].filter(n => /^[\w-]{1,80}$/.test(n)).slice(0,40),
    captcha_presente: !!token, captcha_tamanho: token?.length ?? 0,
    // Apenas para comparar internamente com o token emitido: nunca é impresso no resumo.
    captcha_sha256: token ? createHash('sha256').update(token).digest('hex') : null,
    csrf_presente: !!p.get('_csrf'), identidade_presente: !!p.get('accountId'),
    csrf_sha256: digest(p.get('_csrf')),
    operacao: ['enter-account-id', 'enter-password', 'login-certificate'].includes(p.get('operation')) ? p.get('operation') : 'OUTRA_OMITIDA' };
}
export function respostaCaptchaSp(etapa, http, corpo) {
  if (etapa === 'CONSUMO_GOVBR') return { etapa, http, atribuicao_http: 'RESPOSTA_FINAL_DA_CADEIA_CAPTURADA', erros_govbr: [...new Set(String(corpo).match(/ERL\d{7}/g) ?? [])] };
  if (etapa !== 'VALIDACAO_HCAPTCHA') throw Error('RESPOSTA_CAPTCHA_SP_FORA_ESCOPO');
  let j;try { j = JSON.parse(corpo); } catch { return { etapa, http, json_conferido: false }; }
  const token = typeof j.generated_pass_UUID === 'string' ? j.generated_pass_UUID : null;
  return { etapa, http, json_conferido: true, aprovado: typeof j.pass === 'boolean' ? j.pass : null,
    token_emitido: !!token, token_sha256: token ? createHash('sha256').update(token).digest('hex') : null,
    validade_anunciada_segundos: Number.isFinite(j.expiration) && j.expiration >= 0 ? j.expiration : null };
}
export function conclusaoCaptchaSp(eventos) {
  const h = eventos.find(e => e.etapa === 'VALIDACAO_HCAPTCHA' && e.json_conferido === true);
  const g = eventos.find(e => e.etapa === 'CONSUMO_GOVBR' && e.erros_govbr?.length);
  if (h?.aprovado === false) return 'HCAPTCHA_NAO_APROVOU_A_CONFIRMACAO';
  if (g && h?.aprovado === true && h.token_emitido) {
    const p = g.pedido;
    if (!p?.captcha_presente) return 'GOVBR_RECEBEU_PEDIDO_SEM_TOKEN_APOS_HCAPTCHA_APROVADO';
    if (h.token_sha256 && p.captcha_sha256 && h.token_sha256 !== p.captcha_sha256) return 'TOKEN_ENVIADO_DIFERE_DA_CAPTURA_DO_WIDGET';
    if (h.token_sha256 && p.captcha_sha256 === h.token_sha256) return 'GOVBR_RECUSOU_TOKEN_PAREADO_DO_HCAPTCHA';
  }
  return 'INDETERMINADO_FALTA_PAREAMENTO';
}
