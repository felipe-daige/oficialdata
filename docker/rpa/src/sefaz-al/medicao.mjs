/** AL: validação hCaptcha e emissão são atos separados, cada qual reservado antes de transmitir. */
import { documentoValidoAl } from './entrega.mjs';
export const ENTRADA_AL = 'https://contribuinte.sefaz.al.gov.br/certidao/#/emitir-certidao';
const ORIGEM = new URL(ENTRADA_AL).origin;
export const EMISSAO_AL = ORIGEM + '/certidao/sfz-certidao-api/api/public/emitirCertidao';
export const VALIDACAO_AL = ORIGEM + '/certidao/sfz-certidao-api/api/public/validaHcaptcha';
export function planoAl(documento) {
  if (!documentoValidoAl(documento)) throw Error('ALVO_AL_NAO_AUTORIZADO');
  // Valor do mat-select = texto da opção (bundle de 09/12/2026: CACEAL, CNPJ, CPF); o corpo leva só dígitos.
  return { uf: 'AL', documento, tipo: documento.length === 11 ? 'CPF' : 'CNPJ', maximo_validacoes: 1, maximo_posts_emissores: 1 };
}
export function conferirPedidoAl(corpo, p) {
  if (corpo !== JSON.stringify({ numeroDocumento: p.documento, tipoDocumento: p.tipo })) throw Error('PEDIDO_AL_DIVERGENTE');
}
/** Recusa da origem ao POST emissor (HTTP fora de 200 ou corpo sem PDF): mensagem curta, nunca o corpo inteiro. */
export function mensagemRecusaAl(bytes) {
  let j;try { j = JSON.parse(Buffer.from(bytes ?? '').toString()); } catch { return null; }
  const m = [j?.mensagem, j?.message, j?.detail, j?.title, j?.erro].find(v => typeof v === 'string' && v.trim());
  return m ? m.replace(/\s+/g, ' ').trim().slice(0, 500) : null;
}
export function extrairPdfAl(bytes) {
  if (bytes.subarray(0, 5).toString() === '%PDF-') return bytes;
  let j;try { j = JSON.parse(bytes.toString()); } catch { return null; }
  const s = j?.conteudo;
  if (typeof s !== 'string' || s.length > 7 * 1024 * 1024 || !/^[A-Za-z0-9+/]+={0,2}$/.test(s)) return null;
  const pdf = Buffer.from(s, 'base64');
  return pdf.length <= 5 * 1024 * 1024 && pdf.toString('base64') === s && pdf.subarray(0, 5).toString() === '%PDF-' ? pdf : null;
}
export async function vigiarAl(page, plano, { reservar, marcarValidacao, marcarEmissao, privado }) {
  if (![reservar, marcarValidacao, marcarEmissao, privado].every(f => typeof f === 'function')) throw Error('PERSISTENCIA_AL_OBRIGATORIA');
  const cdp = await page.target().createCDPSession(), pendentes = new Set();
  let reservada = false, desafio = false, valida = false, habilitada = false, encerrado = false, validacoes = 0, emissoes = 0, rv, re;
  let pedidoValidacao, pedidoEmissao;
  const validacao = new Promise(r => { rv = r; }), resultado = new Promise(r => { re = r; });
  const falhar = codigo => { encerrado = true;rv({ ok: false, codigo });re({ estado: 'INDETERMINADO_SEM_REPETICAO', codigo, emissoes }); };
  cdp.on('Fetch.requestPaused', e => {
    const tarefa = (async () => {
      let abortado = false;
      try {
        const u = new URL(e.request.url), rota = u.origin + u.pathname;
        if (e.responseStatusCode === undefined) {
          if (u.hostname.endsWith('sefaz.al.gov.br') && u.protocol !== 'https:') throw Error('AL_EXIGE_TLS');
          if (rota === VALIDACAO_AL) {
            if (e.request.method !== 'POST' || u.search || encerrado || !reservada || validacoes !== 0
              || typeof e.request.postData !== 'string' || e.request.postData.length < 20 || e.request.postData.length > 25000) throw Error('VALIDACAO_AL_NAO_AUTORIZADA_OU_REPETIDA');
            validacoes++;await marcarValidacao({ ...plano, iniciado_em: new Date().toISOString() });
            await privado('VALIDACAO_PEDIDO', { url: e.request.url, corpo: e.request.postData, headers: e.request.headers });
            pedidoValidacao = { id: e.requestId, corpo: e.request.postData };
          } else if (rota === EMISSAO_AL) {
            if (e.request.method !== 'POST' || u.search || encerrado || !habilitada || !valida || emissoes !== 0) throw Error('EMISSAO_AL_NAO_AUTORIZADA_OU_REPETIDA');
            conferirPedidoAl(e.request.postData ?? '', plano);emissoes++;
            await marcarEmissao({ ...plano, iniciado_em: new Date().toISOString() });
            await privado('EMISSAO_PEDIDO', { url: e.request.url, corpo: e.request.postData, headers: e.request.headers });
            pedidoEmissao = { id: e.requestId, corpo: e.request.postData };
          } else if (u.origin === ORIGEM && (/\/api\/private\//.test(u.pathname) || /\/reimprimir|\/emitirCertidao/.test(u.pathname))) throw Error('ROTA_AL_FORA_CONTRATO');
          else if (!['GET', 'HEAD', 'OPTIONS'].includes(e.request.method)) {
            const captcha = u.protocol === 'https:' && (u.hostname === 'hcaptcha.com' || u.hostname.endsWith('.hcaptcha.com'))
              && e.request.method === 'POST';
            if (!captcha) {
              abortado = true;await cdp.send('Fetch.failRequest', { requestId: e.requestId, errorReason: 'Aborted' });
              await privado('BLOQUEADO', { host: u.hostname, rota: u.pathname, metodo: e.request.method });return;
            }
          }
        } else if ([VALIDACAO_AL, EMISSAO_AL].includes(rota)) {
          const pareado = rota === VALIDACAO_AL ? pedidoValidacao : pedidoEmissao;
          if (!pareado || e.requestId !== pareado.id || e.request.method !== 'POST'
            || e.request.postData !== pareado.corpo || u.search) throw Error('RETORNO_AL_NAO_PAREADO');
          const r = await cdp.send('Fetch.getResponseBody', { requestId: e.requestId });
          const bytes = Buffer.from(r.body, r.base64Encoded ? 'base64' : 'utf8');
          if (bytes.length > 8 * 1024 * 1024) throw Error('RETORNO_AL_EXCESSIVO');
          await privado(rota === VALIDACAO_AL ? 'VALIDACAO_RETORNO' : 'EMISSAO_RETORNO', { http: e.responseStatusCode, url: e.request.url, headers: e.responseHeaders, bytes });
          if (rota === VALIDACAO_AL) {
            // Igual ao portal (decisão do Felipe, 09/12/2026): o Angular oficial libera Emitir em qualquer
            // resposta 2xx com JSON e ignora `success`. Medido em 03/11 e 09/12: o backend responde
            // `success:false` até para o token que o próprio widget entregou na nossa aba, e a emissão sai
            // válida. `success` fica registrado; HTTP fora de 200 ou corpo não JSON seguem recusando.
            let successBackend = null, json = false;
            try { const j = JSON.parse(bytes.toString());json = j !== null && typeof j === 'object';if (typeof j?.success === 'boolean') successBackend = j.success; } catch {}
            valida = validacoes === 1 && e.responseStatusCode === 200 && json;
            rv({ ok: valida, http: e.responseStatusCode, criterio: 'HTTP200_JSON_COMO_O_PORTAL', success_backend: successBackend });
            if (!valida) falhar('VALIDACAO_AL_RECUSADA');
          } else re({ estado: 'RETORNO_ORIGEM_CONFERIR_DOCUMENTO', http: e.responseStatusCode, bytes, emissoes });
        }
      } catch (erro) {
        await privado('FALHA', { codigo: /^[A-Z0-9_]+$/.test(erro.message ?? '') ? erro.message : 'ERRO_CAPTURA',
          url: e.request.url, metodo: e.request.method, corpo: e.request.postData, headers: e.request.headers }).catch(() => {});
        if (e.responseStatusCode === undefined) { abortado = true;await cdp.send('Fetch.failRequest', { requestId: e.requestId, errorReason: 'Aborted' }).catch(() => {}); }
        falhar('CAPTURA_AL_INTERROMPIDA');
      } finally { if (!abortado) await cdp.send('Fetch.continueRequest', { requestId: e.requestId }).catch(() => {}); }
    })();pendentes.add(tarefa);tarefa.finally(() => pendentes.delete(tarefa));
  });
  await cdp.send('Fetch.enable', { patterns: [{ urlPattern: '*', requestStage: 'Request' },
    { urlPattern: ORIGEM + '/*sfz-certidao-api/api/public/*', requestStage: 'Response' }] });
  return { validacao, resultado, estado: () => ({ desafio, validacoes, emissoes, valida, encerrado }),
    async iniciarDesafio(acao) { if (desafio || encerrado) throw Error('DESAFIO_AL_CONSUMIDO');desafio = true;await reservar();reservada = true;await acao(); },
    async emitir(acao) { if (!valida || habilitada || encerrado) throw Error('EMISSAO_AL_NAO_PREPARADA');habilitada = true;await acao(); },
    async drenar() { await Promise.allSettled([...pendentes]); },
    async fechar() { encerrado = true;await Promise.allSettled([...pendentes]);if (typeof page.close === 'function') await page.close();else await cdp.send('Fetch.disable');await cdp.detach().catch(() => {}); },
  };
}
