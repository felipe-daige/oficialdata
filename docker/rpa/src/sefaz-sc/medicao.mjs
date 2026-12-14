/** SC WebForms: contrato de consulta medido; não presume que resposta200 seja certidão. */
export const ENTRADA_SC = 'https://sat.sef.sc.gov.br/tax.NET/Sat.CtaCte.Web/SolicitacaoCnd.aspx';
/** CNPJ numérico com DV válido. Até 09/12/2026 o SC aceitava só os CNPJs do piloto. */
export function cnpjValidoSc(cnpj) {
  if (typeof cnpj !== 'string' || !/^\d{14}$/.test(cnpj) || /^(\d)\1{13}$/.test(cnpj)) return false;
  const dv = n => { let s = 0, p = n - 7;for (let i = 0; i < n; i++) { s += Number(cnpj[i]) * p--;if (p < 2) p = 9; } const r = s % 11;return r < 2 ? 0 : 11 - r; };
  return dv(12) === Number(cnpj[12]) && dv(13) === Number(cnpj[13]);
}
export const CAMPO_DOCUMENTO_SC = 'ctl00$ctl00$ctl00$Body$Main$Main$sepBusca$idnCnd$MaskedField';
export const CAMPO_TIPO_SC = 'ctl00$ctl00$ctl00$Body$Main$Main$sepBusca$idnCnd$IdentificationTypeField';
export const EVENTO_BUSCAR_SC = 'ctl00$ctl00$ctl00$Body$Main$Main$sepBusca$btnBuscar';
export const EVENTO_GERAR_SC = 'ctl00$ctl00$ctl00$Body$Main$Main$ctnResultado$btnGerarCnd';
import { listaExistenteSc } from './documento.mjs';
export function conferirEmissaoSc(corpo, documento) {
  const p = new URLSearchParams(corpo);
  if (typeof corpo !== 'string' || corpo.length > 512 * 1024 || ['__EVENTTARGET', '__VIEWSTATE', '__EVENTVALIDATION'].some(k => p.getAll(k).length !== 1 || !p.get(k))
    || p.get('__EVENTTARGET') !== EVENTO_GERAR_SC || p.get('__EVENTARGUMENT') !== '') throw Error('EMISSAO_SC_FORA_CONTRATO');
  // O painel pode conservar os campos da busca no formulário. Se presentes, não podem
  // trocar o alvo que vinculou a lista, nem introduzir parâmetros duplicados.
  if (p.has(CAMPO_DOCUMENTO_SC) && (p.getAll(CAMPO_DOCUMENTO_SC).length !== 1
    || !documento || p.get(CAMPO_DOCUMENTO_SC).replace(/[.\/-]/g, '') !== documento)) throw Error('ALVO_EMISSAO_SC_DIVERGENTE');
  if (p.has(CAMPO_TIPO_SC) && (p.getAll(CAMPO_TIPO_SC).length !== 1 || p.get(CAMPO_TIPO_SC) !== '2')) throw Error('TIPO_EMISSAO_SC_DIVERGENTE');
}
export function conferirConsultaSc(corpo, documento) {
  if (!cnpjValidoSc(documento) || typeof corpo !== 'string' || corpo.length > 512 * 1024) throw Error('CONSULTA_SC_INVALIDA');
  const p = new URLSearchParams(corpo);
  const campos = [CAMPO_DOCUMENTO_SC, CAMPO_TIPO_SC, '__EVENTTARGET', '__VIEWSTATE', '__EVENTVALIDATION', 'g-recaptcha-response'];
  if (campos.some(k => p.getAll(k).length !== 1 || !p.get(k)) || p.get(CAMPO_DOCUMENTO_SC).replace(/[.\/-]/g, '') !== documento
    || p.get(CAMPO_TIPO_SC) !== '2' || p.get('__EVENTTARGET') !== EVENTO_BUSCAR_SC || p.get('g-recaptcha-response').length < 20)
    throw Error('ALVO_OU_EVENTO_SC_DIVERGENTE');
}
export async function vigiarSc(page, documento, { reservar, marcarConsulta, privado, permitirNova = false, marcarEmissao }) {
  if (![reservar, marcarConsulta, privado].every(f => typeof f === 'function')) throw Error('CHECKPOINT_SC_OBRIGATORIO');
  const cdp = await page.target().createCDPSession(), tarefas = new Set();let armada = false, encerrada = false, consultas = 0, emissoes = 0, lista = false, emissaoArmada = false, resolver, resolverEmissao;
  const resultado = new Promise(r => { resolver = r; });
  const resultadoEmissao = new Promise(r => { resolverEmissao = r; });
  cdp.on('Fetch.requestPaused', e => {
    const tarefa = (async () => {
      let abortado = false;
      try {
        const u = new URL(e.request.url);
        if (e.responseStatusCode === undefined) {
          // O GET do original pertence ao recuperador durável, não ao popup nativo.
          if (e.request.method === 'GET' && u.origin + u.pathname === 'https://sat.sef.sc.gov.br/tax.NET/Sat.CtaCte.Web/ExibirCertidaoDebitosFiscais.ashx') {
            abortado = true;await cdp.send('Fetch.failRequest', { requestId: e.requestId, errorReason: 'Aborted' });return;
          }
          if (e.request.method === 'POST' && u.href === ENTRADA_SC) {
            if (!armada || encerrada) throw Error('CONSULTA_SC_NAO_RESERVADA_OU_REPETIDA');
            if (consultas === 0) {
              conferirConsultaSc(e.request.postData, documento);consultas++;
              await privado('CHECKPOINT_PRE_CONSULTA', { cookies: await page.browserContext().cookies(), corpo: e.request.postData, headers: e.request.headers });
              await marcarConsulta({ documento, uf: 'SC', iniciado_em: new Date().toISOString() });
            } else {
              if (!permitirNova || !lista || !emissaoArmada || emissoes || typeof marcarEmissao !== 'function') throw Error('EMISSAO_SC_NAO_AUTORIZADA_OU_REPETIDA');
              conferirEmissaoSc(e.request.postData, documento);emissoes++;
              await privado('CHECKPOINT_PRE_EMISSAO', { cookies: await page.browserContext().cookies(), corpo: e.request.postData, headers: e.request.headers });
              await marcarEmissao({ documento, uf: 'SC', iniciado_em: new Date().toISOString() });
            }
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
          const segunda = new URLSearchParams(e.request.postData).get('__EVENTTARGET') === EVENTO_GERAR_SC;
          await privado(segunda ? 'EMISSAO_RETORNO' : 'CONSULTA_RETORNO', { http: e.responseStatusCode, headers: e.responseHeaders, bytes });
          if (!segunda && permitirNova && e.responseStatusCode === 200 && listaExistenteSc(bytes, documento)) {
            lista = true;resolver({ estado: 'LISTA_EXISTENTE_SEM_NOVA_EMISSAO', http: 200, bytes, consultas });return;
          }
          (segunda ? resolverEmissao : resolver)({ estado: 'RETORNO_CONSULTA_CONFERIR_DESFECHO', http: e.responseStatusCode, bytes, consultas, emissoes });
          // Já capturamos a resposta original. Não aplicá-la ao DOM evita popup/GET paralelo:
          // o download será feito exclusivamente pelo recuperador com reserva durável.
          abortado = true;await cdp.send('Fetch.failRequest', { requestId: e.requestId, errorReason: 'Aborted' });
        }
      } catch (erro) {
        await privado('FALHA_GUARDA', { mensagem: erro.message, url: e.request.url, metodo: e.request.method, corpo: e.request.postData }).catch(() => {});
        encerrada = true;abortado = true;await cdp.send('Fetch.failRequest', { requestId: e.requestId, errorReason: 'Aborted' }).catch(() => {});
        resolver({ estado: 'INDETERMINADO_SEM_REPETICAO', codigo: /^[A-Z_]+$/.test(erro.message) ? erro.message : 'CAPTURA_SC_INTERROMPIDA', consultas });
        resolverEmissao({ estado: 'INDETERMINADO_SEM_REPETICAO', codigo: 'CAPTURA_SC_INTERROMPIDA', consultas, emissoes });
      } finally { if (!abortado) await cdp.send('Fetch.continueRequest', { requestId: e.requestId }).catch(() => {}); }
    })();tarefas.add(tarefa);tarefa.finally(() => tarefas.delete(tarefa));
  });
  await cdp.send('Fetch.enable', { patterns: [{ urlPattern: '*', requestStage: 'Request' }, { urlPattern: ENTRADA_SC, requestStage: 'Response' }] });
  return { resultado, resultadoEmissao, estado: () => ({ consultas, emissoes, lista, armada, encerrada }), async iniciar(acao) {
    if (armada || encerrada) throw Error('CONSULTA_SC_JA_RESERVADA');await reservar();armada = true;await acao();
  }, async emitir(acao) {
    if (!permitirNova || !lista || encerrada || emissaoArmada) throw Error('EMISSAO_SC_NAO_PREPARADA');
    emissaoArmada = true;await acao();
  }, async drenar() { await Promise.allSettled([...tarefas]); }, async fechar() {
    encerrada = true;await Promise.allSettled([...tarefas]);await page.close();await cdp.detach().catch(() => {});
  } };
}
