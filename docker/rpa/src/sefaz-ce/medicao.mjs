/** CE: Pesquisar pode emitir; reserva durável antes do desafio, sem repetição. */
import { createHash } from 'node:crypto';
export const ENTRADA_CE = 'https://consultapublica.sefaz.ce.gov.br/certidaonegativa/preparar-consultar';
const ORIGEM = new URL(ENTRADA_CE).origin;
export const CONSULTA_CE = ORIGEM + '/certidaonegativa/consultar';
const PDF = ORIGEM + '/certidaonegativa/consultarPdf';
const CAMPOS_PDF = ['tipoDevedor', 'codigoDevedor', 'numCertificado', 'devedor', 'dataRetorno', 'hora', 'razaoSocial', 'dataRetornoValidade'];
function cnpjValidoCe(cnpj) {
  if (!/^\d{14}$/.test(cnpj) || /^(\d)\1{13}$/.test(cnpj)) return false;
  const dv = n => { let s = 0, p = n - 7;for (let i = 0; i < n; i++) { s += Number(cnpj[i]) * p--;if (p < 2) p = 9; } const r = s % 11;return r < 2 ? 0 : 11 - r; };
  return dv(12) === Number(cnpj[12]) && dv(13) === Number(cnpj[13]);
}
/** Piloto de 2 CNPJs até 09/12/2026; desde então qualquer CNPJ numérico válido (só CNPJ: tipoDevedor=2). */
export function planoCe(documento) {
  const doc = String(documento ?? '').replace(/[.\/-]/g, '');
  if (!cnpjValidoCe(doc)) throw Error('ALVO_CE_NAO_AUTORIZADO');
  return { uf: 'CE', documento: doc, maximo_posts: 1, maximo_downloads: 1, solver_pago: false, gate_aberto: false };
}
export function conferirPedidoCe(corpo, plano) {
  const p = new URLSearchParams(corpo), campos = ['tipoDevedor', 'codigoDevedor', 'g-recaptcha-response'];
  if ([...p].length !== campos.length || campos.some(k => p.getAll(k).length !== 1 || !p.get(k)?.trim())
    || p.get('tipoDevedor') !== '2' || !/^(?:\d{14}|\d{2}\.\d{3}\.\d{3}\/\d{4}-\d{2})$/.test(p.get('codigoDevedor'))
    || p.get('codigoDevedor').replace(/[.\/-]/g, '') !== plano.documento) throw Error('PEDIDO_CE_DIVERGENTE');
}
export function conferirDownloadCe(url, plano) {
  const u = new URL(url), p = u.searchParams;
  if (u.origin + u.pathname !== PDF || u.hash || u.username || u.password || [...p].length !== CAMPOS_PDF.length
    || CAMPOS_PDF.some(k => p.getAll(k).length !== 1 || (k !== 'razaoSocial' && (!p.get(k)?.trim() || p.get(k) === 'null')))
    || p.get('tipoDevedor') !== '2' || p.get('codigoDevedor').replace(/[.\/-]/g, '') !== plano.documento
    || !/^\d{1,24}$/.test(p.get('numCertificado'))) throw Error('DOWNLOAD_CE_DIVERGENTE');
  return u.href;
}
export async function vigiarCe(page, plano, { reservarDesafio, marcarPost, marcarDownload, registrarPrivado } = {}) {
  if (![reservarDesafio, marcarPost, marcarDownload, registrarPrivado].every(f => typeof f === 'function')) throw Error('PERSISTENCIA_CE_OBRIGATORIA');
  const cdp = await page.target().createCDPSession(), pendentes = new Set();
  let desafio = false, reservado = false, interrompido = false, posts = 0, downloads = 0, urlPdf = null, htmlRecebido = false;
  let resolverHtml, resolverPdf;
  const html = new Promise(r => { resolverHtml = r; }), pdf = new Promise(r => { resolverPdf = r; });
  const falhar = codigo => { interrompido = true;const r = { estado: 'INDETERMINADO_SEM_REPETICAO', codigo, posts, downloads };resolverHtml(r);resolverPdf(r); };
  cdp.on('Fetch.requestPaused', e => {
    const tarefa = (async () => {
      let bloqueada = false;
      try {
        const u = new URL(e.request.url), rota = u.origin + u.pathname;
        if (e.responseStatusCode === undefined) {
          if (u.hostname === new URL(ORIGEM).hostname && u.protocol !== 'https:') throw Error('CE_EXIGE_TLS');
          if (rota === CONSULTA_CE) {
            if (e.request.method !== 'POST' || u.search || interrompido || !reservado || posts !== 0) throw Error('POST_CE_NAO_AUTORIZADO_OU_REPETIDO');
            conferirPedidoCe(e.request.postData ?? '', plano);posts++;
            await marcarPost({ ...plano, iniciado_em: new Date().toISOString() });
            await registrarPrivado('PEDIDO', { url: e.request.url, corpo: e.request.postData, headers: e.request.headers });
          } else if (rota === PDF) {
            if (e.request.method !== 'GET' || interrompido || !htmlRecebido || downloads !== 0 || urlPdf !== e.request.url) throw Error('DOWNLOAD_CE_NAO_PAREADO_OU_REPETIDO');
            downloads++;await marcarDownload({ url: urlPdf, iniciado_em: new Date().toISOString() });
          } else if (!['GET', 'HEAD'].includes(e.request.method)) {
            const captcha = reservado && !interrompido && e.request.method === 'POST' && u.protocol === 'https:'
              && ['www.google.com', 'www.recaptcha.net'].includes(u.hostname) && u.pathname.startsWith('/recaptcha/');
            if (!captcha) {
              bloqueada = true;await cdp.send('Fetch.failRequest', { requestId: e.requestId, errorReason: 'Aborted' });
              await registrarPrivado('BLOQUEADO', { host: u.hostname, rota: u.pathname, metodo: e.request.method });
              if (u.origin === ORIGEM) falhar('PEDIDO_CE_FORA_CONTRATO');return;
            }
          }
        } else if ([CONSULTA_CE, PDF].includes(rota)) {
          await registrarPrivado('RETORNO', { url: e.request.url, http: e.responseStatusCode, headers: e.responseHeaders ?? [] });
          if (e.responseStatusCode !== 200 || (rota === CONSULTA_CE ? posts !== 1 : downloads !== 1)) { falhar('HTTP_CE_NAO_CONCLUSIVO');return; }
          const r = await cdp.send('Fetch.getResponseBody', { requestId: e.requestId });
          const bytes = Buffer.from(r.body, r.base64Encoded ? 'base64' : 'utf8');
          if (bytes.length > 5 * 1024 * 1024 || !bytes.length) throw Error('CORPO_CE_INVALIDO');
          await registrarPrivado(rota === CONSULTA_CE ? 'HTML' : 'PDF', { bytes });
          const resultado = { http: 200, bytes, sha256: createHash('sha256').update(bytes).digest('hex'), posts, downloads };
          if (rota === CONSULTA_CE) { htmlRecebido = true;resolverHtml({ ...resultado, estado: 'HTML_CAPTURADO_CONFERIR_DESFECHO' }); }
          else resolverPdf({ ...resultado, estado: bytes.subarray(0, 5).toString() === '%PDF-' ? 'PDF_CAPTURADO_CONFERIR_DOCUMENTO' : 'RETORNO_SEM_PDF' });
        }
      } catch (erro) {
        await registrarPrivado('FALHA_CAPTURA', { codigo: /^[A-Z0-9_]+$/.test(erro.message ?? '') ? erro.message : 'FALHA_TECNICA',
          url: e.request.url, metodo: e.request.method, corpo: e.request.postData, headers: e.request.headers, http: e.responseStatusCode }).catch(() => {});
        if (e.responseStatusCode === undefined) { bloqueada = true;await cdp.send('Fetch.failRequest', { requestId: e.requestId, errorReason: 'Aborted' }).catch(() => {}); }
        falhar('CAPTURA_CE_INTERROMPIDA');
      } finally { if (!bloqueada) await cdp.send('Fetch.continueRequest', { requestId: e.requestId }).catch(() => {}); }
    })();
    pendentes.add(tarefa);tarefa.finally(() => pendentes.delete(tarefa));
  });
  await cdp.send('Fetch.enable', { patterns: [{ urlPattern: '*', requestStage: 'Request' }, { urlPattern: ORIGEM + '/certidaonegativa/*', requestStage: 'Response' }] });
  return { html, pdf, estado: () => ({ desafio_iniciado: desafio, posts, downloads, interrompido }),
    async iniciarDesafio(acao) {
      if (desafio || interrompido || typeof acao !== 'function') throw Error('DESAFIO_CE_CONSUMIDO');
      desafio = true;await reservarDesafio({ ...plano, iniciado_em: new Date().toISOString() });reservado = true;await acao();
    },
    prepararDownload(url) {
      if (interrompido || !htmlRecebido || urlPdf !== null) throw Error('DOWNLOAD_CE_NAO_DISPONIVEL');
      urlPdf = conferirDownloadCe(url, plano);return urlPdf;
    },
    async drenar() { await Promise.allSettled([...pendentes]); },
    async fechar() {
      interrompido = true;await Promise.allSettled([...pendentes]);
      // Fecha primeiro a aba descartável: um callback tardio nunca fica sem guarda.
      if (typeof page.close === 'function') await page.close();
      else await cdp.send('Fetch.disable').catch(() => {});
      await cdp.detach().catch(() => {});
    },
  };
}
