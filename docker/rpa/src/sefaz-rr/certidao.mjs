/** RR: job nativo nominal; após reserva existente só recupera, nunca reemite. */
import { readFile, readdir } from 'node:fs/promises';
import { join, dirname } from 'node:path';
import { get } from 'node:https';
import { abrirRr, gravarRr, registrarRr, lerCapturaRr, existeRr, shaRr } from './arquivos.mjs';
import { conferirIntencaoRr, recuperarEntregaRr } from './entrega.mjs';
import { vigiarRr, ENTRADA_RR, EVENTOS_RR } from './medicao.mjs';
import { conferirDownloadRr, extrairDownloadRr } from './documento.mjs';
import { prepararRr, confirmarRr } from './navegacao.mjs';
import { adquirirTravaAl as trava } from '../sefaz-al/trava.mjs';
const falha = codigo => ({ estado: 'FALHA', codigo, recuperavel: false });
export function cookiesRr(cookies, url) {
  const u = new URL(conferirDownloadRr(url));
  return cookies.filter(c => {
    const d = c.domain?.replace(/^\./, ''), p = c.path ?? '/';
    return d && (d === u.hostname || c.domain.startsWith('.') && u.hostname.endsWith('.' + d))
      && (u.pathname === p || u.pathname.startsWith(p.endsWith('/') ? p : p + '/')) && !(c.expires > 0 && c.expires * 1000 < Date.now());
  }).map(c => c.name + '=' + c.value).join('; ');
}
export async function baixarRr(url, cookie) {
  conferirDownloadRr(url);
  return new Promise((resolve, reject) => {
    const q = get(url, { rejectUnauthorized: true, timeout: 20000, headers: { Cookie: cookie, Referer: ENTRADA_RR, Accept: 'application/pdf' } }, r => {
      let n = 0;const partes = [];
      r.on('data', b => { n += b.length;if (n > 5 * 1024 * 1024) r.destroy(Error('PDF_RR_EXCESSIVO'));else partes.push(b); });
      r.on('error', reject);r.on('end', () => resolve({ http: r.statusCode, headers: r.headers, bytes: Buffer.concat(partes) }));
    });q.on('timeout', () => q.destroy(Error('DOWNLOAD_RR_TEMPO')));q.on('error', reject);
  });
}
export function criarAtendimentoRr({ base, token, emitir = false, autorizacao: autorizacaoBase, comChrome, ocr,
  preparar = prepararRr, confirmar = confirmarRr, vigiar = vigiarRr, baixar = baixarRr, limiteMs = 30000 } = {}) {
  async function finalizar(dir, p, recuperacao) {
    const privado = registrarRr(dir, token);
    if (!await existeRr(dir, 'resultado.json')) {
      const ato = JSON.parse(await readFile(join(dir, 'emissao.json'), 'utf8'));
      if (ato.documento !== p.documento || ato.pedido_id !== p.pedido_id) throw Error('ATO_RR_DIVERGENTE');
      const retorno = await lerCapturaRr(dir, token, 'EMISSAO_RETORNO');
      if (retorno.http !== 200) throw Error('EMISSAO_RR_SEM_SUCESSO');
      const url = extrairDownloadRr(Buffer.from(retorno.bytes_base64, 'base64'));
      let download;
      try { download = await lerCapturaRr(dir, token, 'DOWNLOAD_RETORNO'); }
      catch (e) {
        if (e.message !== 'CAPTURA_RR_AUSENTE_OU_AMBIGUA' || (await readdir(dir)).some(n => n.endsWith('-DOWNLOAD_RETORNO.enc'))
          || await existeRr(dir, 'download.json')) throw Error('DOWNLOAD_RR_INDETERMINADO');
        const contexto = await lerCapturaRr(dir, token, 'CHECKPOINT_PRE_EMISSAO'), cookie = cookiesRr(contexto.cookies, url);
        await privado('CHECKPOINT_PRE_DOWNLOAD', { url, cookie });
        await gravarRr(dir, 'download.json', JSON.stringify({ ...p, url_sha256: shaRr(url), max_get: 1, iniciado_em: new Date().toISOString() }));
        const r = await baixar(url, cookie);await privado('DOWNLOAD_RETORNO', r);download = { ...r, bytes_base64: r.bytes.toString('base64') };
      }
      const pdf = Buffer.from(download.bytes_base64, 'base64');
      if (download.http !== 200 || pdf.subarray(0, 5).toString() !== '%PDF-' || pdf.length > 5 * 1024 * 1024) throw Error('PDF_RR_INVALIDO');
      if (await existeRr(dir, 'original.pdf')) {
        if (!pdf.equals(await readFile(join(dir, 'original.pdf')))) throw Error('ORIGINAL_RR_DIVERGENTE');
      } else await gravarRr(dir, 'original.pdf', pdf);
      const captcha = JSON.parse(await readFile(join(dir, 'captcha.json'), 'utf8'));
      await gravarRr(dir, 'resultado.json', JSON.stringify({ estado: 'SUCESSO', sha256: shaRr(pdf),
        proveniencia: 'EMISSAO_NATIVA_NO_JOB_API', captcha: captcha.motor,
        custo_externo_reais: captcha.custo_externo_reais, custo_usd: captcha.custo_usd ?? null,
        identidade_escopo_datas: 'CONFERENCIA_OBRIGATORIA_PROVIDER', concluido_em: new Date().toISOString() }));
    }
    const meta = JSON.parse(await readFile(join(dir, 'resultado.json'), 'utf8')), pdf = await readFile(join(dir, 'original.pdf'));
    if (pdf.subarray(0, 5).toString() !== '%PDF-' || pdf.length > 5 * 1024 * 1024 || shaRr(pdf) !== meta.sha256) throw Error('PDF_RR_DIVERGENTE');
    return { ...meta, pdf_base64: pdf.toString('base64'), emissao_nova: !recuperacao, recuperacao: recuperacao ? 'CHECKPOINT_SEM_REEMISSAO' : null };
  }
  const recuperar = async corpo => {
    let soltar;
    try {
      const { p, dir } = await abrirRr(base, corpo);soltar = await trava(join(dir, 'operacao.lock'));
      const r = JSON.parse(await readFile(join(dir, 'reserva.json'), 'utf8'));
      return r.formato ? await finalizar(dir, p, true) : await recuperarEntregaRr(base, p);
    } catch { return falha('RR_CHECKPOINT_INDETERMINADO_SEM_REEMISSAO'); }
    finally { await soltar?.(); }
  };
  return { recuperar, async consultar(corpo) {
    let p, dir, soltar, liberar, privado, etapa = 'RESERVA';
    try { p = conferirIntencaoRr(corpo); } catch { return falha('INTENCAO_RR_INVALIDA'); }
    try { await abrirRr(base, p);return recuperar(p); } catch (e) { if (e.code !== 'ENOENT') return falha('INTENCAO_RR_CONFLITANTE'); }
    // Autorização fixa (piloto) ou por pedido (autônomo, com teto mensal): a função devolve null sem orçamento.
    const autorizacao = typeof autorizacaoBase === 'function' ? await autorizacaoBase(p) : autorizacaoBase;
    const ocrAutorizado = autorizacao?.solver_pago === false && ocr?.pago !== true
      || autorizacao?.solver_pago === true && autorizacao.fornecedor === '2captcha' && autorizacao.max_tarefas === 1
        && ocr?.pago === true && ocr.fornecedor === '2captcha' && ocr.limite === 1;
    if (!emitir || !autorizacao || ['pedido_id', 'responsavel_id', 'documento'].some(k => p[k] !== autorizacao[k])
      || autorizacao.max_emissoes !== 1 || !ocrAutorizado || typeof ocr !== 'function') return falha('RR_SEM_AUTORIZACAO_NOMINAL_OU_OCR');
    try {
      ({ dir } = await abrirRr(base, p, true));soltar = await trava(join(dir, 'operacao.lock'));liberar = await trava(join(base, 'navegador.lock'));
      privado = registrarRr(dir, token);await gravarRr(dir, 'autorizacao.json', JSON.stringify(autorizacao));
      return await comChrome('sefaz-rr-job', async page => {
        const g = await vigiar(page, { documento: p.documento, privado, emitir: true, reterEmissao: true,
          reservar: d => gravarRr(dir, d.evento === EVENTOS_RR.dialogo ? 'emissao.json' : 'evento-' + d.evento.replace(/[^A-Za-z0-9]/g, '_') + '-' + d.numero + '.json', JSON.stringify({ ...d, ...p })) });
        try {
          etapa = 'FORMULARIO';const img = await preparar(page, p.documento, p.nome ?? autorizacao.nome ?? null, g);
          etapa = 'OCR';await privado('CAPTCHA_IMAGEM', { imagem_base64: img.bytes.toString('base64'), imagem_sha256: shaRr(img.bytes) });
          const r = await ocr(img.bytes, privado);await privado('CAPTCHA_OCR', r);
          if (r.estado !== 'LEITURA_AUTOMATICA' || !/^[a-z]{3,10}$/.test(r.texto) || r.imagem_sha256 !== shaRr(img.bytes)) return falha('RR_OCR_SEM_CONSENSO_SEM_CONFIRMACAO');
          if (shaRr(Buffer.from(await img.imagem.screenshot())) !== r.imagem_sha256) return falha('RR_IMAGEM_ALTERADA_SEM_CONFIRMACAO');
          await gravarRr(dir, 'captcha.json', JSON.stringify({ estado: r.estado, motor: r.motor, imagem_sha256: r.imagem_sha256,
            duracao_ms: r.duracao_ms, custo_externo_reais: r.custo_externo_reais, custo_usd: r.custo_usd ?? null }));
          etapa = 'CONFIRMAR';await confirmar(page, r.texto, p.documento);await g.drenar();
          // O XHR GeneXus é síncrono: reter sua resposta pode bloquear o comando
          // click até o timeout CDP, mesmo após EMISSAO_RETORNO já estar durável.
          // A evidência do guarda conclui o ato; nunca clicar novamente.
          etapa = 'EMITIR';
          void Promise.resolve().then(() => page.click('#jsmsgbox_btnOk')).catch(() => {});
          let timer;const retorno = await Promise.race([g.resultado,
            new Promise(resolve => { timer = setTimeout(() => resolve({}), limiteMs); })]).finally(() => clearTimeout(timer));
          if (retorno.http !== 200) return falha('RR_EMISSAO_INDETERMINADA_SEM_REENVIO');
          etapa = 'DOWNLOAD';return await finalizar(dir, p, false);
        } finally { await privado('ESTADO_FINAL', { etapa, guarda: g.estado() }).catch(() => {});await g.fechar(); }
      });
    } catch (e) { await privado?.('FALHA_TECNICA', { etapa, nome: e.name, mensagem: e.message }).catch(() => {});return falha('RR_ATO_INDETERMINADO_CONFERIR_CHECKPOINT'); }
    finally { await liberar?.();await soltar?.(); }
  } };
}
let atendimento;
/**
 * Modo autônomo (09/12/2026): cada pedido ganha a própria autorização (1 emissão, 1 OCR pago do 2Captcha)
 * enquanto o livro do mês couber no teto `RPA_SEFAZ_RR_TETO_USD_MES` (padrão US$ 3). Reserva de pior caso
 * por pedido (US$ 0,01; o OCR medido custou US$ 0,0055), gravada antes do gasto.
 */
