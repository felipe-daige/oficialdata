/**
 * Certidão judicial da **Justiça Federal da 6ª Região** (Minas Gerais) — o lado PJe, pelo navegador,
 * e a junção com o lado eproc que o Laravel já emitiu.
 *
 * Caminho DIRETO da `certidao_trf6_civel`/`_criminal`, que a revenda (InfoSimples
 * `tribunal/trf6/certidao`) cobrava a R$ 0,24. Gratuita na origem.
 *
 * 🔴 **O TRF6 tem DOIS portais de certidão, e cada um cobre metade do tribunal.** Medido em
 * 2026-09-28 (doc `docs/plataforma/rpa/trf3-trf6-certidao.md`), e declarado no rodapé dos dois PDFs:
 *
 *   sistemas.trf6.jus.br/certidao  → PJe + legados (eJur, JEF Virtual, Juris/Oracle)  ← este robô
 *   certidao.trf6.jus.br           → eproc                                            ← Laravel (HTTP)
 *
 * A revenda só consulta o primeiro (a numeração do PDF dela é a mesma série). No mesmo dia o
 * Mercado Livre saiu NEGATIVA no PJe e caiu em "análise" no eproc: a certidão da revenda dizia
 * "nada consta" com processo correndo.
 *
 * Contrato do PJe (bundle Angular `main-es2015.c00f…js`, API `https://sistemas.trf6.jus.br/pgp-api/api`):
 *
 *   GET  certidao/tipo/s   → [{id, descricao, stWeb}]          (sem captcha)
 *   GET  V2/orgao          → [{nome, sigla, grau, …}]          (sem captcha)
 *   POST certidao          → corpo {spec:{@type, tipo, secoes, requerente}} + header `x-token`
 *                            200 application/pdf  = certidão NEGATIVA
 *                            403 JSON {id, nome…} = "não foi possível emitir a negativa" (consta)
 *                            403 texto "recaptcha V3 falhou" = token recusado
 *
 * 🔴 **A chave do reCAPTCHA v3 NÃO é a que aparece no bundle.** `6Le8WeUU…` no código é outra
 * chave; a que o servidor valida (`6LdAvVAg…`) chega em tempo de execução, no `api.js?render=` que
 * o próprio app carrega. Por isso o robô lê a chave da requisição do app, e não de uma constante.
 */
import { execFileSync } from 'node:child_process';
import { existsSync, mkdirSync, writeFileSync } from 'node:fs';
import { join } from 'node:path';

import { caminhoSeguro } from '../captura.js';
import { comPagina } from '../navegador.js';
import { CODIGO, ESTADO, FalhaRpa } from '../erros.js';
import { falhaComoResposta } from '../em-paralelo.js';
import { log } from '../log.js';

const FRONT = 'https://sistemas.trf6.jus.br/certidao/#/solicitacao';
const API = 'https://sistemas.trf6.jus.br/pgp-api/api';

/** Tipo pedido → `descricao` do catálogo `certidao/tipo/s`. */
export const DESCRICAO_TIPO = { civel: 'Cível', criminal: 'Criminal', eleitoral: 'Para fins eleitorais' };

/** `PFS` (CPF) ou `PJS` (CNPJ) — o `@type` do `spec`. */
export const especie = (documento) => {
  const d = String(documento ?? '').replace(/\D/g, '');
  if (d.length === 11) return 'PFS';
  if (d.length === 14) return 'PJS';
  throw new FalhaRpa(CODIGO.FORMA_INESPERADA, 'TRF6 exige CPF (11) ou CNPJ (14 dígitos).');
};

/** O documento com a máscara que o front manda. */
export const mascarar = (documento) => {
  const d = String(documento ?? '').replace(/\D/g, '');
  return d.length === 11
    ? d.replace(/^(\d{3})(\d{3})(\d{3})(\d{2})$/, '$1.$2.$3-$4')
    : d.replace(/^(\d{2})(\d{3})(\d{3})(\d{4})(\d{2})$/, '$1.$2.$3/$4-$5');
};

/**
 * Lê a resposta do `POST certidao` do PJe.
 *
 * @returns {{situacao: 'negativa'|'consta', pedido_id?: number|null, nome?: string|null}}
 */
export const lerRespostaPje = (http, tipoConteudo, texto) => {
  const ct = String(tipoConteudo ?? '');
  const corpo = String(texto ?? '');

  if (http === 200 && ct.includes('pdf')) return { situacao: 'negativa' };

  if (/recaptcha/i.test(corpo)) {
    throw new FalhaRpa(CODIGO.CAPTCHA_RECUSADO, `TRF6 recusou o token do reCAPTCHA: ${corpo.slice(0, 160)}`, { recuperavel: true });
  }

  let j = null;
  try { j = JSON.parse(corpo); } catch { /* abaixo */ }
  if (http === 403 && j && Number.isInteger(j.id)) {
    return { situacao: 'consta', pedido_id: j.id, nome: j.nome ?? null };
  }

  if (http >= 500) {
    throw new FalhaRpa(CODIGO.FONTE_EM_MANUTENCAO, `TRF6 (PJe) fora do ar: HTTP ${http}`, { recuperavel: true });
  }

  throw new FalhaRpa(CODIGO.FORMA_INESPERADA, `TRF6 (PJe) respondeu HTTP ${http} ${ct}: ${corpo.slice(0, 200)}`, { recuperavel: true });
};

