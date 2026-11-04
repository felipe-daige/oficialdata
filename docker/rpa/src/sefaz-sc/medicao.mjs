/** SC WebForms: contrato de consulta medido; não presume que resposta200 seja certidão. */
export const ENTRADA_SC = 'https://sat.sef.sc.gov.br/tax.NET/Sat.CtaCte.Web/SolicitacaoCnd.aspx';
export const CAMPO_DOCUMENTO_SC = 'ctl00$ctl00$ctl00$Body$Main$Main$sepBusca$idnCnd$MaskedField';
export const CAMPO_TIPO_SC = 'ctl00$ctl00$ctl00$Body$Main$Main$sepBusca$idnCnd$IdentificationTypeField';
export const EVENTO_BUSCAR_SC = 'ctl00$ctl00$ctl00$Body$Main$Main$sepBusca$btnBuscar';
export function conferirConsultaSc(corpo, documento) {
  if (!['63112970000107', '44230464000160'].includes(documento) || typeof corpo !== 'string' || corpo.length > 512 * 1024) throw Error('CONSULTA_SC_INVALIDA');
  const p = new URLSearchParams(corpo);
  const campos = [CAMPO_DOCUMENTO_SC, CAMPO_TIPO_SC, '__EVENTTARGET', '__VIEWSTATE', '__EVENTVALIDATION', 'g-recaptcha-response'];
  if (campos.some(k => p.getAll(k).length !== 1 || !p.get(k)) || p.get(CAMPO_DOCUMENTO_SC).replace(/[.\/-]/g, '') !== documento
    || p.get(CAMPO_TIPO_SC) !== '2' || p.get('__EVENTTARGET') !== EVENTO_BUSCAR_SC || p.get('g-recaptcha-response').length < 20)
    throw Error('ALVO_OU_EVENTO_SC_DIVERGENTE');
}
export async function vigiarSc(page, documento, { reservar, marcarConsulta, privado }) {
  if (![reservar, marcarConsulta, privado].every(f => typeof f === 'function')) throw Error('CHECKPOINT_SC_OBRIGATORIO');
  const cdp = await page.target().createCDPSession(), tarefas = new Set();let armada = false, encerrada = false, consultas = 0, resolver;
  const resultado = new Promise(r => { resolver = r; });
  cdp.on('Fetch.requestPaused', e => {
    const tarefa = (async () => {
      let abortado = false;
      try {
        const u = new URL(e.request.url);
        if (e.responseStatusCode === undefined) {
          if (e.request.method === 'POST' && u.href === ENTRADA_SC) {
            if (!armada || encerrada || consultas) throw Error('CONSULTA_SC_NAO_RESERVADA_OU_REPETIDA');
            conferirConsultaSc(e.request.postData, documento);consultas++;
            await privado('CHECKPOINT_PRE_CONSULTA', { cookies: await page.browserContext().cookies(), corpo: e.request.postData, headers: e.request.headers });
            await marcarConsulta({ documento, uf: 'SC', iniciado_em: new Date().toISOString() });
          } else if (!['GET', 'HEAD', 'OPTIONS'].includes(e.request.method)) {
            // Só o protocolo nativo reCAPTCHA; nenhum solver externo ou POST da SEF não mapeado.
            const captcha = e.request.method === 'POST' && u.protocol === 'https:'
              && ['www.google.com', 'www.recaptcha.net'].includes(u.hostname) && u.pathname.startsWith('/recaptcha/');
            if (!captcha) {
              if (u.hostname.endsWith('sef.sc.gov.br')) throw Error('POST_SC_FORA_DO_CONTRATO');
              abortado = true;await cdp.send('Fetch.failRequest', { requestId: e.requestId, errorReason: 'Aborted' });
              await privado('TERCEIRO_BLOQUEADO', { host: u.hostname, rota: u.pathname, metodo: e.request.method });return;
            }
          }
        } else if (u.href === ENTRADA_SC && e.request.method === 'POST') {
          const r = await cdp.send('Fetch.getResponseBody', { requestId: e.requestId });
          const bytes = Buffer.from(r.body, r.base64Encoded ? 'base64' : 'utf8');if (bytes.length > 8 * 1024 * 1024) throw Error('RESPOSTA_SC_EXCESSIVA');
          await privado('CONSULTA_RETORNO', { http: e.responseStatusCode, headers: e.responseHeaders, bytes });
          resolver({ estado: 'RETORNO_CONSULTA_CONFERIR_DESFECHO', http: e.responseStatusCode, bytes, consultas });
        }
      } catch (erro) {
        encerrada = true;abortado = true;await cdp.send('Fetch.failRequest', { requestId: e.requestId, errorReason: 'Aborted' }).catch(() => {});
        resolver({ estado: 'INDETERMINADO_SEM_REPETICAO', codigo: /^[A-Z_]+$/.test(erro.message) ? erro.message : 'CAPTURA_SC_INTERROMPIDA', consultas });
      } finally { if (!abortado) await cdp.send('Fetch.continueRequest', { requestId: e.requestId }).catch(() => {}); }
    })();tarefas.add(tarefa);tarefa.finally(() => tarefas.delete(tarefa));
  });
  await cdp.send('Fetch.enable', { patterns: [{ urlPattern: '*', requestStage: 'Request' }, { urlPattern: ENTRADA_SC, requestStage: 'Response' }] });
  return { resultado, estado: () => ({ consultas, armada, encerrada }), async iniciar(acao) {
    if (armada || encerrada) throw Error('CONSULTA_SC_JA_RESERVADA');await reservar();armada = true;await acao();
  }, async drenar() { await Promise.allSettled([...tarefas]); }, async fechar() {
    encerrada = true;await Promise.allSettled([...tarefas]);await page.close();await cdp.detach().catch(() => {});
  } };
}
