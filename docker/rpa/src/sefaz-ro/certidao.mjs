/**
 * RO: CND estadual pelo portal JSP público da SEFIN (09/12/2026).
 *
 * Provado no CNPJ da casa: Chrome honesto SEM bloquear pedidos (os não-GET da página são o chat
 * `sydleone` e o Google Analytics; a página não tem reCAPTCHA), captcha de imagem lido pelo OCR pago do
 * 2Captcha, um POST para `certidaoNegativaResultado.jsp` e a certidão em HTML (sem PDF da origem).
 * O robô guarda o HTML original e uma impressão em PDF do próprio Chrome.
 *
 * Reserva por pedido antes de qualquer ato; repetir o pedido devolve o que foi gravado, nunca reemite.
 */
import { mkdir, open, readFile } from 'node:fs/promises';
import { join, dirname, isAbsolute } from 'node:path';
import { createHash } from 'node:crypto';
import { ENTRADA_RO, RESULTADO_RO } from './medicao.mjs';

const sha = b => createHash('sha256').update(b).digest('hex');
const falha = (codigo, extra = {}) => ({ estado: 'FALHA', codigo, recuperavel: false, ...extra });

export function cnpjValidoRo(d) {
  if (typeof d !== 'string' || !/^\d{14}$/.test(d) || /^(\d)\1{13}$/.test(d)) return false;
  const dv = n => { let s = 0, p = n - 7;for (let i = 0; i < n; i++) { s += Number(d[i]) * p--;if (p < 2) p = 9; } const r = s % 11;return r < 2 ? 0 : 11 - r; };
  return dv(12) === Number(d[12]) && dv(13) === Number(d[13]);
}
export function cpfValidoRo(d) {
  if (typeof d !== 'string' || !/^\d{11}$/.test(d) || /^(\d)\1{10}$/.test(d)) return false;
  const dv = n => { let s = 0;for (let i = 0; i < n; i++) s += Number(d[i]) * (n + 1 - i);const r = (s * 10) % 11;return r === 10 ? 0 : r; };
  return dv(9) === Number(d[9]) && dv(10) === Number(d[10]);
}