const pdftotext = (arquivo) => {
  try {
    return execFileSync('pdftotext', ['-layout', arquivo, '-'], { encoding: 'utf8', timeout: 20000, maxBuffer: 8 * 1024 * 1024 })
      .replace(/[ \t]+/g, ' ').trim().slice(0, 30000);
  } catch (e) {
    log.info('trf6: pdftotext falhou', { erro: e.message });
    return '';
  }
};

/**
 * Pede ao PJe dentro da página do próprio app, com o token que ele mesmo gera — um `POST certidao`
 * por tipo, todos ao mesmo tempo na MESMA página, cada um com o próprio token (o reCAPTCHA v3 é de
 * uso único). Devolve, por tipo, o que `lerRespostaPje` leu ou a `FalhaRpa` daquele tipo.
 *
 * @returns {Promise<Record<string, {situacao, pedido_id?, nome?, bytes, orgaos}|{falha: FalhaRpa}>>}
 */
const pedirPje = (documento, tipos) => comPagina(async (page) => {
  let chave = null;
  page.on('request', (q) => {
    const m = q.url().match(/recaptcha\/api\.js\?[^#]*render=([\w-]{20,})/);
    if (m && m[1] !== 'explicit') chave = m[1];
  });

  await page.goto(FRONT, { waitUntil: 'domcontentloaded', timeout: 45000 });
  for (let i = 0; i < 60 && !chave; i++) await new Promise((r) => setTimeout(r, 250));
  if (!chave) throw new FalhaRpa(CODIGO.SELETOR_AUSENTE, 'O app do TRF6 não carregou o reCAPTCHA.', { recuperavel: true });
  await page.waitForFunction(() => window.grecaptcha && window.grecaptcha.execute, { timeout: 20000 });

  const r = await page.evaluate(async ({ API, chave, doc, descricoes, arroba, pf }) => {
    await new Promise((ok) => window.grecaptcha.ready(ok));
    const [tipos, secoes] = await Promise.all([
      fetch(`${API}/certidao/tipo/s`).then((x) => x.json()),
      fetch(`${API}/V2/orgao`).then((x) => x.json()),
    ]);
    const orgaos = secoes.map((s) => s.sigla);

    const pedir = async (descricao) => {
      const tipo = tipos.find((t) => t.descricao === descricao);
      if (!tipo) return { semTipo: tipos.map((t) => t.descricao) };
      const token = await window.grecaptcha.execute(chave, { action: 'processarCertidao' });
      const res = await fetch(`${API}/certidao`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', Accept: 'application/json, text/plain, */*', 'x-token': token },
        body: JSON.stringify({ spec: { '@type': arroba, tipo, secoes, requerente: { documento: doc, isPessoaFisica: pf } } }),
      });
      const buf = new Uint8Array(await res.arrayBuffer());
      let bin = '';
      for (let i = 0; i < buf.length; i += 0x8000) bin += String.fromCharCode(...buf.subarray(i, i + 0x8000));
      return { http: res.status, ct: res.headers.get('content-type') ?? '', b64: btoa(bin), orgaos };
    };

    return Promise.all(descricoes.map((d) => pedir(d).catch((e) => ({ erro: String(e?.message ?? e) }))));
  }, { API, chave, doc: mascarar(documento), descricoes: tipos.map((t) => DESCRICAO_TIPO[t]), arroba: especie(documento), pf: especie(documento) === 'PFS' });

  return Object.fromEntries(tipos.map((tipo, i) => {
    const x = r[i];
    try {
      if (x.erro) throw new FalhaRpa(CODIGO.FONTE_EM_MANUTENCAO, `TRF6 (PJe) não respondeu: ${x.erro.slice(0, 160)}`, { recuperavel: true });
      if (x.semTipo) {
        throw new FalhaRpa(CODIGO.FORMA_INESPERADA, `TRF6 não oferece o tipo "${DESCRICAO_TIPO[tipo]}" (tem: ${x.semTipo.join(', ')})`, { recuperavel: true });
      }
      const bytes = Buffer.from(x.b64, 'base64');
      const lido = lerRespostaPje(x.http, x.ct, x.ct.includes('pdf') ? '' : bytes.toString('utf8'));
      return [tipo, { ...lido, bytes: lido.situacao === 'negativa' ? bytes : null, orgaos: x.orgaos }];
    } catch (e) {
      return [tipo, { falha: e }];
    }
  }));
});

/**
 * Grava a folha do PJe, lê as duas e junta num PDF só (PJe primeiro, eproc depois).
 *
 * @returns {object} `{estado, pje:{situacao, pedido_id, texto, orgaos}, eproc:{texto}|null, arquivo}`
 */
const juntar = (documento, tipo, pje, eprocArquivo) => {
  const relativo = join('rpa', 'trf6');
  mkdirSync(caminhoSeguro(join('app', relativo)), { recursive: true });
  const base = `trf6-${tipo}-${documento}-${Date.now()}`;

  const partes = [];
  let textoPje = '';
  if (pje.bytes) {
    const rel = join(relativo, `${base}-pje.pdf`);
    const caminho = caminhoSeguro(join('app', rel));
    writeFileSync(caminho, pje.bytes);
    textoPje = pdftotext(caminho);
    partes.push({ rel, caminho });
  }

  let eproc = null;
  if (eprocArquivo) {
    const caminho = caminhoSeguro(join('app', String(eprocArquivo)));
    if (existsSync(caminho)) {
      eproc = { texto: pdftotext(caminho) };
      partes.push({ rel: String(eprocArquivo), caminho });
    } else {
      log.info('trf6: PDF do eproc não achado no volume', { arquivo: eprocArquivo });
    }
  }

  // Um arquivo só para o cliente: PJe primeiro, eproc depois. Uma parte só = ela mesma.
  let arquivo = partes.length === 1 ? partes[0].rel : null;
  if (partes.length === 2) {
    const rel = join(relativo, `${base}.pdf`);
    try {
      execFileSync('pdfunite', [partes[0].caminho, partes[1].caminho, caminhoSeguro(join('app', rel))], { timeout: 20000 });
      arquivo = rel;
    } catch (e) {
      log.info('trf6: pdfunite falhou, segue só o PJe', { erro: e.message });
      arquivo = partes[0].rel;
    }
  }

  return {
    estado: ESTADO.SUCESSO,
    pje: { situacao: pje.situacao, pedido_id: pje.pedido_id ?? null, texto: textoPje, orgaos: pje.orgaos },
    eproc,
    arquivo,
  };
};

const tipoValido = (tipo) => {
  const t = String(tipo ?? '').toLowerCase();
  if (!DESCRICAO_TIPO[t]) throw new FalhaRpa(CODIGO.FORMA_INESPERADA, `tipo de certidão desconhecido: ${t}`);
  return t;
};

/**
 * Certidão do PJe + junção com o PDF do eproc.
 *
 * @param {object} corpo
 * @param {string} corpo.documento        CPF ou CNPJ
 * @param {string} corpo.tipo             civel | criminal | eleitoral
 * @param {string} [corpo.eproc_arquivo]  PDF do eproc já emitido pelo Laravel, relativo a `storage/app`
 * @returns {Promise<object>} `{estado, pje:{situacao, pedido_id?, texto}, eproc:{texto}|null, arquivo}`
 */
export const pedirCertidao = async (corpo) => {
  const documento = String(corpo.documento ?? '').replace(/\D/g, '');
  especie(documento);
  const tipo = tipoValido(corpo.tipo);

  const t0 = Date.now();
  const pje = (await pedirPje(documento, [tipo]))[tipo];
  if (pje.falha) throw pje.falha;

  return { ...juntar(documento, tipo, pje, corpo.eproc_arquivo), ms: Date.now() - t0 };
};

/**
 * Vários tipos do MESMO documento de uma vez: uma página do PJe, um POST por tipo em paralelo, e
 * a junção de cada um com o PDF do eproc daquele tipo.
 *
 * ⚡ A página do app e o reCAPTCHA (~5 s) eram pagos a cada tipo; aqui, uma vez. Devolve
 * `{estado, resultados: {civel: {...}}}` — cada tipo com o desfecho que `pedirCertidao` daria, ou a
 * falha dele no lugar.
 *
 * @param {object} corpo
 * @param {string} corpo.documento
 * @param {Array<{tipo: string, eproc_arquivo?: string}>} corpo.pedidos
 */
export const pedirCertidoes = async (corpo) => {
  const documento = String(corpo.documento ?? '').replace(/\D/g, '');
  especie(documento);
  const pedidos = (Array.isArray(corpo.pedidos) ? corpo.pedidos : []).map((p) => ({ ...p, tipo: tipoValido(p.tipo) }));
  if (pedidos.length === 0) throw new FalhaRpa(CODIGO.FORMA_INESPERADA, 'pedido em lote ao TRF6 sem tipos');

  const t0 = Date.now();
  const tipos = [...new Set(pedidos.map((p) => p.tipo))];
  const porTipo = await pedirPje(documento, tipos);

  const resultados = {};
  for (const p of pedidos) {
    const pje = porTipo[p.tipo];
    try {
      if (pje.falha) throw pje.falha;
      resultados[p.tipo] = { ...juntar(documento, p.tipo, pje, p.eproc_arquivo), ms: Date.now() - t0 };
    } catch (e) {
      resultados[p.tipo] = falhaComoResposta(e);
    }
  }
  log.info('trf6: certidões em paralelo', { tipos, ms: Date.now() - t0 });

  return { estado: ESTADO.SUCESSO, resultados };
};
