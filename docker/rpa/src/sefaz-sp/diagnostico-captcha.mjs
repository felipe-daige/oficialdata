/** Contrato diagnóstico: distingue validação hCaptcha do consumo do token pelo gov.br. */
import { createHash } from 'node:crypto';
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
    operacao: ['enter-account-id', 'enter-password', 'login-certificate'].includes(p.get('operation')) ? p.get('operation') : 'OUTRA_OMITIDA' };
}
export function respostaCaptchaSp(etapa, http, corpo) {
  if (etapa === 'CONSUMO_GOVBR') return { etapa, http, erros_govbr: [...new Set(String(corpo).match(/ERL\d{7}/g) ?? [])] };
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
