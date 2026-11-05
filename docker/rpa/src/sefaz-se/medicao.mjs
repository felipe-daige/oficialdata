/** Captura pareada e durável antes do POST e antes de entregar a resposta ao navegador. */
import { EMISSOR_SE, REPORT_SE, pedidoEmissorSe, conferirReportSe } from './contrato.mjs';
export async function vigiarSe(cliente, { documento, privado, reservarEmissao, reservarDownload, cookies }) {
  let emissaoId, corpoEmissao, downloadId, downloadUrl, emissaoConferida = false, post = 0, get = 0, falhou = false, resolver;
  const resultado = new Promise(r => { resolver = r; });
  const falhar = codigo => { falhou = true;resolver({ estado: 'FALHA', codigo, recuperavel: false }); };
  const handler = async e => {
    let liberado = false;
    const seguir = async () => { liberado = true;await cliente.send('Fetch.continueRequest', { requestId: e.requestId }); };
    try {
      const q = e.request, resposta = e.responseStatusCode !== undefined;
      if (q.method === 'OPTIONS' && (q.url === EMISSOR_SE || q.url.startsWith(REPORT_SE))) {
        await privado('CORS_PREFLIGHT', { url: q.url, metodo: q.method, http: e.responseStatusCode ?? null });
        await seguir();return;
      }
      if (q.url === EMISSOR_SE) {
        if (!pedidoEmissorSe(q.url, q.method, q.postData, documento) || falhou) throw Error('PEDIDO_SE_DIVERGENTE');
        if (!resposta) {
          if (++post !== 1 || !e.networkId) throw Error('EMISSAO_SE_REPETIDA');
          emissaoId = e.networkId;corpoEmissao = q.postData;
          await privado('CHECKPOINT_PRE_EMISSAO', { url: q.url, headers: q.headers, corpo: q.postData, cookies: await cookies() });
          await reservarEmissao();await privado('EMISSAO_PEDIDO', { ...q, networkId: e.networkId });
        } else {
          if (e.networkId !== emissaoId || q.postData !== corpoEmissao) throw Error('RETORNO_SE_NAO_PAREADO');
          const b = await cliente.send('Fetch.getResponseBody', { requestId: e.requestId });
          const bytes = Buffer.from(b.body, b.base64Encoded ? 'base64' : 'utf8');
          if (bytes.length > 2 * 1024 * 1024) throw Error('RETORNO_SE_EXCESSIVO');
          await privado('EMISSAO_RETORNO', { http: e.responseStatusCode, bytes });
          if (![200, 201].includes(e.responseStatusCode)) throw Error('ORIGEM_SE_RECUSOU_EMISSAO');
          emissaoConferida = true;
        }
      } else if (q.url.startsWith(REPORT_SE)) {
        conferirReportSe(q.url);if (q.method !== 'GET' || !emissaoConferida || falhou) throw Error('DOWNLOAD_SE_SEM_EMISSAO');
        if (!resposta) {
          if (++get !== 1) throw Error('DOWNLOAD_SE_REPETIDO');
          downloadId = e.networkId;downloadUrl = q.url;
          await reservarDownload();await privado('DOWNLOAD_PEDIDO', { url: q.url, headers: q.headers });
        } else {
          if (!downloadId || e.networkId !== downloadId || q.url !== downloadUrl) throw Error('DOWNLOAD_SE_NAO_PAREADO');
          const b = await cliente.send('Fetch.getResponseBody', { requestId: e.requestId });
          const bytes = Buffer.from(b.body, b.base64Encoded ? 'base64' : 'utf8');
          await privado('DOWNLOAD_RETORNO', { http: e.responseStatusCode, bytes });
          if (e.responseStatusCode !== 200 || bytes.length > 5 * 1024 * 1024 || bytes.subarray(0, 5).toString() !== '%PDF-') throw Error('PDF_SE_NAO_CONFERIDO');
          resolver({ estado: 'PDF_CAPTURADO', post, get });
        }
      } else throw Error('REQUISICAO_SE_FORA_CONTRATO');
      await seguir();
    } catch (e) {
      await privado('GUARDA_FALHOU', { codigo: /^[A-Z_]+$/.test(e.message) ? e.message : 'ERRO_CDP',
        metodo: e.request?.method, etapa_resposta: e.responseStatusCode !== undefined, post, get }).catch(() => {});
      falhar(/^[A-Z_]+$/.test(e.message) ? e.message : 'GUARDA_SE_INDETERMINADA');
    } finally {
      if (!liberado) await cliente.send('Fetch.failRequest', { requestId: e.requestId, errorReason: 'Aborted' }).catch(() => {});
    }
  };
  cliente.on('Fetch.requestPaused', handler);
  await cliente.send('Fetch.enable', { patterns: [EMISSOR_SE, REPORT_SE + '*'].flatMap(urlPattern =>
    ['Request', 'Response'].map(requestStage => ({ urlPattern, requestStage }))) });
  return { resultado, estado: () => ({ post, get, falhou }), async fechar() {
    await cliente.send('Fetch.disable').catch(() => {});cliente.off('Fetch.requestPaused', handler);
  } };
}
