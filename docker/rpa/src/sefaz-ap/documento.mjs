/** Captura antes do visualizador PDF, conforme precedente do RPA MPSP. */
import { EMISSAO } from './formulario.mjs';

export function lerCorpoOriginal(evento, corpo) {
  const bytes = Buffer.from(corpo.body, corpo.base64Encoded ? 'base64' : 'utf8');
  if (bytes.length > 5 * 1024 * 1024) throw Error('Documento AP excedeu o limite de 5 MB.');
  return { http: evento.responseStatusCode, bytes,
    pdf: evento.responseStatusCode === 200 && bytes.subarray(0, 5).toString() === '%PDF-' };
}

/** Um CDP controla request e response, sem disputar Fetch.enable com Puppeteer. */
export async function vigiarDocumento(popup, { timeout = 40000, url = EMISSAO } = {}) {
  const cdp = await popup.target().createCDPSession();
  let submissoes = 0;
  let resolver;
  const resultado = new Promise(resolve => { resolver = resolve; });
  const timer = setTimeout(() => resolver({ http: null, pdf: false, bytes: Buffer.alloc(0),
    falha: 'A SEFAZ-AP não entregou o documento dentro do orçamento.' }), timeout);
  timer.unref?.();
  cdp.on('Fetch.requestPaused', async e => {
    try {
      if (e.responseStatusCode === undefined) {
        if (e.request.method === 'POST') {
          if (e.request.url.split('?')[0] !== url || submissoes >= 1) {
            await cdp.send('Fetch.failRequest', { requestId: e.requestId, errorReason: 'Aborted' });
            resolver({ http: null, pdf: false, bytes: Buffer.alloc(0), falha: 'POST adicional bloqueado; não repetir emissão.' });
            return;
          }
          submissoes++;
        }
      } else if (e.request.url.split('?')[0] === url) {
        const corpo = await cdp.send('Fetch.getResponseBody', { requestId: e.requestId });
        resolver(lerCorpoOriginal(e, corpo));
      }
    } catch (e) {
      resolver({ http: null, pdf: false, bytes: Buffer.alloc(0), falha: e.message });
    } finally {
      await cdp.send('Fetch.continueRequest', { requestId: e.requestId }).catch(() => {});
    }
  });
  await cdp.send('Fetch.enable', { patterns: [
    { urlPattern: '*', requestStage: 'Request' },
    { urlPattern: `${url}*`, requestStage: 'Response' },
  ] });
  return {
    async esperar() { return { ...await resultado, submissoes }; },
    async fechar() { clearTimeout(timer); await cdp.send('Fetch.disable').catch(() => {}); await cdp.detach().catch(() => {}); },
  };
}