export function conferirIntencaoRo(c) {
  const doc = String(c?.documento ?? '').replace(/[.\/-]/g, '');
  if (!(cnpjValidoRo(doc) || cpfValidoRo(doc)) || !/^[a-f0-9]{8}-[a-f0-9]{4}-[45][a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/i.test(c?.pedido_id ?? '')
    || !/^[1-9]\d{0,15}$/.test(String(c?.responsavel_id ?? '')) || Object.keys(c).some(k => !['documento', 'pedido_id', 'responsavel_id'].includes(k))) throw Error('INTENCAO_RO_INVALIDA');
  return { documento: doc, tipo: doc.length === 14 ? '3' : '2', pedido_id: c.pedido_id.toLowerCase(), responsavel_id: String(c.responsavel_id) };
}

async function gravar(dir, nome, bytes) {
  const f = await open(join(dir, nome), 'wx', 0o600);
  try { await f.writeFile(bytes);await f.sync(); } finally { await f.close(); }
}

/** Lê a certidão da página de resultado: só negativa conferida com o alvo vira SUCESSO. */
export function lerResultadoRo(texto, documento) {
  const t = String(texto ?? '').replace(/\s+/g, ' ');
  const numero = t.match(/Certid[ãa]o N[úu]mero:?\s*(\d{8,20})/i)?.[1] ?? null;
  const controle = t.match(/C[óo]digo de Controle:?\s*(\d{4,20})/i)?.[1] ?? null;
  const doc = t.match(/CNPJ\/CPF:?\s*([\d.\/-]{11,18})/i)?.[1]?.replace(/\D/g, '') ?? null;
  const emitida = t.match(/Emitida em\.*:?\s*(\d{2}\/\d{2}\/\d{4} \d{2}:\d{2}:\d{2})/i)?.[1] ?? null;
  const validade = t.match(/Validade\.*:?\s*(\d{2}\/\d{2}\/\d{4})/i)?.[1] ?? null;
  const negativa = /CERTID[ÃA]O NEGATIVA DE TRIBUTOS ESTADUAIS/i.test(t) && /N[ÃA]O CONSTAM d[ée]bitos/i.test(t);
  const positiva = /CERTID[ÃA]O POSITIVA/i.test(t) || /CONSTAM d[ée]bitos/i.test(t) && !/N[ÃA]O CONSTAM/i.test(t);
  return { numero, controle, documento: doc, emitida, validade,
    situacao: negativa ? 'NEGATIVA' : positiva ? 'POSITIVA' : null, confere: doc === documento };
}

export function criarAtendimentoRo({ base, emitir = false, autorizacao, ocr, comChrome, tetoNavegacaoMs = 45000 } = {}) {
  const pasta = id => join(base, sha('RO:' + id));
  async function lerResultado(dir) {
    const meta = JSON.parse(await readFile(join(dir, 'resultado.json'), 'utf8'));
    const pdf = await readFile(join(dir, 'impressao.pdf')), html = await readFile(join(dir, 'original.html'));
    if (sha(pdf) !== meta.sha256 || sha(html) !== meta.html_sha256) throw Error('RESULTADO_RO_DIVERGENTE');
    return { ...meta, pdf_base64: pdf.toString('base64'), html_base64: html.toString('base64') };
  }
  const recuperar = async corpo => {
    let p;try { p = conferirIntencaoRo(corpo); } catch { return falha('INTENCAO_RO_INVALIDA'); }
    try { return { ...await lerResultado(pasta(p.pedido_id)), emissao_nova: false, recuperacao: 'RESULTADO_GRAVADO' }; }
    catch { return falha('RO_SEM_RESULTADO_GRAVADO'); }
  };
  return { recuperar, async consultar(corpo) {
    let p;try { p = conferirIntencaoRo(corpo); } catch { return falha('INTENCAO_RO_INVALIDA'); }
    if (!isAbsolute(base ?? '')) return falha('BASE_RO_INVALIDA');
    const dir = pasta(p.pedido_id);
    // Pedido já reservado: só recupera; nunca abre outro navegador nem outro POST.
    try { await readFile(join(dir, 'reserva.json'));return recuperar(corpo); } catch (e) { if (e.code !== 'ENOENT') return falha('RESERVA_RO_ILEGIVEL'); }
    let aut;
    try { aut = typeof autorizacao === 'function' ? await autorizacao(p) : autorizacao; } catch { return falha('RO_AUTORIZACAO_INDISPONIVEL_SEM_ATO'); }
    if (!emitir || !aut || aut.pedido_id !== p.pedido_id || aut.documento !== p.documento || typeof ocr !== 'function') return falha('RO_SEM_AUTORIZACAO_OU_OCR');
    await mkdir(base, { recursive: true, mode: 0o700 });
    try { await mkdir(dir, { mode: 0o700 }); } catch { return falha('INTENCAO_RO_CONFLITANTE'); }
    await gravar(dir, 'reserva.json', JSON.stringify({ ...p, uf: 'RO', reservado_em: new Date().toISOString() }));
    let etapa = 'NAVEGADOR';
    try {
      return await comChrome('sefaz-ro-certidao', async page => {
        page.on('dialog', d => d.dismiss().catch(() => {}));
        etapa = 'FORMULARIO';
        await page.goto(ENTRADA_RO, { waitUntil: 'networkidle2', timeout: tetoNavegacaoMs });
        await page.select('#tipoParametro', p.tipo);await new Promise(r => setTimeout(r, 800));
        await page.click('#pCpf');await page.type('#pCpf', p.documento, { delay: 60 });
        if ((await page.$eval('#pCpf', e => e.value)).replace(/\D/g, '') !== p.documento) return falha('DOCUMENTO_RO_DIVERGENTE');
        etapa = 'OCR';
        const img = await page.$('img[src^="data:image/png"]');if (!img) return falha('CAPTCHA_RO_AUSENTE');
        const leitura = await ocr(Buffer.from(await img.screenshot()));
        const texto = String(leitura?.texto ?? '').trim().toLowerCase();
        await gravar(dir, 'captcha.json', JSON.stringify({ estado: leitura?.estado ?? null, custo_usd: leitura?.custo_usd ?? null, tamanho: texto.length }));
        if (!/^[a-z0-9]{4,6}$/.test(texto)) return falha('RO_OCR_SEM_LEITURA_SEM_ENVIO');
        await page.type('[name="sefin_response"]', texto, { delay: 60 });
        etapa = 'ENVIO';
        // Marcador antes do único POST: daqui em diante o pedido nunca é reenviado.
        await gravar(dir, 'envio.json', JSON.stringify({ ...p, iniciado_em: new Date().toISOString() }));
        await Promise.all([page.waitForNavigation({ waitUntil: 'networkidle2', timeout: tetoNavegacaoMs }).catch(() => {}), page.click('[name="Submit2"]')]);
        etapa = 'RESULTADO';
        const url = page.url().split('?')[0];
        const texto2 = await page.evaluate(() => document.body?.innerText ?? '');
        const r = lerResultadoRo(texto2, p.documento);
        if (url !== RESULTADO_RO || !r.confere || !r.situacao || !r.numero || !r.emitida) {
          await gravar(dir, 'recusa.json', JSON.stringify({ url, situacao: r.situacao, confere: r.confere, trecho: texto2.replace(/\s+/g, ' ').slice(0, 300) }));
          return falha('RO_RESULTADO_NAO_CONFERIDO_SEM_REENVIO');
        }
        const html = Buffer.from(await page.content(), 'utf8');
        const pdf = Buffer.from(await page.pdf({ format: 'A4', printBackground: true }));
        await gravar(dir, 'original.html', html);await gravar(dir, 'impressao.pdf', pdf);
        await gravar(dir, 'resultado.json', JSON.stringify({ estado: 'SUCESSO', situacao: r.situacao, certidao_numero: r.numero,
          codigo_controle: r.controle, documento_origem: r.documento, emitida_em_origem: r.emitida, validade_origem: r.validade,
          sha256: sha(pdf), html_sha256: sha(html), formato_original: 'HTML', pdf_tipo: 'IMPRESSAO_DERIVADA',
          custo_usd: leitura?.custo_usd ?? null, concluido_em: new Date().toISOString() }));
        return { ...await lerResultado(dir), emissao_nova: true, recuperacao: null };
      });
    } catch (e) {
      await gravar(dir, `falha-${Date.now()}.json`, JSON.stringify({ etapa, mensagem: String(e?.message ?? e).slice(0, 200) })).catch(() => {});
      return falha('RO_ATO_INDETERMINADO_CONFERIR_RESERVA');
    }
  } };
}

/** Uma emissão e um OCR por pedido enquanto o livro do mês couber no teto (reserva gravada antes do gasto). */
export function criarAutorizacaoAutonomaRo({ livro, tetoUsd = 3, reservaUsd = 0.01, agora = () => Date.now(), ler = readFile, anexar }) {
  return async p => {
    const mes = new Date(agora() - 3 * 3600000).toISOString().slice(0, 7);
    const linhas = (await ler(livro, 'utf8').catch(() => '')).split('\n').filter(Boolean).map(l => { try { return JSON.parse(l); } catch { return {}; } });
    const gasto = linhas.filter(l => l.mes === mes).reduce((t, l) => t + (Number(l.reserva_usd) || 0), 0);
    if (gasto + reservaUsd > tetoUsd + 1e-9) return null;
    await anexar(livro, JSON.stringify({ mes, ts: new Date(agora()).toISOString(), pedido_id: p.pedido_id, reserva_usd: reservaUsd }) + '\n');
    return { pedido_id: p.pedido_id, documento: p.documento, max_envios: 1, ocr_pago: true };
  };
}

/** OCR pago (2Captcha ImageToText), uma tarefa por pedido; consulta ilegível no meio da espera não perde a tarefa. */
export function criarOcrRo({ chave, fetchImpl = fetch, dormir = ms => new Promise(r => setTimeout(r, ms)), agora = Date.now }) {
  if (typeof chave !== 'string' || chave.length < 16) throw Error('OCR_RO_SEM_CHAVE');
  const api = async (rota, dados) => (await fetchImpl('https://api.2captcha.com/' + rota, { method: 'POST', redirect: 'error',
    headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ clientKey: chave, ...dados }), signal: AbortSignal.timeout(20000) })).json();
  return async imagem => {
    const criada = await api('createTask', { task: { type: 'ImageToTextTask', body: imagem.toString('base64'), case: false, minLength: 4, maxLength: 6 } }).catch(() => ({}));
    if (!criada.taskId || criada.errorId) return { estado: 'OCR_RO_RECUSADO', texto: '', custo_usd: null };
    let r;
    for (const fim = agora() + 90000; agora() < fim;) {
      await dormir(3000);
      try { r = await api('getTaskResult', { taskId: criada.taskId }); } catch { r = undefined;continue; }
      if (r?.errorId || r?.status === 'ready') break;
    }
    const custo = typeof r?.cost === 'string' && /^\d+(?:\.\d+)?$/.test(r.cost) ? r.cost : null;
    const texto = r?.status === 'ready' && typeof r.solution?.text === 'string' ? r.solution.text.trim().toLowerCase() : '';
    return { estado: texto ? 'LEITURA_AUTOMATICA' : 'OCR_RO_SEM_TEXTO', texto, custo_usd: custo };
  };
}

