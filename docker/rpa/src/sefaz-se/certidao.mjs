/**
 * CND estadual de SE para qualquer CNPJ ou CPF (aberta em 09/12/2026).
 *
 * Login pelo A1 da casa (`login.mjs`), formulário "Certidão Negativa" do SicEmissao com CNPJ ou CPF,
 * um POST nativo do aplicativo e o PDF ORIGINAL do report fazendário. Sem captcha, R$ 0 por pedido.
 *
 * Pedido = diretório por `pedido_id`. Resultado gravado é devolvido sem voltar à origem. Repetir a
 * emissão em SE não custa nada e só gera outra certidão do mesmo alvo, então uma tentativa que caiu
 * sem PDF pode tentar de novo, até `MAX_TENTATIVAS_SE` por pedido.
 */
import { mkdir, open, readFile } from 'node:fs/promises';
import { join, isAbsolute } from 'node:path';
import { createHash } from 'node:crypto';
import { get } from 'node:https';
import { ENTRADA_SE, autenticarSe } from './login.mjs';

export const EMISSOR_SE = 'https://sic.apps.sefaz.se.gov.br/api/v1/certidaoNegativa/emitirCertidaoNegativa';
export const REPORT_SE = 'https://integracao-fazendario.apps.sefaz.se.gov.br/report/fazendario/sic/imprimirCertidao/';
const FRAME_SE = 'https://sic-emissao.apps.sefaz.se.gov.br/private/certidao-negativa';
export const MAX_TENTATIVAS_SE = 3;
const sha = b => createHash('sha256').update(b).digest('hex');
const falha = (codigo, extra = {}) => ({ estado: 'FALHA', codigo, recuperavel: false, ...extra });
const dorme = ms => new Promise(r => setTimeout(r, ms));

function dvValido(d) {
  if (/^(\d)\1+$/.test(d)) return false;
  if (d.length === 11) {
    const dv = n => { let s = 0;for (let i = 0; i < n; i++) s += Number(d[i]) * (n + 1 - i);const r = (s * 10) % 11;return r === 10 ? 0 : r; };
    return dv(9) === Number(d[9]) && dv(10) === Number(d[10]);
  }
  const dv = n => { const p = n === 12 ? [5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2] : [6, 5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2];
    const r = p.reduce((s, x, i) => s + Number(d[i]) * x, 0) % 11;return r < 2 ? 0 : 11 - r; };
  return dv(12) === Number(d[12]) && dv(13) === Number(d[13]);
}

/** CNPJ → botão "CNPJ" (tpPessoa PJN); CPF → "CPF" (PF). Valores do enum do próprio aplicativo. */
export function planoSe(documento) {
  const d = String(documento ?? '').replace(/[.\/-]/g, '');
  if (!/^(\d{11}|\d{14})$/.test(d) || !dvValido(d)) throw Error('DOCUMENTO_SE_INVALIDO');
  return d.length === 11 ? { documento: d, botao: 'CPF', tpPessoa: 'PF' } : { documento: d, botao: 'CNPJ', tpPessoa: 'PJN' };
}

