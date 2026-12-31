/**
 * TO: CND estadual pelo portal GeneXus público da SEFAZ-TO (10/12/2026).
 *
 * Provado no CNPJ da casa: Chrome honesto, documento posto no campo por script (digitar mandava os
 * dígitos ao CPF, que é o foco do GeneXus), token do reCAPTCHA v2 pago no 2Captcha
 * (RecaptchaV2TaskProxyless, US$ 0,0155) injetado no `g-recaptcha-response` e no callback do widget,
 * "Confirmar" leva a `hecwbimp` e "Imprimir CND" abre o PDF oficial em `arecrpcnd`. Os bytes saem do
 * protocolo (CDP `Fetch`, fase de resposta): lidos da página, vêm a casca HTML do visualizador de PDF.
 *
 * Reserva por pedido antes de qualquer ato; repetir o pedido devolve o que foi gravado, nunca reemite.
 */
import { mkdir, open, readFile } from 'node:fs/promises';
import { join, dirname, isAbsolute } from 'node:path';
import { createHash } from 'node:crypto';
import { spawn } from 'node:child_process';

export const ENTRADA_TO = 'https://www.sefaz.to.gov.br/cnd/com.cnd.hecwbcnd01';
export const IMPRESSAO_TO = 'https://www.sefaz.to.gov.br/cnd/com.cnd.hecwbimp';
const PDF_TO = 'https://www.sefaz.to.gov.br/cnd/com.cnd.arecrpcnd';
export const SITEKEY_TO = '6LdVbykTAAAAAHKqhQKW5pIB0ipX5PH2A8ewgg_e';
const MESES = ['janeiro', 'fevereiro', 'marco', 'abril', 'maio', 'junho', 'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro'];

const sha = b => createHash('sha256').update(b).digest('hex');
const semAcento = s => String(s ?? '').normalize('NFD').replace(/[̀-ͯ]/g, '');

export function cnpjValidoTo(d) {
  if (typeof d !== 'string' || !/^\d{14}$/.test(d) || /^(\d)\1{13}$/.test(d)) return false;
  const dv = n => { let s = 0, p = n - 7;for (let i = 0; i < n; i++) { s += Number(d[i]) * p--;if (p < 2) p = 9; } const r = s % 11;return r < 2 ? 0 : 11 - r; };
  return dv(12) === Number(d[12]) && dv(13) === Number(d[13]);
}
export function cpfValidoTo(d) {
  if (typeof d !== 'string' || !/^\d{11}$/.test(d) || /^(\d)\1{10}$/.test(d)) return false;
  const dv = n => { let s = 0;for (let i = 0; i < n; i++) s += Number(d[i]) * (n + 1 - i);const r = (s * 10) % 11;return r === 10 ? 0 : r; };
  return dv(9) === Number(d[9]) && dv(10) === Number(d[10]);
}