export function criarAutorizacaoAutonomaRr({ livro, tetoUsd = 3, reservaUsd = 0.01, agora = () => Date.now(), ler = readFile, anexar }) {
  return async p => {
    const mes = new Date(agora() - 3 * 3600000).toISOString().slice(0, 7);
    const linhas = (await ler(livro, 'utf8').catch(() => '')).split('\n').filter(Boolean).map(l => { try { return JSON.parse(l); } catch { return {}; } });
    const gasto = linhas.filter(l => l.mes === mes).reduce((t, l) => t + (Number(l.reserva_usd) || 0), 0);
    if (gasto + reservaUsd > tetoUsd + 1e-9) return null;
    await anexar(livro, JSON.stringify({ mes, ts: new Date(agora()).toISOString(), pedido_id: p.pedido_id, reserva_usd: reservaUsd }) + '\n');
    return { pedido_id: p.pedido_id, responsavel_id: p.responsavel_id, documento: p.documento,
      max_emissoes: 1, solver_pago: true, fornecedor: '2captcha', max_tarefas: 1 };
  };
}
async function atual() {
  if (!atendimento) {
    const [{ config }, { comChromeHonesto }] = await Promise.all([import('../config.js'), import('../navegador-honesto.js')]);
    const base = process.env.RPA_SEFAZ_RR_ATOS_DIR ?? '/estado/sefaz-rr-api/atos';
    const chave = process.env.RPA_SEFAZ_RR_OCR_CHAVE;
    const autonomo = process.env.RPA_SEFAZ_RR_AUTONOMO === '1' && typeof chave === 'string' && chave.length >= 16;
    let autorizacao = process.env.RPA_SEFAZ_RR_AUTORIZACAO ? JSON.parse(await readFile(process.env.RPA_SEFAZ_RR_AUTORIZACAO, 'utf8')) : null;
    let ocr;
    if (autonomo) {
      const { appendFile } = await import('node:fs/promises');
      autorizacao = criarAutorizacaoAutonomaRr({ livro: join(dirname(base), 'autonomo-livro.jsonl'),
        tetoUsd: Number(process.env.RPA_SEFAZ_RR_TETO_USD_MES) || 3, anexar: appendFile });
      // OCR pago de uso único: uma instância nova por pedido.
      const { criarOcrPagoRr } = await import('./ocr-pago.mjs');
      ocr = async (bytes, registrar) => criarOcrPagoRr({ chave, autorizado: true })(bytes, registrar);
      ocr.pago = true;ocr.fornecedor = '2captcha';ocr.limite = 1;
    } else {
      let motor, modelo;const inclinacao = process.env.RPA_SEFAZ_RR_INCLINACAO_DIR ? async bytes => {
        modelo ??= (await import('./inclinacao.mjs')).criarInclinacaoRr({ diretorio: process.env.RPA_SEFAZ_RR_INCLINACAO_DIR });return (await modelo)(bytes);
      } : null;
      ocr = process.env.RPA_SEFAZ_RR_OCR_DIR ? async bytes => {
        motor ??= (await import('./captcha.mjs')).criarOcrRr({ diretorio: process.env.RPA_SEFAZ_RR_OCR_DIR, inclinacao });return (await motor)(bytes);
      } : null;
    }
    atendimento = criarAtendimentoRr({ base, token: config.token,
      emitir: process.env.RPA_SEFAZ_RR_EMITIR === 'true', autorizacao, ocr, comChrome: comChromeHonesto });
  }return atendimento;
}
export async function pedirCertidaoRr(c) { return (await atual()).consultar(c); }
export async function recuperarCertidaoRr(c) { return (await atual()).recuperar(c); }