export function conferirIntencaoSe(corpo) {
  const plano = planoSe(corpo?.documento);
  if (!/^[a-f0-9]{8}-[a-f0-9]{4}-[1-5][a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/i.test(corpo?.pedido_id ?? '')
    || !/^[1-9]\d{0,15}$/.test(String(corpo?.responsavel_id ?? ''))
    || Object.keys(corpo).some(k => !['documento', 'pedido_id', 'responsavel_id'].includes(k))) throw Error('INTENCAO_SE_INVALIDA');
  return { ...plano, pedido_id: corpo.pedido_id.toLowerCase(), responsavel_id: String(corpo.responsavel_id) };
}

/**
 * Lê a resposta do POST emissor. Aceita só certidão do MESMO documento, com número/ano/modelo do
 * report; qualquer outra resposta é recusa da origem, com a mensagem dela.
 */
export function lerEmissaoSe(http, corpo, documento) {
  let j = null;try { j = JSON.parse(corpo); } catch { /* corpo ilegível */ }
  const d = j?.dados ?? {};
  if ([200, 201].includes(http) && [200, 201].includes(j?.cdRetorno) && String(d.cdPessoa ?? '').replace(/\D/g, '') === documento
    && /^\d{1,12}$/.test(String(d.nrCertidao)) && /^20\d\d$/.test(String(d.anoCertidao))
    && typeof d.templateCertidao === 'string' && /^[A-Za-z0-9_.-]{1,100}$/.test(d.templateCertidao)) {
    return { emitida: true, tpCertidao: String(d.tpCertidao ?? ''), nrCertidao: String(d.nrCertidao), anoCertidao: String(d.anoCertidao),
      templateCertidao: d.templateCertidao, nrAutenticacao: String(d.nrAutenticacao ?? ''), dtEmissao: String(d.dtEmissao ?? ''), dtValidade: String(d.dtValidade ?? '') };
  }
  const mensagem = [j?.msgUsuario, j?.message, j?.msgTecnica].find(m => typeof m === 'string' && m.trim());
  return { emitida: false, http, mensagem: mensagem ? mensagem.trim().slice(0, 400) : null };
}

/** Mesmos dois parâmetros que o modal do aplicativo manda ao report (cdPessoa extra dá 500). */
export function urlReportSe(e) {
  const u = new URL(REPORT_SE + e.templateCertidao);
  u.searchParams.set('nrCertidao', e.nrCertidao);u.searchParams.set('anoCertidao', e.anoCertidao);
  return u.href;
}

function baixarSe(url, authorization) {
  return new Promise((resolve, reject) => {
    const q = get(url, { headers: { Authorization: authorization, Accept: 'application/pdf' }, timeout: 30000 }, r => {
      const bs = [];let n = 0;
      r.on('data', b => { n += b.length;if (n > 5 * 1024 * 1024) r.destroy(Error('PDF_SE_EXCESSIVO'));else bs.push(b); });
      r.on('error', reject);r.on('end', () => resolve({ http: r.statusCode, bytes: Buffer.concat(bs) }));
    });q.on('error', reject);q.on('timeout', () => q.destroy(Error('DOWNLOAD_SE_TEMPO')));
  });
}

async function gravar(dir, nome, bytes) {
  const f = await open(join(dir, nome), 'w', 0o600);
  try { await f.writeFile(bytes);await f.sync(); } finally { await f.close(); }
}
const lerJson = async (dir, nome) => { try { return JSON.parse(await readFile(join(dir, nome), 'utf8')); } catch (e) { if (e.code === 'ENOENT') return null;throw e; } };

export async function abrirPedidoSe(base, p) {
  if (!isAbsolute(base)) throw Error('DIRETORIO_SE_INVALIDO');
  const dir = join(base, sha('SE:' + p.pedido_id));
  await mkdir(dir, { recursive: true, mode: 0o700 });
  const reserva = await lerJson(dir, 'reserva.json');
  if (!reserva) await gravar(dir, 'reserva.json', JSON.stringify({ documento: p.documento, pedido_id: p.pedido_id, responsavel_id: p.responsavel_id, reservado_em: new Date().toISOString() }));
  else if (reserva.documento !== p.documento || reserva.responsavel_id !== p.responsavel_id || reserva.pedido_id !== p.pedido_id) throw Error('INTENCAO_SE_CONFLITANTE');
  return dir;
}

async function entrega(dir, p) {
  const r = await lerJson(dir, 'resultado.json');
  if (!r) return null;
  const pdf = await readFile(join(dir, 'original.pdf'));
  if (r.sha256 !== sha(pdf) || pdf.subarray(0, 5).toString() !== '%PDF-' || r.documento !== p.documento) throw Error('ARQUIVO_SE_DIVERGENTE');
  return { ...r, pdf_base64: pdf.toString('base64') };
}

/**
 * `executar(page, p, opcoes)` faz a parte do navegador e devolve `{ emissao, pdf }` ou lança.
 * Injetável para os testes; o padrão é `emitirNoPortalSe`.
 */
export function criarAtendimentoSe({ base, comChrome, a1, emitir = false, executar = emitirNoPortalSe, limiteMs = 150000 }) {
  const recuperar = async corpo => {
    try { const p = conferirIntencaoSe(corpo);return await entrega(await abrirPedidoSe(base, p), p) ?? falha('SE_SEM_RESULTADO_LOCAL'); }
    catch { return falha('SE_SEM_RESULTADO_LOCAL'); }
  };
  return { recuperar, async consultar(corpo) {
    let p, dir;
    try { p = conferirIntencaoSe(corpo); } catch { return falha('INTENCAO_SE_INVALIDA'); }
    try { dir = await abrirPedidoSe(base, p); } catch { return falha('INTENCAO_SE_CONFLITANTE'); }
    try { const pronto = await entrega(dir, p);if (pronto) return { ...pronto, recuperacao: 'ARQUIVO_LOCAL' }; }
    catch { return falha('ARQUIVO_SE_DIVERGENTE'); }
    const recusa = await lerJson(dir, 'recusa.json');
    if (recusa) return falha('SE_NAO_EMITIU', { origem_respondeu: true, mensagem_origem: recusa.mensagem ?? null });
    if (!emitir) return falha('EMISSAO_SE_DESLIGADA');
    const tentativas = (await lerJson(dir, 'tentativas.json'))?.n ?? 0;
    if (tentativas >= MAX_TENTATIVAS_SE) return falha('SE_TENTATIVAS_ESGOTADAS');
    await gravar(dir, 'tentativas.json', JSON.stringify({ n: tentativas + 1, ultima: new Date().toISOString() }));
    const inicio = Date.now();
    let timer;
    try {
      const r = await Promise.race([
        comChrome('sefaz-se', page => executar(page, p, { a1, gravarEmissao: e => gravar(dir, `emissao-${tentativas + 1}.json`, JSON.stringify(e)) })),
        new Promise((_, rej) => { timer = setTimeout(() => rej(Error('SE_TEMPO_ESGOTADO')), limiteMs); }),
      ]);
      if (!r.emissao.emitida) {
        await gravar(dir, 'recusa.json', JSON.stringify({ ...r.emissao, em: new Date().toISOString() }));
        return falha('SE_NAO_EMITIU', { origem_respondeu: true, mensagem_origem: r.emissao.mensagem ?? null });
      }
      if (!Buffer.isBuffer(r.pdf) || r.pdf.subarray(0, 5).toString() !== '%PDF-' || r.pdf.length > 5 * 1024 * 1024) throw Error('PDF_SE_INVALIDO');
      await gravar(dir, 'original.pdf', r.pdf);
      await gravar(dir, 'resultado.json', JSON.stringify({ estado: 'SUCESSO', documento: p.documento, sha256: sha(r.pdf),
        tp_certidao: r.emissao.tpCertidao, numero_certidao: `${r.emissao.nrCertidao}/${r.emissao.anoCertidao}`,
        modelo: r.emissao.templateCertidao, autenticacao: r.emissao.nrAutenticacao, custo_externo_reais: 0,
        duracao_ms: Date.now() - inicio, concluido_em: new Date().toISOString() }));
      return await entrega(dir, p);
    } catch (e) {
      return falha('SE_FALHOU_SEM_PDF', { recuperavel: true, motivo: String(e?.message ?? e).slice(0, 120), tentativa: tentativas + 1 });
    } finally { clearTimeout(timer); }
  } };
}

/** Login, formulário, um clique em Confirmar e o PDF do report (o que o aplicativo baixa ou, se faltar, o nosso GET). */
export async function emitirNoPortalSe(page, p, { a1, gravarEmissao, login = autenticarSe }) {
  await login(page, a1);
  let resposta = null, authorization = null, pdfUi = null;
  const onReq = q => { if (q.url() === EMISSOR_SE && q.method() === 'POST') authorization = q.headers().authorization ?? null; };
  const onResp = async r => {
    try {
      if (r.url() === EMISSOR_SE && r.request().method() === 'POST') resposta = { http: r.status(), corpo: await r.text() };
      else if (r.url().startsWith(REPORT_SE) && r.request().method() === 'GET' && r.status() === 200) pdfUi ??= await r.buffer();
    } catch { /* corpo indisponível: o GET próprio cobre o PDF */ }
  };
  page.on('request', onReq);page.on('response', onResp);
  try {
    await page.goto(ENTRADA_SE, { waitUntil: 'domcontentloaded', timeout: 40000 });
    const frame = await page.waitForFrame(f => f.url() === FRAME_SE, { timeout: 30000 });
    await frame.waitForSelector('form p-selectbutton button', { timeout: 15000 });
    // Clique cedo demais (antes do Angular ligar o botão) não seleciona nada: medido em 09/12/2026,
    // o 1º pedido pelo atendente esperou 10 s por um campo que nunca veio. Repete até o campo aparecer.
    const selecionado = () => frame.evaluate(botao => !!document.querySelector('input[name="cdPessoa"]')
      && [...document.querySelectorAll('form p-selectbutton button')].some(b => b.textContent.trim() === botao && b.getAttribute('aria-pressed') === 'true'), p.botao);
    for (let i = 0; i < 5 && !(await selecionado()); i++) {
      const alvo = await frame.evaluateHandle(botao => [...document.querySelectorAll('form p-selectbutton button')].find(b => b.textContent.trim() === botao) ?? null, p.botao);
      const botao = alvo.asElement();
      if (!botao) throw Error('OPCAO_SE_AUSENTE');
      if (!(await botao.evaluate(e => e.getAttribute('aria-pressed') === 'true'))) await botao.click();
      const ate = Date.now() + 2500;
      while (Date.now() < ate && !(await selecionado())) await dorme(200);
    }
    if (!(await selecionado())) throw Error('TIPO_SE_NAO_SELECIONADO');
    // A máscara engole a 1ª tecla se a digitação começa logo depois do foco (medido em 09/12/2026:
    // 63112970000107 virou 31.129.700/0010-76). Pausa, Home, digita devagar e confere; repete se divergir.
    const digitos = () => frame.evaluate(() => (document.querySelector('input[name="cdPessoa"]')?.value ?? '').replace(/\D/g, ''));
    for (let i = 0; i < 3 && (await digitos()) !== p.documento; i++) {
      const input = await frame.$('input[name="cdPessoa"]');
      if (!input) throw Error('CAMPO_SE_AUSENTE');
      await input.click({ clickCount: 3 });await input.press('Backspace');await dorme(400);await input.press('Home');
      await input.type(p.documento, { delay: 40 });await input.press('Tab');await dorme(400);
    }
    if ((await digitos()) !== p.documento) throw Error('DOCUMENTO_SE_NAO_DIGITADO');
    await frame.waitForFunction((doc, botao) => document.querySelector('input[name="cdPessoa"]')?.value.replace(/\D/g, '') === doc
      && [...document.querySelectorAll('p-selectbutton button')].some(b => b.textContent.trim() === botao && b.getAttribute('aria-pressed') === 'true')
      && document.querySelector('#confirm-button button')?.disabled === false, { timeout: 10000 }, p.documento, p.botao);
    await frame.click('#confirm-button button');
    let teto = Date.now() + 45000;
    while (!resposta && Date.now() < teto) await dorme(150);
    if (!resposta) throw Error('EMISSAO_SE_SEM_RESPOSTA');
    const emissao = lerEmissaoSe(resposta.http, resposta.corpo, p.documento);
    await gravarEmissao?.({ http: resposta.http, ...emissao });
    if (!emissao.emitida) return { emissao };
    teto = Date.now() + 8000;
    while (!pdfUi && Date.now() < teto) await dorme(150);
    let pdf = pdfUi;
    if (!pdf || pdf.subarray(0, 5).toString() !== '%PDF-') {
      if (!authorization?.startsWith('Bearer ')) throw Error('SESSAO_SE_SEM_TOKEN');
      const r = await baixarSe(urlReportSe(emissao), authorization);
      if (r.http !== 200) throw Error('REPORT_SE_HTTP_' + r.http);
      pdf = r.bytes;
    }
    return { emissao, pdf };
  } finally { page.off('request', onReq);page.off('response', onResp); }
}

let atendimento;
async function atual() {
  if (!atendimento) {
    const { comChromeHonesto } = await import('../navegador-honesto.js');
    const pfx = process.env.RPA_A1_PFX ? await readFile(process.env.RPA_A1_PFX) : null;
    atendimento = criarAtendimentoSe({ base: process.env.RPA_SEFAZ_SE_ATOS_DIR ?? '/estado/sefaz-se-api/atos',
      comChrome: comChromeHonesto, a1: { pfx, senha: process.env.RPA_A1_SENHA }, emitir: process.env.RPA_SEFAZ_SE_EMITIR === 'true' });
  }
  return atendimento;
}
export async function pedirCertidaoSe(c) { return (await atual()).consultar(c); }
export async function recuperarCertidaoSe(c) { return (await atual()).recuperar(c); }
