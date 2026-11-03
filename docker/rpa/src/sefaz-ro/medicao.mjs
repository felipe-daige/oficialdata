/** RO em descoberta: captura controlada, sem provider/rota emissora publicada. */
import { createHash } from 'node:crypto';
import { capturarRedeRo } from './rede.mjs';
export const ENTRADA_RO = 'https://portalcontribuinte.sefin.ro.gov.br/Publico/certidaoNegativa.jsp';
export const RESULTADO_RO = new URL('certidaoNegativaResultado.jsp', ENTRADA_RO).href;
const ORIGEM = new URL(ENTRADA_RO).origin;

export function planoRo(documento) {
  const doc = String(documento ?? '').replace(/[.\/-]/g, '');
  if (!['63112970000107', '44230464000160'].includes(doc)) throw Error('ALVO_RO_NAO_AUTORIZADO');
  return { uf: 'RO', documento: doc, posts_maximos: 1, solver_pago: false, gate_aberto: false };
}
export function conferirPedidoRo(corpo, plano, texto) {
  const p = new URLSearchParams(corpo);
  const esperado = { tipoParametro: '3', pCpf: plano.documento, sefin_response: texto,
    Submit2: 'Enviar', servico: '02' };
  if (!/^[a-zA-Z0-9]{4}$/.test(texto ?? '') || [...p].length !== 5
    || Object.entries(esperado).some(([k, v]) => p.getAll(k).length !== 1 || p.get(k) !== v)) throw Error('PEDIDO_RO_DIVERGENTE');
}
/** Location completo pertence ao checkpoint privado, jamais ao resumo/log. */
export function resumirRetornoRo(http, location) {
  let destino;try { destino = location ? new URL(location, RESULTADO_RO) : null; } catch {}
  const mesmoHost = destino?.hostname === new URL(ORIGEM).hostname;
  const formulario = mesmoHost && destino.pathname === new URL(ENTRADA_RO).pathname;
  return { http, redirecionamento: http >= 300 && http < 400, mesmo_host: !!mesmoHost,
    rota: formulario ? '/Publico/certidaoNegativa.jsp' : 'NAO_IDENTIFICADA',
    erro_generico: formulario && destino.searchParams.get('tipo') === 'erro',
    esquema_destino: mesmoHost ? destino.protocol : null, causa: 'NAO_DETERMINADA' };
}
export async function vigiarRo(page, plano, { texto, marcarInicio, registrarPrivado, timeout = 30000 } = {}) {
  if (typeof marcarInicio !== 'function' || typeof registrarPrivado !== 'function'
    || !/^[a-zA-Z0-9]{4}$/.test(texto ?? '')) throw Error('CAPTURA_PAREADA_RO_OBRIGATORIA');
  const cdp = await page.target().createCDPSession();let posts = 0, resolver, timer;
  const rede = await capturarRedeRo(cdp, RESULTADO_RO, registrarPrivado);
  const promessa = new Promise(r => { resolver = r; });
  const falha = codigo => resolver({ estado: 'FALHA', codigo, posts, recuperavel: false });
  cdp.on('Fetch.requestPaused', async e => {
    let bloqueou = false;
    try {
      const u = new URL(e.request.url), emissor = u.origin + u.pathname === RESULTADO_RO;
      if (e.responseStatusCode === undefined) {
        if (emissor) {
          if (e.request.method !== 'POST' || posts !== 0) throw Error('POST_RO_ADICIONAL');
          conferirPedidoRo(e.request.postData ?? '', plano, texto);
          posts++; // Síncrono: reserva antes de aguardar disco ou outra requisição.
          await rede.drenar(); // Falha de diagnóstico não autoriza transmitir outro ato.
          await marcarInicio({ ...plano, iniciado_em: new Date().toISOString() });
          await registrarPrivado('PEDIDO', { url: e.request.url, corpo: e.request.postData, headers: e.request.headers });
        } else if (!['GET', 'HEAD'].includes(e.request.method)) {
          const desafio = e.request.method === 'POST' && u.protocol === 'https:'
            && ['www.google.com', 'www.recaptcha.net'].includes(u.hostname) && u.pathname.startsWith('/recaptcha/');
          if (!desafio) {
            if (u.hostname === new URL(ORIGEM).hostname) throw Error('REQUISICAO_RO_FORA_CONTRATO');
            bloqueou = true;await cdp.send('Fetch.failRequest', { requestId: e.requestId, errorReason: 'Aborted' });return;
          }
        }
        if (u.hostname === new URL(ORIGEM).hostname && u.protocol !== 'https:') throw Error('RO_EXIGE_TLS');
      } else if (posts === 1 && u.origin === ORIGEM) {
        const headers = e.responseHeaders ?? [];
        if (emissor) {
          await registrarPrivado('RETORNO', { url: e.request.url, http: e.responseStatusCode, headers });
          const retorno = resumirRetornoRo(e.responseStatusCode, headers.find(h => h.name.toLowerCase() === 'location')?.value);
          if (retorno.erro_generico) resolver({ estado: 'FALHA', codigo: 'ORIGEM_RO_ERRO_GENERICO', retorno, posts, recuperavel: false });
        }
        if (e.responseStatusCode >= 200 && e.responseStatusCode < 300) {
          const corpo = await cdp.send('Fetch.getResponseBody', { requestId: e.requestId });
          const bytes = Buffer.from(corpo.body, corpo.base64Encoded ? 'base64' : 'utf8');
          if (bytes.length > 5 * 1024 * 1024) throw Error('CORPO_RO_EXCESSIVO');
          if (bytes.subarray(0, 5).toString() === '%PDF-') resolver({ estado: 'PDF_CAPTURADO_NAO_HOMOLOGADO',
            bytes, sha256: createHash('sha256').update(bytes).digest('hex'), posts, identidade_e_escopo: 'CONFERIR_ORIGINAL' });
          else if (emissor) await registrarPrivado('RESULTADO_HTML', { bytes });
        }
      }
    } catch {
      if (e.responseStatusCode === undefined) {
        bloqueou = true;await cdp.send('Fetch.failRequest', { requestId: e.requestId, errorReason: 'Aborted' }).catch(() => {});
      }
      falha('CAPTURA_RO_INDETERMINADA_SEM_REPETICAO');
    } finally { if (!bloqueou) await cdp.send('Fetch.continueRequest', { requestId: e.requestId }).catch(() => {}); }
  });
  await cdp.send('Fetch.enable', { patterns: [{ urlPattern: '*', requestStage: 'Request' },
    { urlPattern: ORIGEM + '/*', requestStage: 'Response' }] });
  return { estado: () => ({ posts, captura_rede: rede.resumo() }), esperar: () => {
    timer ??= setTimeout(() => falha('RESULTADO_RO_INDETERMINADO_SEM_REPETICAO'), timeout);return promessa;
  }, async fechar() { clearTimeout(timer);await rede.fechar().catch(() => {});await cdp.send('Fetch.disable').catch(() => {});await cdp.detach().catch(() => {}); } };
}
