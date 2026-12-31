/** AM em descoberta: reservar ANTES do captcha, que pode emitir pelo callback nativo. */
import { createHash } from 'node:crypto';
import { identificarHtmlCertidaoAm } from './documento.mjs';
export const ENTRADA_AM = 'https://sistemas.sefaz.am.gov.br/GAE/mnt/dividaAtiva/certidaoNegativa/emitirCertidaoNegativaNaoContPortal.do';
const ORIGEM = new URL(ENTRADA_AM).origin;

export function planoAm(documento, completa = false) {
  const doc = String(documento ?? '').replace(/[.\/-]/g, '');
  // Qualquer CNPJ desde 08/12/2026; antes, só os dois do piloto.
  if (!/^\d{14}$/.test(doc) || /^(\d)\1{13}$/.test(doc) || typeof completa !== 'boolean') throw Error('ALVO_AM_INVALIDO');
  return { documento: doc, completa, uf: 'AM', maximo_posts: 1, maximo_acionamentos_captcha: 1, solver_pago: false, gate_aberto: false };
}
export function conferirPedidoAm(corpo, plano) {
  const p = new URLSearchParams(corpo), campos = ['nrDocumento', 'g-recaptcha-response', 'method', ...(plano.completa ? ['csCompleto'] : [])];
  if ([...p].length !== campos.length || campos.some(k => p.getAll(k).length !== 1)
    || [...p.keys()].some(k => !campos.includes(k)) || p.get('nrDocumento') !== plano.documento
    || p.get('method') !== 'emitir' || !p.get('g-recaptcha-response')?.trim()
    || (plano.completa && p.get('csCompleto') !== 'S')) throw Error('PEDIDO_AM_DIVERGENTE');
}

export async function vigiarAm(page, plano, { reservarDesafio, marcarPost, registrarPrivado } = {}) {
  if (![reservarDesafio, marcarPost, registrarPrivado].every(f => typeof f === 'function')) throw Error('PERSISTENCIA_AM_OBRIGATORIA');
  const cdp = await page.target().createCDPSession();
  let desafio = false, reservaConfirmada = false, interrompido = false, posts = 0, resolver;const pendentes = new Set();
  const promessa = new Promise(r => { resolver = r; });
  const falhar = codigo => { interrompido = true;resolver({ estado: 'INDETERMINADO_SEM_REPETICAO', codigo, posts, emissao_confirmada: false }); };
  cdp.on('Fetch.requestPaused', e => {
    const tarefa = (async () => {
      let bloqueada = false;
      try {
        const u = new URL(e.request.url), emissor = u.origin + u.pathname === ENTRADA_AM;
        if (e.responseStatusCode === undefined) {
          if (e.request.method === 'POST' && emissor) {
            if (interrompido || !reservaConfirmada || posts !== 0) throw Error('POST_AM_NAO_AUTORIZADO_OU_REPETIDO');
            conferirPedidoAm(e.request.postData ?? '', plano);posts++;
            await marcarPost({ ...plano, iniciado_em: new Date().toISOString() });
            await registrarPrivado('PEDIDO', { url: e.request.url, corpo: e.request.postData, headers: e.request.headers });
          } else if (!['GET', 'HEAD'].includes(e.request.method)) {
            const captcha = !interrompido && reservaConfirmada && e.request.method === 'POST' && u.protocol === 'https:'
              && ['www.google.com', 'www.recaptcha.net'].includes(u.hostname) && u.pathname.startsWith('/recaptcha/');
            if (!captcha) {
              bloqueada = true;
              await cdp.send('Fetch.failRequest', { requestId: e.requestId, errorReason: 'Aborted' });
              await registrarPrivado('PEDIDO_BLOQUEADO', { url: e.request.url, metodo: e.request.method, headers: e.request.headers });
              if (u.origin === ORIGEM) falhar('PEDIDO_AM_FORA_CONTRATO_BLOQUEADO');
              return;
            }
          }
          if (u.hostname === 'sistemas.sefaz.am.gov.br' && u.protocol !== 'https:') throw Error('AM_EXIGE_TLS');
        } else if (u.origin === ORIGEM && posts === 1) {
          await registrarPrivado('RETORNO', { url: e.request.url, http: e.responseStatusCode, headers: e.responseHeaders ?? [] });
          if (e.responseStatusCode >= 200 && e.responseStatusCode < 300) {
            const r = await cdp.send('Fetch.getResponseBody', { requestId: e.requestId });
            const bytes = Buffer.from(r.body, r.base64Encoded ? 'base64' : 'utf8');
            if (bytes.length > 5 * 1024 * 1024) throw Error('CORPO_AM_EXCESSIVO');
            await registrarPrivado('CORPO', { url: e.request.url, bytes });
            if (bytes.subarray(0, 5).toString() === '%PDF-') resolver({ estado: 'PDF_CAPTURADO_NAO_HOMOLOGADO', bytes,
              sha256: createHash('sha256').update(bytes).digest('hex'), posts, identidade_e_escopo: 'CONFERIR_ORIGINAL' });
            else if (emissor) {
              const tipo = e.responseHeaders?.find(h => h.name.toLowerCase() === 'content-type')?.value;
              const documento = identificarHtmlCertidaoAm(bytes, tipo, plano.documento);
              if (documento) resolver({ estado: 'HTML_OFICIAL_CAPTURADO_NAO_HOMOLOGADO', bytes,
                sha256: createHash('sha256').update(bytes).digest('hex'), posts, documento });
            }
          }
        }
      } catch {
        if (e.responseStatusCode === undefined) { bloqueada = true;await cdp.send('Fetch.failRequest', { requestId: e.requestId, errorReason: 'Aborted' }).catch(() => {}); }
        falhar('CAPTURA_AM_INTERROMPIDA');
      } finally { if (!bloqueada) await cdp.send('Fetch.continueRequest', { requestId: e.requestId }).catch(() => {}); }
    })();
    pendentes.add(tarefa);tarefa.finally(() => pendentes.delete(tarefa));
  });
  await cdp.send('Fetch.enable', { patterns: [{ urlPattern: '*', requestStage: 'Request' }, { urlPattern: ORIGEM + '/*', requestStage: 'Response' }] });
  const drenar = () => Promise.allSettled([...pendentes]);
  const parar = async () => {
    interrompido = true;
    await drenar();
  };
  return {
    estado: () => ({ desafio_iniciado: desafio, posts }), resultado: promessa,
    async iniciarDesafio(acionarNativo) {
      if (desafio || typeof acionarNativo !== 'function') throw Error('DESAFIO_AM_JA_CONSUMIDO');
      desafio = true;
      await reservarDesafio({ ...plano, iniciado_em: new Date().toISOString() });
      reservaConfirmada = true;
      await acionarNativo();
    },
    drenar, parar,
    async fechar() { await parar();await cdp.send('Fetch.disable');await cdp.detach(); },
  };
}
