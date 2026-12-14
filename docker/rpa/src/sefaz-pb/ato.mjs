/** Ato experimental PB: um clique nativo, um POST ATF, sem solver/callback ou retry. */
import { createHash } from 'node:crypto';
import { FORMULARIO_PB } from './formulario.mjs';

export function planoPb(documento) {
  const cnpj = String(documento ?? '').replace(/[.\/-]/g, '');
  // Qualquer CNPJ desde 08/12/2026; antes, só os dois do piloto. Quem decide o veredito é o parser
  // do Laravel, que só aceita a negativa REGULAR do próprio alvo.
  if (!/^\d{14}$/.test(cnpj) || /^(\d)\1{13}$/.test(cnpj)) throw Error('ALVO_PB_INVALIDO');
  return { uf: 'PB', documento: cnpj, operacao: 'DIA_060 → CNPJ → um Submeter nativo',
    maximo_cliques: 1, maximo_posts_atf: 1, custo_externo_previsto_reais: 0,
    solver_pago: false, proxy_pago: false, fallback_pago: false, gate_aberto: false };
}

export function classificarRequisicaoPb(url, metodo, posts = 0) {
  let u;
  try { u = new URL(url); } catch { return 'BLOQUEAR'; }
  if (['GET', 'HEAD'].includes(metodo)) return 'LIBERAR';
  if (metodo !== 'POST' || u.protocol !== 'https:') return 'BLOQUEAR';
  if (u.origin + u.pathname === FORMULARIO_PB) return posts === 0 ? 'POST_ATF' : 'BLOQUEAR';
  // Requisições do desafio nativo são distintas do ato ATF. Nenhum token é lido/modificado.
  if (['www.google.com', 'www.recaptcha.net'].includes(u.hostname)
    && u.pathname.startsWith('/recaptcha/')) return 'CAPTCHA_NATIVO';
  return 'BLOQUEAR';
}

/** O desafio fica dentro do frame ATF, não necessariamente no documento superior. */
export async function desafioVisivelPb(page) {
  for (const frame of page.frames()) {
    try {
      if (new URL(frame.url()).hostname !== 'www4.sefaz.pb.gov.br') continue;
      if (await frame.evaluate(() => [...document.querySelectorAll('iframe')].some(e => {
        let u;
        try { u = new URL(e.src); } catch { return false; }
        return ['www.google.com', 'www.recaptcha.net'].includes(u.hostname)
          && /\/recaptcha\/.*\/bframe$/.test(u.pathname)
          && !!e.getClientRects().length && getComputedStyle(e).visibility !== 'hidden';
      }))) return true;
    } catch { /* Navegação do frame em andamento; não inventar desafio nem refazer clique. */ }
  }
  return false;
}

export async function vigiarAtoPb(page, { marcarPost } = {}) {
  if (typeof marcarPost !== 'function') throw Error('MARCADOR_PB_OBRIGATORIO');
  const cdp = await page.target().createCDPSession();
  let posts = 0, bloqueados = 0, resposta = null, pendentes = 0;
  cdp.on('Fetch.requestPaused', async e => {
    pendentes++;
    try {
      if (e.responseStatusCode === undefined) {
        const decisao = classificarRequisicaoPb(e.request.url, e.request.method, posts);
        if (decisao === 'BLOQUEAR') {
          bloqueados++;await cdp.send('Fetch.failRequest', { requestId: e.requestId, errorReason: 'Aborted' });return;
        }
        if (decisao === 'POST_ATF') {
          posts++;
          try { await marcarPost({ instante: new Date().toISOString(), posts_atf: posts }); }
          catch { await cdp.send('Fetch.failRequest', { requestId: e.requestId, errorReason: 'Aborted' });
            resposta = { estado: 'MARCADOR_NAO_PERSISTIDO', pdf: false };return; }
        }
      } else if (posts === 1 && e.request.url.split('?')[0] === FORMULARIO_PB) {
        const r = await cdp.send('Fetch.getResponseBody', { requestId: e.requestId });
        const bytes = Buffer.from(r.body, r.base64Encoded ? 'base64' : 'utf8');
        if (bytes.length > 5 * 1024 * 1024) throw Error('CORPO_EXCESSIVO');
        resposta = { estado: 'RESPOSTA_ATF', http: e.responseStatusCode,
          pdf: bytes.subarray(0, 5).toString() === '%PDF-',
          bytes: bytes.subarray(0, 5).toString() === '%PDF-' ? bytes : null,
          sha256: bytes.subarray(0, 5).toString() === '%PDF-' ? createHash('sha256').update(bytes).digest('hex') : null };
      }
      await cdp.send('Fetch.continueRequest', { requestId: e.requestId });
    } catch {
      resposta = { estado: 'CAPTURA_INDETERMINADA_SEM_REPETICAO', pdf: false };
      await cdp.send('Fetch.continueRequest', { requestId: e.requestId }).catch(() => {});
    } finally { pendentes--; }
  });
  await cdp.send('Fetch.enable', { patterns: [{ urlPattern: '*', requestStage: 'Request' },
    { urlPattern: FORMULARIO_PB + '*', requestStage: 'Response' }] });
  return { estado: () => ({ posts, bloqueados, resposta, pendentes }),
    async fechar() { await cdp.send('Fetch.disable').catch(() => {});await cdp.detach().catch(() => {}); } };
}
