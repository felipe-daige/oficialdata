/** CE: uma intenção, uma submissão. Recuperação exclusivamente dos arquivos locais. */
import { readFile, open, unlink } from 'node:fs/promises';
import { join } from 'node:path';
import { createHash } from 'node:crypto';
import { ENTRADA_CE, vigiarCe } from './medicao.mjs';
import { identificarHtmlCertidaoCe } from './documento.mjs';
import { conferirIntencaoCe, abrirIntencaoCe, gravarPrivadoCe, registradorPrivadoCe } from './arquivos.mjs';
import { imprimirHtmlCe, TIPO_HTML_CE, BRASAO_CE } from './impressao.mjs';
const hash = b => createHash('sha256').update(b).digest('hex');
const falha = codigo => ({ estado: 'FALHA', codigo, recuperavel: false });
async function concluir(dir, html, pdf, proveniencia = 'ATO_DA_INTENCAO') {
  await gravarPrivadoCe(dir, 'resultado.json', JSON.stringify({ estado: 'SUCESSO', posts: 1,
    formato_original: 'HTML', html_content_type: TIPO_HTML_CE, pdf_tipo: 'IMPRESSAO_DERIVADA',
    html_sha256: hash(html), sha256: hash(pdf), proveniencia,
    concluido_em: new Date().toISOString(), custo_externo_reais: 0 }));
}
export async function entregaCe(dir, plano) {
  const r = JSON.parse(await readFile(join(dir, 'resultado.json'), 'utf8'));
  const html = await readFile(join(dir, 'original.html')), pdf = await readFile(join(dir, 'impressao.pdf'));
  if (!identificarHtmlCertidaoCe(html, plano.documento) || r.html_sha256 !== hash(html) || r.sha256 !== hash(pdf)
    || pdf.subarray(0, 5).toString() !== '%PDF-') throw Error('ARQUIVO_CE_DIVERGENTE');
  return { ...r, html_base64: html.toString('base64'), pdf_base64: pdf.toString('base64') };
}
export function criarAtendimentoCe({ base, token, comChrome, emitir = false }) {
  const recuperar = async corpo => {
    let fd, lock;
    try {
      const p = conferirIntencaoCe(corpo), dir = await abrirIntencaoCe(base, p);
      lock = join(dir, 'recuperacao.lock');fd = await open(lock, 'wx', 0o600);
      try { await readFile(join(dir, 'resultado.json')); }
      catch (e) {
        if (e.code !== 'ENOENT') throw e;
        const html = await readFile(join(dir, 'original.html'));
        const post = JSON.parse(await readFile(join(dir, 'post.json'), 'utf8'));
        if (post.documento !== p.documento || !identificarHtmlCertidaoCe(html, p.documento)) throw Error('ORIGINAL_CE_NAO_CONFERIDO');
        let pdf;
        try { pdf = await readFile(join(dir, 'impressao.pdf')); }
        catch (e) {
          if (e.code !== 'ENOENT') throw e;
          const brasao = await readFile(join(dir, 'brasao.gif'));
          pdf = await comChrome('sefaz-ce-recuperacao-offline', page => imprimirHtmlCe(page, html, brasao, p.documento));
          await gravarPrivadoCe(dir, 'impressao.pdf', pdf);
        }
        await concluir(dir, html, pdf);
      }
      return { ...await entregaCe(dir, p), recuperacao: 'ARQUIVO_LOCAL_SEM_ORIGEM' };
    } catch { return falha('DOCUMENTO_CE_LOCAL_NAO_DISPONIVEL_SEM_REEMISSAO'); }
    finally { if (fd) { await fd.close();await unlink(lock); } }
  };
  return { recuperar, async consultar(corpo) {
    let p, dir;
    try { p = conferirIntencaoCe(corpo); }
    catch { return falha('INTENCAO_CE_INVALIDA'); }
    // Pedido existente nunca volta ao desafio/POST, mesmo se resultado estiver incompleto.
    try { await abrirIntencaoCe(base, p);return await recuperar(corpo); }
    catch (e) { if (e.code !== 'ENOENT') return falha('INTENCAO_CE_CONFLITANTE'); }
    if (!emitir) return falha('EMISSAO_CE_EM_MANUTENCAO');
    try { dir = await abrirIntencaoCe(base, p, true); }
    catch { return falha('INTENCAO_CE_JA_RESERVADA'); }
    try {
      const privado = registradorPrivadoCe(dir, token);
      return await comChrome('sefaz-ce-api', async (page, browser) => {
        const guarda = await vigiarCe(page, p, {
          reservarDesafio: async d => {
            await gravarPrivadoCe(dir, 'desafio.json', JSON.stringify(d));
            await privado('SESSAO_ANTES', { cookies: await page.browserContext().cookies() });
          }, marcarPost: d => gravarPrivadoCe(dir, 'post.json', JSON.stringify(d)),
          marcarDownload: d => privado('DOWNLOAD_RESERVADO', d), registrarPrivado: privado,
        });
        let timer;
        const esperar = async promessa => {
          try { return await Promise.race([promessa, new Promise(resolve => { timer = setTimeout(() => resolve(falha('CE_INDETERMINADO_SEM_REPETICAO')), 45000); })]); }
          finally { clearTimeout(timer); }
        };
        try {
          await page.goto(ENTRADA_CE, { waitUntil: 'networkidle2', timeout: 35000 });
          await page.click('label[for="cnpj"]');await page.type('#codigoDevedor', p.documento);
          if (await page.$eval('#codigoDevedor', e => e.value.replace(/[.\/-]/g, '')) !== p.documento) throw Error('PREENCHIMENTO_CE_DIVERGENTE');
          await guarda.iniciarDesafio(() => page.click('button[onclick="consultar();"]'));
          const r = await esperar(guarda.html);
          if (r.estado !== 'HTML_CAPTURADO_CONFERIR_DESFECHO') return falha('RESULTADO_CE_A_CONFERIR');
          await gravarPrivadoCe(dir, 'consulta.html', r.bytes);
          await privado('SESSAO_APOS', { cookies: await page.browserContext().cookies() });
          await page.waitForFunction(() => document.querySelector('#postButton')?.getAttribute('data-num-certificado'), { timeout: 5000 });
          const destino = await page.evaluate(() => {
            const anterior = window.open;let u = null;
            try { window.open = url => { if (u !== null) throw Error('MULTIPLOS_DOWNLOADS');u = new URL(url, location.href).href;return null; };enviarGet();return u; }
            finally { window.open = anterior; }
          });
          guarda.prepararDownload(destino);
          await page.goto(destino, { waitUntil: 'domcontentloaded', timeout: 30000 }).catch(() => {});
          const d = await esperar(guarda.pdf);
          if (!d.bytes || !identificarHtmlCertidaoCe(d.bytes, p.documento)) return falha('DOCUMENTO_CE_NAO_CONFERIDO');
          await gravarPrivadoCe(dir, 'original.html', d.bytes);
          const imagem = await fetch(BRASAO_CE, { redirect: 'error', signal: AbortSignal.timeout(10000) });
          if (!imagem.ok) throw Error('BRASAO_CE_NAO_DISPONIVEL');
          const brasao = Buffer.from(await imagem.arrayBuffer());await gravarPrivadoCe(dir, 'brasao.gif', brasao);
          const pagina = await browser.newPage();let pdf;
          try { pdf = await imprimirHtmlCe(pagina, d.bytes, brasao, p.documento); } finally { await pagina.close(); }
          await gravarPrivadoCe(dir, 'impressao.pdf', pdf);await concluir(dir, d.bytes, pdf);
          return await entregaCe(dir, p);
        } finally { clearTimeout(timer);await guarda.fechar(); }
      });
    } catch { return falha('ATO_CE_A_CONFERIR_SEM_REPETICAO'); }
  } };
}
let atendimento;
async function atual() {
  if (!atendimento) {
    const [{ config }, { comChromeHonesto }] = await Promise.all([import('../config.js'), import('../navegador-honesto.js')]);
    atendimento = criarAtendimentoCe({ base: process.env.RPA_SEFAZ_CE_ATOS_DIR ?? '/estado/sefaz-ce-api/atos', token: config.token,
      comChrome: comChromeHonesto, emitir: process.env.RPA_SEFAZ_CE_EMITIR === 'true' });
  }
  return atendimento;
}
export async function pedirCertidaoCe(corpo) { return (await atual()).consultar(corpo); }
export async function recuperarCertidaoCe(corpo) { return (await atual()).recuperar(corpo); }
