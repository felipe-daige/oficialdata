/**
 * Certidão Negativa do **Ministério Público Federal** (Sala de Atendimento ao Cidadão) — PF e PJ,
 * sem login.
 *
 * Caminho DIRETO da `certidao_mpf`, que até aqui saía pela revenda (InfoSimples
 * `mpf/certidao-negativa`, R$ 0,25 médio no ledger). A certidão é gratuita na origem.
 *
 * Contrato medido em 2026-09-28 no bundle `certidao/certidao.controller.js` (AngularJS), sem sessão:
 *
 *   GET {REST}/consultar?tipoPessoa=F|J&documento=…            → nome na Receita (SEM captcha)
 *   GET {REST}/emitir?tipoPessoa=F|J&documento=…&recaptcha=…   → {data: <selo>}  (token Turnstile)
 *   GET {REST}/download/{selo}                                  → o PDF (SEM captcha nem sessão)
 *
 * 🔴 **O único degrau que exige navegador é o token do Cloudflare Turnstile** (sitekey
 * `0x4AAAAAACMhejJkLsBWVaMb`, modo interativo: checkbox "Confirme que é humano"). O servidor valida
 * o token de verdade — token falso volta "Captcha incorreto!". Medido: o Chrome da casa, com clique
 * de MOUSE no checkbox, recebe o token em ~1 s, sem desafio de imagem.
 *
 * 🔴 **O Chrome é o HONESTO** (`navegador-honesto.js`), não o compartilhado: com stealth + perfil
 * vestido o widget ficou em "Verificando..." em 3 de 3, e sem `AutomationControlled` desligado
 * idem. Ver o docblock de lá.
 *
 * O robô chama `emitir` de DENTRO da página (mesmo IP e mesma origem do token), baixa o PDF pelo
 * selo, grava no volume e devolve o texto do `pdftotext`. Quem decide o veredito é o Laravel
 * (`CertidaoMpfDocumento`) — a imagem de produção não tem `pdftotext`, e o parser PHP da casa não
 * separa os streams deste PDF (JPEG sem terminador limpo engole o de texto).
 */
import { execFileSync } from 'node:child_process';
import { mkdirSync, writeFileSync } from 'node:fs';
import { join } from 'node:path';

import { caminhoSeguro } from '../captura.js';
import { comChromeHonesto } from '../navegador-honesto.js';
import { CODIGO, ESTADO, FalhaRpa } from '../erros.js';
import { log } from '../log.js';

const FRONT = 'https://aplicativos.mpf.mp.br/ouvidoria/app/cidadao/certidao';
const ORIGEM = 'https://aplicativos.mpf.mp.br';
const REST = '/ouvidoria/rest/v1/publico/certidao';

/** Teto de espera do token depois do clique. Medido ~1 s; o resto é folga para rede lenta. */
const ESPERA_TOKEN_MS = 20000;

const dormir = (ms) => new Promise((r) => setTimeout(r, ms));

/** `F` (CPF) ou `J` (CNPJ) pelo tamanho do documento, ou falha. */
export const tipoPessoa = (documento) => {
  const d = String(documento ?? '').replace(/\D/g, '');
  if (d.length === 11) return 'F';
  if (d.length === 14) return 'J';
  throw new FalhaRpa(CODIGO.FORMA_INESPERADA, 'MPF exige CPF (11) ou CNPJ (14 dígitos).');
};

/**
 * Lê a resposta do `emitir`. O envelope do MPF é `{success, messages, error:{message}, data}`.
 *
 * - `success` com `data` → selo (32 hex, é também o código do download)
 * - "Captcha …" → o token foi recusado: recuperável, o próximo token costuma passar
 * - "CPF inválido!" / "Parametros inválidos." (DV errado) / "CPF/CNPJ inexistente/inválido" (DV
 *   certo, fora da Receita) — os três medidos → a ORIGEM
 *   recusou o documento (desfecho, não defeito)
 * - 5xx → origem fora
 */
