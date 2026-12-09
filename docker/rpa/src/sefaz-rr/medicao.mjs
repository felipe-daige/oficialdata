/** RR GeneXus: preparação e emissão possuem reservas e limites próprios. */
export const ENTRADA_RR = 'https://portalweb.sefaz.rr.gov.br/cnd/servlet/wp_siate_emitircndcentralservicopublica';
/** CNPJ numérico com DV válido. Até 09/12/2026 o RR aceitava só os CNPJs do piloto. */
export function cnpjValidoRr(cnpj) {
  if (typeof cnpj !== 'string' || !/^\d{14}$/.test(cnpj) || /^(\d)\1{13}$/.test(cnpj)) return false;
  const dv = n => { let s = 0, p = n - 7;for (let i = 0; i < n; i++) { s += Number(cnpj[i]) * p--;if (p < 2) p = 9; } const r = s % 11;return r < 2 ? 0 : 11 - r; };
  return dv(12) === Number(cnpj[12]) && dv(13) === Number(cnpj[13]);
}
export const EVENTOS_RR = { tipo: 'EVDMNTIPODOCUMENTOCONTRIBUINTE.ISVALID.', documento: 'EVCONTRIBUINTEDOCUMENTO.ISVALID.', atualizar: 'ERFR.', confirmar: "E'CONFIRMAR'.", dialogo: 'EJSMSGBOX.ONCLICKOK.' };
export function conferirPedidoRr(url, metodo, corpo, documento) {
  const u = new URL(url);
  // O foco nativo acrescentou um nonce GeneXus seguido de gx-no-cache (medido antes do envio).
  if (u.origin + u.pathname !== ENTRADA_RR || (u.search && !/^\?[a-f0-9]{32},gx-no-cache(?:=\d{13})?$/i.test(u.search))
    || metodo !== 'POST' || typeof corpo !== 'string' || corpo.length > 100000 || !cnpjValidoRr(documento)) throw Error('PEDIDO_RR_FORA_CONTRATO');
  const p = new URLSearchParams(corpo);
  for (const k of ['vDMNTIPODOCUMENTOCONTRIBUINTE', 'vCONTRIBUINTEDOCUMENTO', 'GXState', 'cfield']) if (p.getAll(k).length !== 1) throw Error('CAMPO_RR_AUSENTE_OU_DUPLICADO');
  const s = JSON.parse(p.get('GXState')), evento = s._EventName;
  if (!Object.values(EVENTOS_RR).includes(evento) || p.get('vDMNTIPODOCUMENTOCONTRIBUINTE') !== '3') throw Error('EVENTO_RR_NAO_AUTORIZADO');
  const alvo = p.get('vCONTRIBUINTEDOCUMENTO').replace(/[.\/-]/g, '');
  if (alvo !== documento && !(evento === EVENTOS_RR.tipo && alvo === '')) throw Error('IDENTIDADE_RR_DIVERGENTE');
  if ([EVENTOS_RR.confirmar, EVENTOS_RR.dialogo].includes(evento) && !/^[A-Za-z0-9]{3,10}$/.test(p.get('cfield'))) throw Error('CAPTCHA_RR_AUSENTE');
  return { evento, documento: alvo, emissor: [EVENTOS_RR.confirmar, EVENTOS_RR.dialogo].includes(evento) };
}
export async function vigiarRr(page, { documento, privado, reservar, emitir = false, reterEmissao = false } = {}) {
  if (typeof privado !== 'function' || typeof reservar !== 'function') throw Error('PERSISTENCIA_RR_OBRIGATORIA');
  const cdp = await page.target().createCDPSession(), pendentes = new Set(), contagens = new Map(), pedidos = new Map();let encerrado = false, atualizar = false;
  let resolver;const resultado = new Promise(r => { resolver = r; });
  cdp.on('Fetch.requestPaused', e => {
    const t = (async () => { let abortado = false;
      try {
        const u = new URL(e.request.url);
        if (e.responseStatusCode === undefined && !['GET', 'HEAD', 'OPTIONS'].includes(e.request.method)) {
          if (encerrado) throw Error('MEDICAO_RR_ENCERRADA');
          const p = conferirPedidoRr(e.request.url, e.request.method, e.request.postData, documento), n = (contagens.get(p.evento) ?? 0) + 1;
          if (n > (p.evento === EVENTOS_RR.tipo ? 2 : 1) || (p.emissor && !emitir)
            || (p.evento === EVENTOS_RR.atualizar && !atualizar)
            || (p.evento === EVENTOS_RR.dialogo && contagens.get(EVENTOS_RR.confirmar) !== 1)) throw Error('EVENTO_RR_REPETIDO_OU_SEM_AUTORIZACAO');
          // Não consultar o DOM aqui: o GeneXus pode estar aguardando XHR síncrono.
          contagens.set(p.evento, n);
          if (p.evento === EVENTOS_RR.atualizar) atualizar = false;
          pedidos.set(e.requestId, p.evento);
          await privado(p.evento === EVENTOS_RR.dialogo ? 'CHECKPOINT_PRE_EMISSAO' : 'PEDIDO', { ...e.request, cookies: await page.browserContext().cookies() });
          await reservar({ ...p, numero: n, iniciado_em: new Date().toISOString() });
        } else if (e.responseStatusCode !== undefined && u.origin === new URL(ENTRADA_RR).origin) {
          const r = await cdp.send('Fetch.getResponseBody', { requestId: e.requestId }), bytes = Buffer.from(r.body, r.base64Encoded ? 'base64' : 'utf8');
          if (bytes.length > 6 * 1024 * 1024) throw Error('RETORNO_RR_EXCESSIVO');
          await privado('RETORNO', { url: e.request.url, http: e.responseStatusCode, headers: e.responseHeaders, bytes_base64: bytes.toString('base64') });
          if (pedidos.get(e.requestId) === EVENTOS_RR.dialogo) {
            await privado('EMISSAO_RETORNO', { url: e.request.url, http: e.responseStatusCode, headers: e.responseHeaders, bytes_base64: bytes.toString('base64') });
            resolver({ http: e.responseStatusCode, estado: 'EMISSAO_RETORNO_CAPTURADO' });
            if (reterEmissao) { encerrado = true;abortado = true;await cdp.send('Fetch.failRequest', { requestId: e.requestId, errorReason: 'Aborted' }); }
          }
          if (pedidos.get(e.requestId) === EVENTOS_RR.documento && e.responseStatusCode === 200) {
            const j = JSON.parse(bytes.toString());atualizar = Array.isArray(j.gxCommands) && j.gxCommands.some(c => c.refresh === 'POST');
          }
        }
      } catch (erro) {
        encerrado = true;abortado = true;await privado('INTERROMPIDO', { codigo: erro.message, url: e.request.url, metodo: e.request.method, corpo: e.request.postData }).catch(() => {});
        resolver({ estado: 'INDETERMINADO_SEM_REEMISSAO' });
        await cdp.send('Fetch.failRequest', { requestId: e.requestId, errorReason: 'Aborted' }).catch(() => {});
      } finally { if (!abortado) await cdp.send('Fetch.continueRequest', { requestId: e.requestId }).catch(() => {}); }
    })();pendentes.add(t);t.finally(() => pendentes.delete(t));
  });
  await cdp.send('Fetch.enable', { patterns: [{ urlPattern: '*', requestStage: 'Request' }, { urlPattern: 'https://portalweb.sefaz.rr.gov.br/cnd/servlet/*', requestStage: 'Response' }] });
  return { resultado, estado: () => ({ encerrado, eventos: Object.fromEntries(contagens) }), async drenar() { await Promise.allSettled([...pendentes]); }, async fechar() { encerrado = true;await Promise.allSettled([...pendentes]);await page.close();await cdp.detach().catch(() => {}); } };
}