export function conferirIntencaoTo(c) {
  const doc = String(c?.documento ?? '').replace(/[.\/-]/g, '');
  if (!(cnpjValidoTo(doc) || cpfValidoTo(doc)) || !/^[a-f0-9]{8}-[a-f0-9]{4}-[45][a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/i.test(c?.pedido_id ?? '')
    || !/^[1-9]\d{0,15}$/.test(String(c?.responsavel_id ?? '')) || Object.keys(c).some(k => !['documento', 'pedido_id', 'responsavel_id'].includes(k))) throw Error('INTENCAO_TO_INVALIDA');
  return { documento: doc, campo: doc.length === 14 ? 'vNUM_CNPJ' : 'vNUM_CPF', pedido_id: c.pedido_id.toLowerCase(), responsavel_id: String(c.responsavel_id) };
}

async function gravar(dir, nome, bytes) {
  const f = await open(join(dir, nome), 'wx', 0o600);
  try { await f.writeFile(bytes);await f.sync(); } finally { await f.close(); }
}

/**
 * Lê o texto do PDF oficial: só a negativa do próprio alvo vira SUCESSO. O número da certidão fica entre
 * "Número da Certidão" e "Validador" em qualquer ordem de extração (medido com pdftotext e smalot).
 * A origem grafa "NÁO CONSTA"; a comparação é sem acento.
 */
export function lerCertidaoTo(texto, documento) {
  const t = semAcento(texto).replace(/\s+/g, ' ');
  const bloco = t.match(/Numero da Certidao(.{0,400}?)Validador/i)?.[1] ?? '';
  const numero = bloco.match(/\b(\d{6,10})\b/)?.[1] ?? null;
  const validador = t.match(/\b(\d{24,40})\b/)?.[1] ?? null;
  const pessoa = t.match(/CERTIDAO NEGATIVA DE DEBITO - PESSOA (JURIDICA|FISICA)/i)?.[1]?.toUpperCase() ?? null;
  const doc = t.match(/\d{2}\.\d{3}\.\d{3}\/\d{4}-\d{2}|\d{3}\.\d{3}\.\d{3}-\d{2}/)?.[0]?.replace(/\D/g, '') ?? null;
  const e = t.match(/Data Emissao:\s*[A-Za-z-]+,\s*(\d{1,2}) de ([A-Za-z]+) de (\d{4}) - (\d{2})h (\d{2})m (\d{2})s/i);
  const mes = e ? MESES.indexOf(e[2].toLowerCase()) + 1 : 0;
  const emitida = e && mes ? `${e[1].padStart(2, '0')}/${String(mes).padStart(2, '0')}/${e[3]} ${e[4]}:${e[5]}:${e[6]}` : null;
  const negativa = !!pessoa && /NAO CONSTA DEBITO/i.test(t);
  const positiva = /CERTIDAO POSITIVA/i.test(t);
  const pessoaConfere = pessoa === (documento.length === 14 ? 'JURIDICA' : 'FISICA');
  return { numero, validador, documento: doc, emitida, pessoa,
    situacao: negativa ? 'NEGATIVA' : positiva ? 'POSITIVA' : null, confere: doc === documento && pessoaConfere };
}

/** `pdftotext` do nó, pela entrada padrão: nenhum arquivo temporário com o documento do alvo. */
export function lerTextoPdfTo(bytes, { teto = 30000 } = {}) {
  return new Promise((ok, erro) => {
    const p = spawn('pdftotext', ['-q', '-', '-'], { stdio: ['pipe', 'pipe', 'ignore'] });
    const partes = [];let n = 0;
    const t = setTimeout(() => { p.kill('SIGKILL');erro(Error('PDFTOTEXT_TO_TEMPO')); }, teto);
    p.stdout.on('data', b => { n += b.length;if (n <= 2_000_000) partes.push(b); });
    p.on('error', e => { clearTimeout(t);erro(e); });
    p.on('close', c => { clearTimeout(t);c === 0 ? ok(Buffer.concat(partes).toString('utf8')) : erro(Error('PDFTOTEXT_TO_' + c)); });
    p.stdin.on('error', () => {});p.stdin.end(bytes);
  });
}

const statusHttp = n => Number.isInteger(n) && n >= 100 && n <= 599 ? n : null;
const rotaPdf = url => url.split(/[?#]/, 1)[0] === PDF_TO;
// Conservar o primeiro desvio HTTP mesmo se um redirecionamento terminar em HTML 200.
const guardarStatus = (anterior, atual) => anterior && anterior !== 200 ? anterior : statusHttp(atual) ?? anterior;

// O botão dispara um POST em hecwbimp. Só depois vem a resposta do relatório em arecrpcnd.
// A sonda de 10/12 viu o PDF na página original. Observar a aba filha sem repetir o download.
async function imprimirTo(page, cdp, dados, tetoPdfMs) {
  let pdf = null;
  const abas = new Set();
  const observarResposta = r => {
    const url = r.url();
    if (url.split('?')[0] === IMPRESSAO_TO && r.request().method() === 'POST') {
      dados.http_impressao = guardarStatus(dados.http_impressao, r.status());
    } else if (rotaPdf(url)) {
      // A sessão do Puppeteer pode ver uma resposta que a sessão de Fetch não pausou.
      dados.http_pdf = guardarStatus(dados.http_pdf, r.status());
    }
  };
  const observarRespostaAba = r => {
    if (!rotaPdf(r.url())) return;
    dados.pdf_na_aba = true;
    dados.http_pdf_aba = guardarStatus(dados.http_pdf_aba, r.status());
  };
  const observarAba = aba => {
    dados.nova_aba = true;
    // O primeiro response pode preceder o evento popup. Nesse caso só sabemos o destino.
    if (rotaPdf(aba.url())) dados.pdf_na_aba = true;
    abas.add(aba);
    aba.on('response', observarRespostaAba);
  };
  const lerResposta = async ev => {
    const { requestId } = ev;
    try {
      const status = statusHttp(ev.responseStatusCode);
      dados.fetch_pdf = true;
      if (ev.responseErrorReason) dados.falha_rede = true;
      dados.http_pdf = guardarStatus(dados.http_pdf, status);
      if (status === 200 && !pdf) {
        const c = await cdp.send('Fetch.getResponseBody', { requestId });
        pdf = Buffer.from(c.body, c.base64Encoded ? 'base64' : 'utf8');
      }
    } catch { dados.falha_leitura = true; }
    finally { await cdp.send('Fetch.continueRequest', { requestId }).catch(() => {}); }
  };
  page.on('response', observarResposta);
  page.on('popup', observarAba);
  cdp.on('Fetch.requestPaused', lerResposta);
  try {
    await cdp.send('Fetch.enable', { patterns: [{ urlPattern: '*com.cnd.arecrpcnd*', requestStage: 'Response' }] });
    dados.clicou = await page.evaluate(() => {
      const b = [...document.querySelectorAll('input[type=button],input[type=submit],button')].find(x => /Imprimir CND/i.test(x.value || x.innerText || ''));
      b?.click();return !!b;
    }) === true;
    for (const fim = Date.now() + tetoPdfMs; dados.clicou && !pdf && Date.now() < fim;) await new Promise(r => setTimeout(r, 500));
    dados.bytes = pdf?.length ?? 0;
    return pdf;
  } finally {
    await cdp.send('Fetch.disable').catch(() => {});
    cdp.off('Fetch.requestPaused', lerResposta);
    page.off('response', observarResposta);
    page.off('popup', observarAba);
    for (const aba of abas) aba.off('response', observarRespostaAba);
  }
}

export function criarAtendimentoTo({ base, emitir = false, autorizacao, token, comChrome, lerTexto = lerTextoPdfTo,
  registrar = evento => console.warn(JSON.stringify(evento)), tetoNavegacaoMs = 45000, tetoPdfMs = 30000 } = {}) {
  const falha = (etapa, codigo, dados = {}) => {
    registrar({ evento: 'SEFAZ_TO_FALHA', etapa, codigo, ...dados });
    return { estado: 'FALHA', codigo, recuperavel: false };
  };
  const pasta = id => join(base, sha('TO:' + id));
  async function lerResultado(dir) {
    const meta = JSON.parse(await readFile(join(dir, 'resultado.json'), 'utf8'));
    const pdf = await readFile(join(dir, 'original.pdf'));
    if (sha(pdf) !== meta.sha256) throw Error('RESULTADO_TO_DIVERGENTE');
    return { ...meta, pdf_base64: pdf.toString('base64') };
  }
  const recuperar = async corpo => {
    let p;try { p = conferirIntencaoTo(corpo); } catch { return falha('RECUPERACAO', 'INTENCAO_TO_INVALIDA'); }
    try { return { ...await lerResultado(pasta(p.pedido_id)), emissao_nova: false, recuperacao: 'RESULTADO_GRAVADO' }; }
    catch { return falha('RECUPERACAO', 'TO_SEM_RESULTADO_GRAVADO'); }
  };
  return { recuperar, async consultar(corpo) {
    let p;try { p = conferirIntencaoTo(corpo); } catch { return falha('RESERVA', 'INTENCAO_TO_INVALIDA'); }
    if (!isAbsolute(base ?? '')) return falha('RESERVA', 'BASE_TO_INVALIDA');
    const dir = pasta(p.pedido_id);
    // Pedido já reservado: só recupera; nunca abre outro navegador nem outro envio.
    try { await readFile(join(dir, 'reserva.json'));return recuperar(corpo); } catch (e) { if (e.code !== 'ENOENT') return falha('RESERVA', 'RESERVA_TO_ILEGIVEL'); }
    let aut;
    try { aut = typeof autorizacao === 'function' ? await autorizacao(p) : autorizacao; } catch { return falha('AUTORIZACAO', 'TO_AUTORIZACAO_INDISPONIVEL_SEM_ATO'); }
    if (!emitir || !aut || aut.pedido_id !== p.pedido_id || aut.documento !== p.documento || typeof token !== 'function') return falha('AUTORIZACAO', 'TO_SEM_AUTORIZACAO_OU_TOKEN');
    try {
      await mkdir(base, { recursive: true, mode: 0o700 });
      try { await mkdir(dir, { mode: 0o700 }); } catch { return falha('RESERVA', 'INTENCAO_TO_CONFLITANTE'); }
      await gravar(dir, 'reserva.json', JSON.stringify({ ...p, uf: 'TO', reservado_em: new Date().toISOString() }));
    } catch (erro) {
      falha('RESERVA', 'ATENDIMENTO_INTERROMPIDO');
      throw erro;
    }
    let etapa = 'NAVEGADOR', impressao;
    try {
      return await comChrome('sefaz-to-certidao', async page => {
        page.on('dialog', d => d.dismiss().catch(() => {}));
        // Sessão CDP aberta ANTES de navegar, como em AM, AL, SC e CE. Aberta depois do POST do "Confirmar"
        // ela falhou em produção (14/12/2026, `Target.attachToTarget: Session with given id not found`),
        // com a certidão já emitida na origem e o PDF perdido. A sessão aberta antes sobrevive à navegação.
        const cdp = await page.target().createCDPSession();
        etapa = 'FORMULARIO';
        await page.goto(ENTRADA_TO, { waitUntil: 'networkidle2', timeout: tetoNavegacaoMs });
        const sitekey = await page.evaluate(() => {
          try { return JSON.parse(document.querySelector('[name="GXState"]')?.value || '{}').GPXRECAPTCHA1_Sitekey ?? null; } catch { return null; }
        });
        if (sitekey !== SITEKEY_TO) return { ...falha(etapa, 'TO_FORMULARIO_DIVERGENTE_SEM_ENVIO'), sitekey_lida: !!sitekey };
        // Digitar mandava os dígitos ao CPF (foco do GeneXus): o valor vai direto no campo, com os eventos do GX.
        const campos = await page.evaluate((campo, doc) => {
          const ids = ['vNUM_CPF', 'vNUM_CNPJ', 'vNUM_INSC'];
          for (const id of ids) {
            const e = document.getElementById(id);if (!e) return null;
            e.focus();e.value = id === campo ? doc : '';
            for (const t of ['input', 'change', 'blur']) e.dispatchEvent(new Event(t, { bubbles: true }));
          }
          return Object.fromEntries(ids.map(id => [id, document.getElementById(id).value]));
        }, p.campo, p.documento);
        if (!campos || campos[p.campo].replace(/\D/g, '') !== p.documento
          || Object.entries(campos).some(([k, v]) => k !== p.campo && v.replace(/\D/g, '').replace(/^0+$/, ''))) return falha(etapa, 'DOCUMENTO_TO_DIVERGENTE');
        etapa = 'TOKEN';
        const solucao = await token({ url: ENTRADA_TO, sitekey });
        await gravar(dir, 'captcha.json', JSON.stringify({ estado: solucao?.estado ?? null, custo_usd: solucao?.custo_usd ?? null, token: !!solucao?.token }));
        if (typeof solucao?.token !== 'string' || solucao.token.length < 20) return falha(etapa, 'TO_TOKEN_SEM_SOLUCAO_SEM_ENVIO');
        const injetado = await page.evaluate(t => {
          const areas = document.querySelectorAll('textarea[name="g-recaptcha-response"]');
          for (const el of areas) { el.value = t;el.innerHTML = t; }
          const achar = (o, d = 0) => { if (!o || d > 5) return null; for (const k of Object.keys(o)) { const v = o[k]; if (v && typeof v === 'object') { if (typeof v.callback === 'function') return v.callback; const x = achar(v, d + 1); if (x) return x; } } return null; };
          const cb = achar(window.___grecaptcha_cfg?.clients?.[0]);if (cb) cb(t);
          return areas.length > 0 && !!cb;
        }, solucao.token);
        if (!injetado) return falha(etapa, 'TO_TOKEN_NAO_INJETADO_SEM_ENVIO');
        etapa = 'CONFIRMAR';
        // Marcador antes do único "Confirmar": daqui em diante o pedido nunca é reenviado.
        await gravar(dir, 'envio.json', JSON.stringify({ ...p, iniciado_em: new Date().toISOString() }));
        await page.click('#BUTTON3');
        const chegou = await page.waitForFunction(u => location.href.split('?')[0] === u, { timeout: tetoNavegacaoMs }, IMPRESSAO_TO).then(() => true).catch(() => false);
        if (!chegou) {
          await gravar(dir, 'recusa.json', JSON.stringify({ etapa }));
          return falha(etapa, 'TO_CONFIRMAR_SEM_CERTIDAO_SEM_REENVIO');
        }
        etapa = 'IMPRIMIR';
        impressao = { clicou: false, bytes: 0, http_impressao: null, http_pdf: null, fetch_pdf: false,
          nova_aba: false, pdf_na_aba: false, http_pdf_aba: null, falha_rede: false, falha_leitura: false };
        const pdf = await imprimirTo(page, cdp, impressao, tetoPdfMs);
        if (!pdf || pdf.subarray(0, 5).toString() !== '%PDF-' || pdf.length > 5 * 1024 * 1024) {
          await gravar(dir, 'recusa.json', JSON.stringify({ etapa, ...impressao }));
          return falha(etapa, 'TO_PDF_NAO_CAPTURADO_SEM_REENVIO', impressao);
        }
        etapa = 'CONFERENCIA';
        await gravar(dir, 'original.pdf', pdf);
        const r = lerCertidaoTo(await lerTexto(pdf), p.documento);
        if (!r.confere || r.situacao !== 'NEGATIVA' || !r.numero || !r.emitida) {
          await gravar(dir, 'recusa.json', JSON.stringify({ etapa: 'CONFERENCIA', situacao: r.situacao, confere: r.confere, numero: !!r.numero, emitida: !!r.emitida }));
          return { ...falha(etapa, 'TO_CERTIDAO_NAO_CONFERIDA_SEM_REENVIO'), situacao: r.situacao };
        }
        await gravar(dir, 'resultado.json', JSON.stringify({ estado: 'SUCESSO', situacao: r.situacao, certidao_numero: r.numero,
          validador: r.validador, documento_origem: r.documento, emitida_em_origem: r.emitida, pessoa: r.pessoa, finalidade: 'CADASTRO',
          sha256: sha(pdf), formato_original: 'PDF', pdf_tipo: 'ORIGINAL', custo_usd: solucao.custo_usd ?? null, concluido_em: new Date().toISOString() }));
        return { ...await lerResultado(dir), emissao_nova: true, recuperacao: null };
      });
    } catch {
      const codigo = 'TO_ATO_INDETERMINADO_CONFERIR_RESERVA';
      const dados = etapa === 'IMPRIMIR' ? impressao : {};
      await gravar(dir, `falha-${Date.now()}.json`, JSON.stringify({ etapa, codigo, ...dados })).catch(() => {});
      return falha(etapa, codigo, dados);
    }
  } };
}

/** Uma emissão e um token por pedido enquanto o livro do mês couber no teto (reserva gravada antes do gasto). */
export function criarAutorizacaoAutonomaTo({ livro, tetoUsd = 3, reservaUsd = 0.02, agora = () => Date.now(), ler = readFile, anexar }) {
  return async p => {
    const mes = new Date(agora() - 3 * 3600000).toISOString().slice(0, 7);
    const linhas = (await ler(livro, 'utf8').catch(() => '')).split('\n').filter(Boolean).map(l => { try { return JSON.parse(l); } catch { return {}; } });
    const gasto = linhas.filter(l => l.mes === mes).reduce((t, l) => t + (Number(l.reserva_usd) || 0), 0);
    if (gasto + reservaUsd > tetoUsd + 1e-9) return null;
    await anexar(livro, JSON.stringify({ mes, ts: new Date(agora()).toISOString(), pedido_id: p.pedido_id, reserva_usd: reservaUsd }) + '\n');
    return { pedido_id: p.pedido_id, documento: p.documento, max_envios: 1, token_pago: true };
  };
}

/** Token pago do reCAPTCHA v2 (2Captcha RecaptchaV2TaskProxyless); consulta ilegível no meio da espera não perde a tarefa. */
export function criarTokenTo({ chave, fetchImpl = fetch, dormir = ms => new Promise(r => setTimeout(r, ms)), agora = Date.now }) {
  if (typeof chave !== 'string' || chave.length < 16) throw Error('TOKEN_TO_SEM_CHAVE');
  const api = async (rota, dados) => (await fetchImpl('https://api.2captcha.com/' + rota, { method: 'POST', redirect: 'error',
    headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ clientKey: chave, ...dados }), signal: AbortSignal.timeout(20000) })).json();
  return async ({ url, sitekey }) => {
    const criada = await api('createTask', { task: { type: 'RecaptchaV2TaskProxyless', websiteURL: url, websiteKey: sitekey } }).catch(() => ({}));
    if (!criada.taskId || criada.errorId) return { estado: 'TOKEN_TO_RECUSADO', token: null, custo_usd: null };
    let r;
    for (const fim = agora() + 180000; agora() < fim;) {
      await dormir(5000);
      try { r = await api('getTaskResult', { taskId: criada.taskId }); } catch { r = undefined;continue; }
      if (r?.errorId || r?.status === 'ready') break;
    }
    const custo = typeof r?.cost === 'string' && /^\d+(?:\.\d+)?$/.test(r.cost) ? r.cost : null;
    const t = r?.status === 'ready' && typeof r.solution?.gRecaptchaResponse === 'string' ? r.solution.gRecaptchaResponse : null;
    return { estado: t ? 'TOKEN_PRONTO' : 'TOKEN_TO_SEM_SOLUCAO', token: t, custo_usd: custo };
  };
}

let atendimento;
async function atual() {
  if (!atendimento) {
    const { comChromeHonesto } = await import('../navegador-honesto.js');
    const base = process.env.RPA_SEFAZ_TO_ATOS_DIR ?? '/estado/sefaz-to-api/atos';
    const chave = process.env.RPA_SEFAZ_TO_CAPTCHA_CHAVE;
    const autonomo = process.env.RPA_SEFAZ_TO_AUTONOMO === '1' && typeof chave === 'string' && chave.length >= 16;
    let autorizacao = null, token = null;
    if (autonomo) {
      const { appendFile } = await import('node:fs/promises');
      await mkdir(dirname(base), { recursive: true, mode: 0o700 });
      autorizacao = criarAutorizacaoAutonomaTo({ livro: join(dirname(base), 'autonomo-livro.jsonl'),
        tetoUsd: Number(process.env.RPA_SEFAZ_TO_TETO_USD_MES) || 3, anexar: appendFile });
      token = criarTokenTo({ chave });
    }
    atendimento = criarAtendimentoTo({ base, emitir: process.env.RPA_SEFAZ_TO_EMITIR === 'true', autorizacao, token, comChrome: comChromeHonesto });
  }
  return atendimento;
}
export async function pedirCertidaoTo(c) { return (await atual()).consultar(c); }
export async function recuperarCertidaoTo(c) { return (await atual()).recuperar(c); }