export const lerEmissao = (http, corpo) => {
  let j = null;
  try { j = JSON.parse(String(corpo ?? '')); } catch { /* abaixo */ }

  const selo = j?.success === true ? String(j.data ?? '') : '';
  if (/^[0-9a-f]{32}$/i.test(selo)) {
    return { estado: ESTADO.SUCESSO, selo: selo.toLowerCase(), mensagem: j.messages?.[0] ?? null };
  }

  const msg = String(j?.error?.message ?? '').trim();
  if (/captcha/i.test(msg)) {
    throw new FalhaRpa(CODIGO.CAPTCHA_RECUSADO, `MPF recusou o token do captcha: ${msg}`, { recuperavel: true });
  }
  if (/(CPF|CNPJ)\s+inv[aá]lido|inexistente|Par[aâ]metros\s+inv[aá]lidos/i.test(msg)) {
    return { estado: ESTADO.SUCESSO, selo: null, documento_recusado: true, mensagem: msg };
  }
  if (http >= 500 || j === null) {
    throw new FalhaRpa(CODIGO.FONTE_EM_MANUTENCAO, `MPF não emitiu (HTTP ${http}): ${msg || String(corpo ?? '').slice(0, 160)}`, { recuperavel: true });
  }

  throw new FalhaRpa(CODIGO.FORMA_INESPERADA, `MPF respondeu sem selo (HTTP ${http}): ${msg || String(corpo ?? '').slice(0, 160)}`, { recuperavel: true });
};

/** Clique de MOUSE no centro de um elemento — `element.click()` sintético não conta como gente. */
const clicar = async (page, el, { dx = null, dy = null } = {}) => {
  const b = await el.boundingBox();
  if (!b) throw new FalhaRpa(CODIGO.SELETOR_AUSENTE, 'elemento sem caixa na tela', { recuperavel: true });
  const x = b.x + (dx ?? b.width / 2) + Math.random() * 3;
  const y = b.y + (dy ?? b.height / 2) + Math.random() * 3;
  await page.mouse.move(x - 90, y - 40, { steps: 8 });
  await page.mouse.move(x, y, { steps: 12 });
  await page.mouse.click(x, y, { delay: 70 + Math.random() * 40 });
};

const lerToken = (page) => page.evaluate(() =>
  [...document.querySelectorAll('input[name="cf-turnstile-response"]')]
    .map((e) => e.value)
    .find((v) => v && v.length > 20) ?? null);

/**
 * Emite a certidão e devolve o selo.
 *
 * @param {object} corpo
 * @param {string} corpo.documento  CPF ou CNPJ, com ou sem máscara
 */