let atendimento;
async function atual() {
  if (!atendimento) {
    const { comChromeHonesto } = await import('../navegador-honesto.js');
    const base = process.env.RPA_SEFAZ_RO_ATOS_DIR ?? '/estado/sefaz-ro-api/atos';
    const chave = process.env.RPA_SEFAZ_RO_OCR_CHAVE;
    const autonomo = process.env.RPA_SEFAZ_RO_AUTONOMO === '1' && typeof chave === 'string' && chave.length >= 16;
    let autorizacao = null, ocr = null;
    if (autonomo) {
      const { appendFile } = await import('node:fs/promises');
      await mkdir(dirname(base), { recursive: true, mode: 0o700 });
      autorizacao = criarAutorizacaoAutonomaRo({ livro: join(dirname(base), 'autonomo-livro.jsonl'),
        tetoUsd: Number(process.env.RPA_SEFAZ_RO_TETO_USD_MES) || 3, anexar: appendFile });
      ocr = criarOcrRo({ chave });
    }
    atendimento = criarAtendimentoRo({ base, emitir: process.env.RPA_SEFAZ_RO_EMITIR === 'true', autorizacao, ocr, comChrome: comChromeHonesto });
  }
  return atendimento;
}
export async function pedirCertidaoRo(c) { return (await atual()).consultar(c); }
export async function recuperarCertidaoRo(c) { return (await atual()).recuperar(c); }
