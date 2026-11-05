/** SE: uma emissão nominal; reserva anterior só permite recuperação do documento. */
import { readFile, readdir } from 'node:fs/promises';
import { join } from 'node:path';
import { get } from 'node:https';
import { abrirSe, gravarSe, registrarSe, lerCapturaSe, existeSe, shaSe } from './arquivos.mjs';
import { conferirIntencaoSe, conferirReportSe, reportDoRetornoSe } from './contrato.mjs';
import { vigiarSe } from './medicao.mjs';
import { adquirirTravaAl } from '../sefaz-al/trava.mjs';
import { criarAutenticadorSe } from './autenticacao.mjs';
import { prepararFormularioSe } from './navegacao.mjs';
import { recuperarReportA1Se } from './recuperacao-autenticada.mjs';
const falha = codigo => ({ estado: 'FALHA', codigo, recuperavel: false });
export async function baixarSe(url, headers) {
  conferirReportSe(url);
  return new Promise((resolve, reject) => {
    const q = get(url, { headers, rejectUnauthorized: true, timeout: 20000 }, r => {
      const bs = [];let n = 0;
      r.on('data', b => { n += b.length;if (n > 5 * 1024 * 1024) r.destroy(Error('PDF_SE_EXCESSIVO'));else bs.push(b); });
      r.on('error', reject);r.on('end', () => resolve({ http: r.statusCode, bytes: Buffer.concat(bs) }));
    });q.on('error', reject);q.on('timeout', () => q.destroy(Error('DOWNLOAD_SE_TEMPO')));
  });
}
export function criarAtendimentoSe({ base, token, emitir = false, autorizacao, comChrome, preparar, vigiar = vigiarSe, baixar = baixarSe, limiteMs = 45000, retomarPreEnvio = false, corrigirReport = false, recuperarComA1 }) {
  async function conferirPreEnvio(dir) {
    if (await existeSe(dir, 'emissao.json') || await existeSe(dir, 'retomada-pre-envio.json') || await existeSe(dir, 'download.json')) return false;
    const e = await lerCapturaSe(dir, token, 'ESTADO_FINAL'), f = await lerCapturaSe(dir, token, 'GUARDA_FALHOU');
    return e.post === 0 && e.get === 0 && e.falhou === true && f.post === 0 && f.get === 0 && f.codigo === 'PEDIDO_SE_DIVERGENTE';
  }
  async function finalizar(dir, p, recuperacao) {
    const privado = registrarSe(dir, token);let origemConsultada = false, reautenticado = false;
    if (!await existeSe(dir, 'resultado.json')) {
      if (!await existeSe(dir, 'emissao.json')) throw Error('EMISSAO_SE_NAO_INICIADA');
      const r = await lerCapturaSe(dir, token, 'EMISSAO_RETORNO');if (![200, 201].includes(r.http)) throw Error('EMISSAO_SE_INDETERMINADA');
      let pdf;
      try { pdf = await lerCapturaSe(dir, token, 'DOWNLOAD_RETORNO'); }
      catch (e) {
        if (e.message !== 'CAPTURA_SE_AUSENTE_OU_AMBIGUA' || (await readdir(dir)).some(n => n.endsWith('-DOWNLOAD_RETORNO.enc'))) throw Error('CAPTURA_DOWNLOAD_SE_INVALIDA');
        if (await existeSe(dir, 'recuperacao-get.json')) throw Error('DOWNLOAD_SE_INDETERMINADO');
        const url = reportDoRetornoSe(JSON.parse(Buffer.from(r.bytes_base64, 'base64'))), c = await lerCapturaSe(dir, token, 'CHECKPOINT_PRE_EMISSAO');
        const auth = Object.entries(c.headers).find(([k]) => k.toLowerCase() === 'authorization')?.[1];
        if (typeof auth !== 'string' || !auth.startsWith('Bearer ')) throw Error('SESSAO_SE_AUSENTE');
        await privado('CHECKPOINT_PRE_RECUPERACAO', { url, headers: { Authorization: auth } });
        await gravarSe(dir, 'recuperacao-get.json', JSON.stringify({ ...p, max_get: 1, instante: new Date().toISOString() }));
        const retorno = await baixar(url, { Authorization: auth, Accept: 'application/pdf' });origemConsultada = true;await privado('DOWNLOAD_RETORNO', retorno);
        pdf = { ...retorno, bytes_base64: retorno.bytes.toString('base64') };
      }
      if (corrigirReport && pdf.http === 500
        && /rsUnknownReportParameter/.test(Buffer.from(pdf.bytes_base64, 'base64').toString())
        && /cdPessoa/.test(Buffer.from(pdf.bytes_base64, 'base64').toString())) {
        try { pdf = await lerCapturaSe(dir, token, 'DOWNLOAD_CORRIGIDO_RETORNO'); }
        catch {
          if (await existeSe(dir, 'recuperacao-report-corrigido.json')) throw Error('DOWNLOAD_CORRIGIDO_SE_INDETERMINADO');
          const url = reportDoRetornoSe(JSON.parse(Buffer.from(r.bytes_base64, 'base64'))), c = await lerCapturaSe(dir, token, 'CHECKPOINT_PRE_EMISSAO');
          const auth = Object.entries(c.headers).find(([k]) => k.toLowerCase() === 'authorization')?.[1];
          if (typeof auth !== 'string' || !auth.startsWith('Bearer ')) throw Error('SESSAO_SE_AUSENTE');
          await privado('CHECKPOINT_REPORT_CORRIGIDO', { url });
          await gravarSe(dir, 'recuperacao-report-corrigido.json', JSON.stringify({ ...p, max_get: 1,
            hipotese: 'Modal nativo seleciona apenas nrCertidao e anoCertidao; GET anterior enviou cdPessoa indevido', instante: new Date().toISOString() }));
          const retorno = await baixar(url, { Authorization: auth, Accept: 'application/pdf' });origemConsultada = true;await privado('DOWNLOAD_CORRIGIDO_RETORNO', retorno);
          pdf = { ...retorno, bytes_base64: retorno.bytes.toString('base64') };
        }
      }
      if (pdf.http === 401 && typeof recuperarComA1 === 'function') {
        try { pdf = await lerCapturaSe(dir, token, 'DOWNLOAD_REAUTENTICADO_RETORNO'); }
        catch (e) {
          if (e.message !== 'CAPTURA_SE_AUSENTE_OU_AMBIGUA' || (await readdir(dir)).some(n => n.endsWith('-DOWNLOAD_REAUTENTICADO_RETORNO.enc'))) throw e;
          if (await existeSe(dir, 'recuperacao-report-a1.json')) throw Error('REPORT_REAUTENTICADO_SE_INDETERMINADO');
          const retorno = await recuperarComA1({ p, retornoEmissao: JSON.parse(Buffer.from(r.bytes_base64, 'base64')), httpAnterior: 401, registrar: privado,
            reservar: () => gravarSe(dir, 'recuperacao-report-a1.json', JSON.stringify({ ...p, instante: new Date().toISOString(), max_certificado_get: 1, max_report_get: 1, max_emissoes: 0 })) });
          origemConsultada = true;reautenticado = true;
          pdf = { ...retorno, bytes_base64: retorno.bytes.toString('base64') };
        }
      }
      const bytes = Buffer.from(pdf.bytes_base64, 'base64');
      if (pdf.http !== 200 || bytes.subarray(0, 5).toString() !== '%PDF-' || bytes.length > 5 * 1024 * 1024) throw Error('PDF_SE_INVALIDO');
      if (!await existeSe(dir, 'original.pdf')) await gravarSe(dir, 'original.pdf', bytes);
      else if (!bytes.equals(await readFile(join(dir, 'original.pdf')))) throw Error('ORIGINAL_SE_DIVERGENTE');
      await gravarSe(dir, 'resultado.json', JSON.stringify({ estado: 'SUCESSO', sha256: shaSe(bytes), custo_externo_reais: 0,
        identidade_escopo_datas: 'CONFERENCIA_OBRIGATORIA_PROVIDER', concluido_em: new Date().toISOString() }));
    }
    const meta = JSON.parse(await readFile(join(dir, 'resultado.json'), 'utf8')), bytes = await readFile(join(dir, 'original.pdf'));
    if (shaSe(bytes) !== meta.sha256) throw Error('PDF_SE_DIVERGENTE');
    return { ...meta, pdf_base64: bytes.toString('base64'), emissao_nova: !recuperacao,
      recuperacao: recuperacao ? origemConsultada ? 'DOWNLOAD_ORIGEM_SEM_REEMISSAO' : 'CHECKPOINT_SEM_REEMISSAO' : null,
      origem_consultada_nesta_execucao: origemConsultada, reautenticacao_nesta_execucao: reautenticado };
  }
  const recuperar = async corpo => {
    let liberar, navegador;
    try { const { p, dir } = await abrirSe(base, corpo);liberar = await adquirirTravaAl(join(dir, 'operacao.lock'));
      if (typeof recuperarComA1 === 'function' && !await existeSe(dir, 'resultado.json')) navegador = await adquirirTravaAl(join(base, 'navegador.lock'));
      return await finalizar(dir, p, true); }
    catch { return falha('SE_CHECKPOINT_INDETERMINADO_SEM_REEMISSAO'); }
    finally { await navegador?.();await liberar?.(); }
  };
  return { recuperar, async consultar(corpo) {
    let p, dir, soltar, liberar, privado;
    try { p = conferirIntencaoSe(corpo); } catch { return falha('INTENCAO_SE_INVALIDA'); }
    let existente = false;
    try { ({ dir } = await abrirSe(base, p));existente = true;
      if (!retomarPreEnvio || !await conferirPreEnvio(dir)) return recuperar(p);
    } catch (e) { if (e.code !== 'ENOENT') return falha('INTENCAO_SE_CONFLITANTE'); }
    if (!emitir || !autorizacao || ['documento', 'pedido_id', 'responsavel_id'].some(k => p[k] !== autorizacao[k])
      || autorizacao.max_emissoes !== 1 || typeof comChrome !== 'function' || typeof preparar !== 'function') return falha('SE_EMISSAO_NAO_AUTORIZADA');
    try {
      if (!existente) ({ dir } = await abrirSe(base, p, true));
      soltar = await adquirirTravaAl(join(dir, 'operacao.lock'));liberar = await adquirirTravaAl(join(base, 'navegador.lock'));privado = registrarSe(dir, token);
      if (existente) {
        if (!await conferirPreEnvio(dir)) throw Error('RETOMADA_SE_RECUSADA');
        await gravarSe(dir, 'retomada-pre-envio.json', JSON.stringify({ ...p, motivo: 'GUARDA_ANTES_DE_TRANSMITIR', post_anterior: 0, instante: new Date().toISOString() }));
      }
      return await comChrome('sefaz-se-job', async page => {
        const frame = await preparar(page, p, privado);const guarda = await vigiar(frame._client(), { documento: p.documento, privado,
          cookies: () => page.browserContext().cookies(),
          reservarEmissao: () => gravarSe(dir, 'emissao.json', JSON.stringify({ ...p, instante: new Date().toISOString(), max_post: 1 })),
          reservarDownload: () => gravarSe(dir, 'download.json', JSON.stringify({ ...p, instante: new Date().toISOString(), max_get: 1 })),
        });
        try {
          void frame.click('#confirm-button button').catch(() => {});let timer;
          const r = await Promise.race([guarda.resultado,new Promise(resolve => { timer = setTimeout(() => resolve(falha('SE_RESULTADO_INDETERMINADO')), limiteMs); })]).finally(() => clearTimeout(timer));
          if (r.estado !== 'PDF_CAPTURADO') return r;return await finalizar(dir, p, false);
        } finally { await privado('ESTADO_FINAL', guarda.estado());await guarda.fechar(); }
      });
    } catch (e) { await privado?.('FALHA_TECNICA', { nome: e.name, mensagem: e.message }).catch(() => {});return falha('SE_ATO_INDETERMINADO_SEM_REENVIO'); }
    finally { await liberar?.();await soltar?.(); }
  } };
}
/** Implantação nominal do piloto; mantém autorização por intenção e gate externo separados. */
export function criarAtendimentoAutenticadoSe({ autenticacao, recuperarSessaoReport = false, ...opcoes }) {
  return criarAtendimentoSe({ ...opcoes, preparar: (page, p, registrar) => prepararFormularioSe(page, p, {
    registrar, autenticar: criarAutenticadorSe({ ...autenticacao, registrar }),
  }), ...(recuperarSessaoReport ? { recuperarComA1: args => recuperarReportA1Se({ ...args,
    comChrome: opcoes.comChrome, autenticacao, baixar: opcoes.baixar ?? baixarSe }) } : {}) });
}
let atendimento;
async function atual() {
  if (!atendimento) {
    const { config } = await import('../config.js');
    // Nova emissão permanece dependente de implantação nominal do autenticador/formulário.
    // O serviço compartilhado nunca transforma uma URL configurada em autorização emissora.
    atendimento = criarAtendimentoSe({ base: process.env.RPA_SEFAZ_SE_ATOS_DIR ?? '/estado/sefaz-se-api/atos',
      token: config.token, emitir: false });
  }
  return atendimento;
}
export async function pedirCertidaoSe(c) { return (await atual()).consultar(c); }
export async function recuperarCertidaoSe(c) { return (await atual()).recuperar(c); }