export const pedirCertidao = async (corpo) => {
  const documento = String(corpo.documento ?? '').replace(/\D/g, '');
  const tipo = tipoPessoa(documento);

  return comChromeHonesto('mpf', async (page) => {
    const t0 = Date.now();
    await page.goto(FRONT, { waitUntil: 'domcontentloaded', timeout: 45000 });

    const botao = await page.waitForSelector('#botaoEmitir', { visible: true, timeout: 20000 })
      .catch(() => null);
    if (!botao) {
      throw new FalhaRpa(CODIGO.SELETOR_AUSENTE, 'A tela da certidão do MPF não montou o botão Emitir.', { recuperavel: true });
    }
    await clicar(page, botao);

    const widget = await page.waitForSelector('[turnstile-captcha]', { visible: true, timeout: 20000 })
      .catch(() => null);
    if (!widget) {
      throw new FalhaRpa(CODIGO.SELETOR_AUSENTE, 'O captcha do MPF não apareceu.', { recuperavel: true });
    }
    // O iframe do Turnstile vive num shadow root FECHADO — o DOM da página não o enxerga, mas a
    // lista de frames do CDP sim. Clicar antes de ele montar é clique perdido.
    const frameNoAr = () => page.frames().some((f) => f.url().includes('challenges.cloudflare.com'));
    for (let i = 0; i < 30 && !frameNoAr(); i++) await dormir(500);

    // O checkbox fica ~20 px da borda esquerda, no meio da faixa de 65 px. Até 3 cliques: o
    // primeiro às vezes chega antes de o widget aceitar interação.
    let token = await lerToken(page);
    const limite = Date.now() + ESPERA_TOKEN_MS;
    for (let clique = 0; !token && clique < 3 && Date.now() < limite; clique++) {
      await dormir(2500 + Math.random() * 1500);
      token = await lerToken(page);
      if (token) break;
      await clicar(page, widget, { dx: 21, dy: 32 });
      const ate = Math.min(limite, Date.now() + 6000);
      while (!token && Date.now() < ate) {
        await dormir(400);
        token = await lerToken(page);
      }
    }
    if (!token) {
      if (process.env.RPA_MPF_PRINT) await page.screenshot({ path: process.env.RPA_MPF_PRINT }).catch(() => {});
      // DESAFIO_ANTIBOT e não CAPTCHA_VISIVEL: este captcha é da borda e ninguém o resolve à mão —
      // aquele código manda parar e esperar humano; este deixa o motor tentar de novo mais tarde.
      throw new FalhaRpa(CODIGO.DESAFIO_ANTIBOT, 'O Turnstile do MPF não liberou o token.', {
        recuperavel: true,
        contexto: { frame_turnstile: frameNoAr() },
      });
    }

    const r = await page.evaluate(async (rest, tipoP, doc, tk) => {
      const q = new URLSearchParams({ tipoPessoa: tipoP, documento: doc, recaptcha: tk });
      const res = await fetch(`${rest}/emitir?${q}`, { credentials: 'include' });
      return { http: res.status, corpo: (await res.text()).slice(0, 4000) };
    }, REST, tipo, documento, token);

    const emissao = lerEmissao(r.http, r.corpo);
    if (!emissao.selo) return { ...emissao, tipo_pessoa: tipo, ms: Date.now() - t0 };

    const { arquivo, texto } = await baixarPdf(emissao.selo, documento);
    return { ...emissao, tipo_pessoa: tipo, arquivo, texto, ms: Date.now() - t0 };
  });
};

const pdftotext = (arquivo) => {
  try {
    return execFileSync('pdftotext', ['-layout', arquivo, '-'], { encoding: 'utf8', timeout: 20000, maxBuffer: 8 * 1024 * 1024 });
  } catch (e) {
    log.info('mpf: pdftotext falhou', { erro: e.message });
    return '';
  }
};

/**
 * Baixa o PDF pelo selo e grava no volume. O download é anônimo (medido: `curl` sem cookie nem
 * token devolve o PDF; selo inexistente devolve 400 "Selo inválido"), então sai do Node, sem aba.
 * Duas tentativas: a certidão já foi emitida e não custa nada pedir o arquivo de novo.
 */
const baixarPdf = async (selo, documento) => {
  let bytes = null;
  for (let i = 0; i < 2 && bytes === null; i++) {
    try {
      const res = await fetch(`${ORIGEM}${REST}/download/${selo}`, { signal: AbortSignal.timeout(30000) });
      const b = Buffer.from(await res.arrayBuffer());
      if (res.ok && b.subarray(0, 4).toString('latin1') === '%PDF') bytes = b;
    } catch (e) {
      log.info('mpf: download do PDF falhou', { tentativa: i + 1, erro: e.message });
    }
    if (bytes === null) await dormir(1500);
  }
  if (bytes === null) {
    throw new FalhaRpa(CODIGO.FONTE_EM_MANUTENCAO, `O MPF emitiu (selo ${selo}) mas não entregou o PDF.`, { recuperavel: true });
  }

  const relativo = join('rpa', 'mpf');
  mkdirSync(caminhoSeguro(join('app', relativo)), { recursive: true });
  const nome = `mpf-${documento}-${Date.now()}.pdf`;
  const absoluto = caminhoSeguro(join('app', relativo, nome));
  writeFileSync(absoluto, bytes);

  return {
    arquivo: join(relativo, nome),
    texto: pdftotext(absoluto).replace(/[ \t]+/g, ' ').trim().slice(0, 30000),
  };
};
