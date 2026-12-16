import { execFile } from 'node:child_process';
import { createHash } from 'node:crypto';
import { mkdir, open, readFile, rename } from 'node:fs/promises';
import { isAbsolute, join } from 'node:path';
import { setTimeout as dormir } from 'node:timers/promises';
import { ENTRADA_MT, SERVLET_MT, normalizarMt, vigiarMt } from './rede.mjs';

const hash = bytes => createHash('sha256').update(bytes).digest('hex');
const falha = (codigo, etapa) => ({ estado: 'FALHA', codigo, etapa, recuperavel: false });
const FORM_MT = 'form#form';
const EMITIR_NOVA_MT = FORM_MT + ' a[onclick="clickEmitirNova()"]';
const CONTA_MT = 'sefaz-mt-certidao';

function intencaoMt(corpo) {
  if (typeof corpo?.documento !== 'string' || typeof corpo.pedido_id !== 'string'
    || Object.keys(corpo).some(k => !['documento', 'pedido_id', 'responsavel_id'].includes(k))) return null;
  const documento = normalizarMt(corpo.documento);
  const responsavel = String(corpo.responsavel_id ?? '');
  if (!/^(?:\d{11}|[A-Z0-9]{12}\d{2})$/.test(documento)
    || !/^[1-9]\d{0,15}$/.test(responsavel)
    || !/^[a-f0-9]{8}-[a-f0-9]{4}-[45][a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/i.test(corpo.pedido_id)) return null;
  return { documento, tipo: documento.length === 11 ? 'CPF' : 'CNPJ',
    pedido_id: corpo.pedido_id.toLowerCase(), responsavel_id: responsavel };
}

async function sincronizar(dir) {
  const fd = await open(dir, 'r');
  try { await fd.sync(); } finally { await fd.close(); }
}

async function gravar(dir, nome, bytes) {
  const destino = join(dir, nome);
  const temporario = destino + '.tmp';
  const fd = await open(temporario, 'wx', 0o600);
  try { await fd.writeFile(bytes); await fd.sync(); } finally { await fd.close(); }
  await rename(temporario, destino);
  await sincronizar(dir);
}

export function lerTextoPdfMt(pdf) {
  return new Promise((resolve, reject) => {
    const processo = execFile('pdftotext', ['-q', '-layout', '-', '-'], { timeout: 10000, maxBuffer: 256 * 1024 },
      (erro, texto) => erro ? reject(erro) : resolve(texto));
    processo.stdin.on('error', () => {});
    processo.stdin.end(pdf);
  });
}

function dadosDoPdf(texto, plano) {
  const numero = texto.match(/\bCND\s*N[º°o]\.?\s*:?\s*(\d{6,20})\b/i)?.[1];
  const documentos = [...texto.matchAll(/\b(?:CPF\s*\/\s*CNPJ|CNPJ\s*\/\s*CPF|CNPJ|CPF)\s*:\s*([A-Z0-9./-]+)/gi)];
  const confere = documentos.some(m => normalizarMt(m[1]) === plano.documento);
  return confere && numero ? { certidao_numero: numero, documento_origem: plano.documento } : null;
}

async function observarMt(page, tipo) {
  return page.evaluate((seletor, servlet, tipoPessoa, acaoNova) => {
    const texto = (document.title + ' ' + (document.body?.innerText ?? '')).normalize('NFD')
      .replace(/[\u0300-\u036f]/g, '').toLowerCase();
    if (/requisicao bloqueada|request rejected|url was rejected|acesso foi temporariamente bloqueado|sefaz segura/.test(texto)) {
      return { codigo: 'MT_SEFAZ_SEGURA' };
    }
    if (/verificacao de seguranca|validacao do dispositivo|preencha o captcha/.test(texto)
      || document.querySelector('altcha-widget,.cf-turnstile,.g-recaptcha,[data-sitekey],iframe[title*="captcha" i]')) {
      return { codigo: 'MT_CAPTCHA_PRESENTE' };
    }
    const f = document.querySelector(seletor);
    const campo = f?.querySelector('input#numeroDocumento[name=numeroDocumento]');
    const documento = f?.querySelector('input[name=tipoDocumento][value="' + tipoPessoa + '"]');
    const botao = f?.querySelector('input[type=submit][name=botaoSubmit]');
    const emissor = f?.action === servlet && f.getAttribute('method')?.toLowerCase() === 'post';
    const linksNova = document.querySelectorAll(acaoNova);
    return {
      formulario: emissor && f.querySelector('input[name=origem][value="76"]')?.form === f
        && f.querySelector('input[name=numrDoctFinal]')?.form === f
        && campo?.form === f && documento?.form === f && botao?.form === f && !botao.disabled,
      vigente: linksNova.length > 0 || (/no prazo de validade/.test(texto) && /caro contribuinte/.test(texto)),
      emitirNova: emissor && linksNova.length === 1 && typeof window.clickEmitirNova === 'function',
      requerimento: /\brequerimento\b/.test(texto) && Boolean(document.querySelector('meta[http-equiv="refresh" i]')),
    };
  }, FORM_MT, SERVLET_MT, tipo, EMITIR_NOVA_MT);
}

async function executarMt(page, plano, marcarEnvio, mudarEtapa, timeoutMs) {
  const cdp = await page.target().createCDPSession();
  const rede = await vigiarMt(cdp, plano, marcarEnvio);
  page.on('dialog', dialogo => {
    rede.interromper('MT_FORMULARIO_RECUSADO');
    void dialogo.dismiss().catch(() => {});
  });
  let navegacoes = 0;
  page.on('domcontentloaded', () => { navegacoes++; });
  const concluir = r => ({ ...r, posts: rede.posts() });
  try {
    mudarEtapa('ENTRADA');
    try {
      await page.goto(ENTRADA_MT, { waitUntil: 'domcontentloaded', timeout: timeoutMs });
    } catch (e) {
      if (rede.resultado()) return concluir(rede.resultado());
      throw e;
    }
    const inicial = rede.resultado() ?? await observarMt(page, plano.tipo);
    if (inicial.codigo || !inicial.formulario) return concluir({ codigo: inicial.codigo ?? 'MT_FORMULARIO_AUSENTE' });

    mudarEtapa('FORMULARIO');
    const radio = FORM_MT + ' input[name=tipoDocumento][value="' + plano.tipo + '"]';
    const campo = FORM_MT + ' #numeroDocumento';
    const mascara = plano.tipo === 'CNPJ' ? 'AA.AAA.AAA/AAAA-00' : '000.000.000-00';
    await page.click(radio);
    try {
      await page.waitForFunction((seletorRadio, seletorCampo, esperada) => {
        const entrada = document.querySelector(seletorCampo);
        return document.querySelector(seletorRadio)?.checked && entrada?.maxLength === esperada.length
          && window.jQuery?.(entrada).data('mask')?.mask === esperada;
      }, { timeout: Math.min(timeoutMs, 5000) }, radio, campo, mascara);
    } catch (e) {
      if (e?.name !== 'TimeoutError') throw e;
      const tela = rede.resultado() ?? await observarMt(page, plano.tipo).catch(() => null);
      return concluir({ codigo: tela?.codigo ?? 'MT_MASCARA_NAO_PRONTA' });
    }
    // O plugin corrige o cursor com atraso a cada tecla. A máscara aplicada ao valor inteiro
    // preserva a posição de cada caractere sem depender do intervalo entre eventos de teclado.
    await page.$eval(campo, (entrada, documento) => {
      entrada.value = window.jQuery(entrada).masked(documento);
      entrada.dispatchEvent(new Event('input', { bubbles: true }));
      entrada.dispatchEvent(new Event('change', { bubbles: true }));
    }, plano.documento);
    const lido = normalizarMt(await page.$eval(campo, e => e.value));
    if (lido !== plano.documento) {
      return concluir({ codigo: 'MT_DOCUMENTO_DIVERGENTE',
        contagens: { caracteres_esperados: plano.documento.length, caracteres_lidos: lido.length } });
    }
    const pronto = rede.resultado() ?? await observarMt(page, plano.tipo);
    if (pronto.codigo || !pronto.formulario) return concluir({ codigo: pronto.codigo ?? 'MT_FORMULARIO_AUSENTE' });

    mudarEtapa('ENVIO');
    if (!rede.autorizar('76')) return concluir(rede.resultado() ?? { codigo: 'MT_ENVIO_NAO_AUTORIZADO' });
    try {
      await page.click(FORM_MT + ' input[name=botaoSubmit]');
    } catch (e) {
      if (rede.resultado()) return concluir(rede.resultado());
      throw e;
    }
    const envio = rede.resultado();
    if (envio?.codigo && rede.posts() === 0) return concluir(envio);
    mudarEtapa('RESULTADO');
    let confirmarNaNavegacao = null;
    for (const fim = Date.now() + timeoutMs; Date.now() < fim;) {
      const resultado = rede.resultado();
      if (resultado) return concluir(resultado);

      // O clique pode retornar antes de o documento vigente sair da tela.
      if (confirmarNaNavegacao === null || navegacoes > confirmarNaNavegacao) {
        const tela = await observarMt(page, plano.tipo).catch(() => null);
        const capturado = rede.resultado();
        if (capturado) return concluir(capturado);
        if (tela?.codigo) return concluir({ codigo: tela.codigo });
        if (tela?.vigente) {
          if (confirmarNaNavegacao !== null || !tela.emitirNova || !rede.autorizar('62')) {
            return concluir(rede.resultado() ?? { codigo: 'MT_CERTIDAO_VIGENTE' });
          }
          confirmarNaNavegacao = navegacoes;
          try {
            await page.click(EMITIR_NOVA_MT);
          } catch (e) {
            if (rede.resultado()) return concluir(rede.resultado());
            throw e;
          }
        } else if (confirmarNaNavegacao !== null && tela && !tela.requerimento) {
          return concluir({ codigo: 'MT_RESULTADO_INESPERADO' });
        }
      }
      await dormir(250);
    }
    return concluir({ codigo: 'MT_PDF_NAO_CAPTURADO' });
  } finally {
    rede.interromper('MT_NAVEGADOR_ENCERRANDO');
    await page.close().catch(() => {});
  }
}

export function criarAtendimentoMt({ base, emitir = false, comChrome, lerTexto = lerTextoPdfMt,
  registrar = contexto => console.warn(JSON.stringify({ evento: 'SEFAZ_MT_FALHA', ...contexto })),
  timeoutMs = 90000 } = {}) {
  const pasta = plano => join(base, hash('MT:' + plano.pedido_id));
  const erro = (codigo, etapa, contagens) => {
    registrar({ etapa, codigo, ...contagens });
    return falha(codigo, etapa);
  };

  async function recuperar(corpo) {
    const plano = intencaoMt(corpo);
    if (!plano || !isAbsolute(base ?? '')) return erro('MT_INTENCAO_INVALIDA', 'RESERVA');
    const dir = pasta(plano);
    try {
      const reserva = JSON.parse(await readFile(join(dir, 'reserva.json'), 'utf8'));
      if (reserva.pedido_id !== plano.pedido_id || reserva.responsavel_id !== plano.responsavel_id
        || reserva.documento !== plano.documento) return erro('MT_INTENCAO_CONFLITANTE', 'RECUPERACAO');
      const r = JSON.parse(await readFile(join(dir, 'resultado.json'), 'utf8'));
      if (r.estado === 'FALHA') return r;
      const pdf = await readFile(join(dir, 'original.pdf'));
      if (r.estado !== 'SUCESSO' || r.documento_origem !== plano.documento || ![1, 2].includes(r.posts) || hash(pdf) !== r.sha256) {
        return erro('MT_RESULTADO_DIVERGENTE', 'RECUPERACAO');
      }
      return { ...r, pdf_base64: pdf.toString('base64') };
    } catch (e) {
      return erro(e.code === 'ENOENT' ? 'MT_SEM_RESULTADO_GRAVADO' : 'MT_RESERVA_ILEGIVEL', 'RECUPERACAO');
    }
  }

  return { recuperar, async consultar(corpo) {
    const plano = intencaoMt(corpo);
    if (!plano || !isAbsolute(base ?? '')) return erro('MT_INTENCAO_INVALIDA', 'RESERVA');
    const dir = pasta(plano);
    if (!emitir) return recuperar(corpo);
    try {
      await mkdir(base, { recursive: true, mode: 0o700 });
      try { await mkdir(dir, { mode: 0o700 }); }
      catch (e) { if (e.code === 'EEXIST') return recuperar(corpo); throw e; }
      await sincronizar(base);
      await gravar(dir, 'reserva.json', JSON.stringify(plano));
    } catch { return erro('MT_RESERVA_INDISPONIVEL', 'RESERVA'); }

    let etapa = 'NAVEGADOR';
    let resultado;
    let pdf;
    try {
      const r = await comChrome(CONTA_MT, page => executarMt(page, plano,
        origem => gravar(dir, origem === '76' ? 'envio.json' : 'envio-nova.json',
          JSON.stringify({ origem, iniciado_em: new Date().toISOString() })),
        atual => { etapa = atual; }, timeoutMs));
      if (r.codigo) {
        resultado = { ...erro(r.codigo, etapa, r.contagens), posts: r.posts };
      } else {
        etapa = 'CONFERENCIA';
        pdf = r.pdf;
        await gravar(dir, 'original.pdf', pdf);
        const dados = dadosDoPdf(await lerTexto(pdf), plano);
        if (!dados || ![1, 2].includes(r.posts)) resultado = { ...erro('MT_CERTIDAO_NAO_CONFERIDA', etapa), posts: r.posts };
        else {
          resultado = { estado: 'SUCESSO', ...dados, posts: r.posts, formato_original: 'PDF',
            pdf_tipo: 'ORIGINAL', sha256: hash(pdf) };
        }
      }
    } catch {
      resultado = erro('MT_EXECUCAO_INTERROMPIDA', etapa);
    }
    try { await gravar(dir, 'resultado.json', JSON.stringify(resultado)); }
    catch { return erro('MT_RESULTADO_NAO_GRAVADO', 'PERSISTENCIA'); }
    return resultado.estado === 'SUCESSO' ? { ...resultado, pdf_base64: pdf.toString('base64') } : resultado;
  } };
}

let atendimento;
async function atual() {
  if (!atendimento) {
    const { comChromeHonesto } = await import('../navegador-honesto.js');
    atendimento = criarAtendimentoMt({
      base: process.env.RPA_SEFAZ_MT_ATOS_DIR ?? '/estado/sefaz-mt-api/atos',
      emitir: process.env.RPA_SEFAZ_MT_EMITIR === 'true',
      comChrome: (rotulo, executar) => comChromeHonesto(rotulo, executar, [], { preservarAutomacao: true }),
    });
  }
  return atendimento;
}

export async function pedirCertidaoMt(corpo) { return (await atual()).consultar(corpo); }
export async function recuperarCertidaoMt(corpo) { return (await atual()).recuperar(corpo); }
