/**
 * CEAT do TRT11 (AM/RR) — `certtrab.trt11.jus.br/ceat` (PrimeFaces), físico (APT) + PJe.
 *
 * Medido em 2026-09-29 pelo residencial E pelo ISP (o IPv4 do datacenter leva `403` do CloudFront):
 *   cada navegação passa pelo desafio JS da AWS (`202`, o Chrome resolve sozinho; às vezes vira
 *   captcha visual → {@see passarAws}). `index.xhtml` → link da CEAT → "Emitir" → `emiteCertidao.xhtml`:
 *   rádio `tipoBusca` (AJAX) → `idCpf`/`idCNPJ` + blur (AJAX monta o reCAPTCHA v2, sitekey abaixo)
 *   → "Confirmar" → texto do resultado → "Baixar" (`idBaixar`, POST comum que devolve o PDF como
 *   anexo).
 */
import { CODIGO, FalhaRpa } from '../erros.js';
import { comChromeHonesto } from '../navegador-honesto.js';
import {
  comPonte, clicar, depurar, digitarComMascara, dormir, exigirProxy, guardarPdf, passarAws, pastaDeDownload,
  passarAwsDoCorpo, resolverRecaptchaV2,
} from './comum.js';

const INICIO = 'https://certtrab.trt11.jus.br/ceat/';
const SITEKEY = '6LewexUTAAAAAN9UITeiyvGLBUBx3OeHRENSQEbr';

/**
 * Espera `seletor` na página atual; se não vier (o desafio da AWS às vezes fica no meio do caminho,
 * com a página em branco), recarrega, passa a AWS de novo e espera outra vez. Devolve os vouchers.
 */
const garantir = async (page, proxy, seletor, url = null, limite = Infinity) => {
  let vouchers = 0;
  for (let i = 0; i < 3; i++) {
    const el = await page.waitForSelector(seletor, { visible: true, timeout: 20000 }).catch(() => null);
    if (el) return vouchers;
    if (url) await page.goto(url, { waitUntil: 'domcontentloaded', timeout: 60000 }).catch(() => {});
    else await page.reload({ waitUntil: 'domcontentloaded', timeout: 60000 }).catch(() => {});
    await dormir(1500);
    vouchers += await passarAws(page, proxy, { rotulo: 'TRT11', limite });
  }
  await depurar(page, 'trt11-sem-seletor');
  throw new FalhaRpa(CODIGO.SELETOR_AUSENTE, `O TRT11 não mostrou ${seletor}.`, { recuperavel: true });
};

/** Clica, espera a navegação e passa a AWS de novo, se ela aparecer. */
const clicarENavegar = async (page, proxy, alvo, limite = Infinity) => {
  await Promise.all([
    page.waitForNavigation({ waitUntil: 'domcontentloaded', timeout: 90000 }).catch(() => null),
    clicar(page, alvo),
  ]);
  await dormir(1500);
  return passarAws(page, proxy, { rotulo: 'TRT11', limite });
};

const resultado = (page) => page.evaluate(() => {
  if (document.querySelector('[id$="idBaixar"]')) return { fim: true };
  const erro = (document.querySelector('.ui-messages-error, .ui-growl-message')?.innerText ?? '').trim();
  if (erro) return { fim: true };
  // "Aguarde ... n%": o indicador `#ajax_start` fica visível enquanto a origem pesquisa. O rótulo
  // do percentual é `display:none` (o `innerText` não o vê) — ler `textContent` e o `aria-valuenow`.
  const inicio = document.getElementById('ajax_start');
  const ativo = inicio !== null && getComputedStyle(inicio).display !== 'none';
  const barra = document.querySelector('[role="progressbar"]');
  const pct = `${barra?.getAttribute('aria-valuenow') ?? ''}|${document.querySelector('.ui-progressbar-label')?.textContent ?? ''}`;
  return { fim: false, pct: ativo ? pct : null, ativo };
}).catch(() => ({ fim: false, pct: null, ativo: false }));

const esperarResultado = async (page, morreu = () => false, { parada = 90000, teto = 330000 } = {}) => {
  const limite = Date.now() + teto;
  let ultimo = null;
  let mudou = Date.now();
  while (Date.now() < limite) {
    const r = await resultado(page);
    if (r.fim) return true;
    if (morreu()) return false; // `504` da borda: a barra seguiria em 10% para sempre
    // Pesquisa em curso (indicador visível) conta como movimento; parado = sem indicador nem mudança.
    if (r.ativo || r.pct !== ultimo) { ultimo = r.pct; mudou = Date.now(); }
    if (Date.now() - mudou > parada) return false;
    await dormir(1500);
  }
  return false;
};

/**
 * 🔴 Medido em 2026-09-29: TODA emissão nova estoura o limite de 60 s da borda (`504` no
 * "Confirmar") — até CNPJ sem processo nenhum. A origem termina a pesquisa DEPOIS e guarda a
 * certidão: o pedido seguinte do mesmo documento devolve a emitida (reuso da certidão vigente, que
 * o TRT11 já fazia com as de setembro). Por isso: `504` → esperar → pedir de novo, com captcha novo.
 */
const ESPERAS_APOS_504_MS = [60000, 120000];

export const emitirTrt11 = async (pedido) => {
  let vouchers = 0;
  for (let volta = 0; ; volta++) {
    try {
      const r = await emitirUmaVez(pedido);
      return { ...r, vouchers: r.vouchers + vouchers, voltas_504: volta };
    } catch (e) {
      const borda = e instanceof FalhaRpa && e.contexto?.borda504 === true;
      if (!borda || volta >= ESPERAS_APOS_504_MS.length) throw e;
      // Espera + nova volta (~90 s) têm de caber no prazo do pedido.
      if (Date.now() + ESPERAS_APOS_504_MS[volta] + 90000 > (pedido.limite ?? Infinity)) throw e;
      vouchers += Number(e.contexto?.vouchers ?? 0);
      await dormir(ESPERAS_APOS_504_MS[volta]);
    }
  }
};

const emitirUmaVez = async ({ documento, limite = Infinity }) => {
  const proxy = exigirProxy(11);
  return comPonte(proxy, (args) => comChromeHonesto('ceat-trt11', async (page) => {
      const t0 = Date.now();
      let vouchers = 0;
      await page.goto(INICIO, { waitUntil: 'domcontentloaded', timeout: 60000 }).catch(() => {});
      vouchers += await passarAws(page, proxy, { rotulo: 'TRT11', limite });

      const LINK = 'a[id$="j_idt16"]';
      const EMITIR = 'button[id$="j_idt19"]';
      vouchers += await garantir(page, proxy, LINK, INICIO, limite);
      vouchers += await clicarENavegar(page, proxy, LINK, limite);
      vouchers += await garantir(page, proxy, EMITIR, `${INICIO}certidaoTrabalhista/index.xhtml`, limite);
      vouchers += await clicarENavegar(page, proxy, EMITIR, limite);
      vouchers += await garantir(page, proxy, '[id="tipoBusca:1"]', null, limite);

      const pj = documento.length === 14;
      await clicar(page, pj ? '[id="tipoBusca:1"]' : '[id="tipoBusca:0"]');
      await dormir(2500);
      await digitarComMascara(page, pj ? '#idCNPJ' : '#idCpf', documento);
      await page.keyboard.press('Tab'); // blur → AJAX valida e monta o captcha
      await page.waitForSelector('textarea[name="g-recaptcha-response"]', { timeout: 20000 }).catch(() => null);

      const recusa = await page.evaluate(() => (document.querySelector('.ui-messages-error, .ui-message-error, .ui-growl-message')?.innerText ?? '').trim());
      if (recusa && /inv[aá]lid/i.test(recusa)) {
        return { estado: 'SUCESSO', documento_recusado: true, mensagem: recusa.slice(0, 300), ms: Date.now() - t0, vouchers };
      }

      if (!(await resolverRecaptchaV2(page, SITEKEY))) {
        throw new FalhaRpa(CODIGO.CAPTCHA_RECUSADO, 'O 2Captcha não devolveu o token do reCAPTCHA do TRT11.', { recuperavel: true });
      }

      // "Confirmar" é AJAX do PrimeFaces: o resultado aparece na mesma página, com o botão "Baixar".
      // A borda pode barrar ESTE POST com o captcha da AWS (`405`, página intacta): voucher pelo
      // corpo do 405 e reenvio — o token do reCAPTCHA não foi gasto, o POST nem chegou à origem.
      let statusAjax = null;
      let corpo405 = null;
      page.on('response', async (r) => {
        if (r.request().method() !== 'POST' || !r.url().includes('emiteCertidao')) return;
        // Só o POST do "Confirmar" decide; os da barra de progresso (`source=j_idt21`) voltam 200
        // sempre, mesmo com a pesquisa já morta na borda.
        if (!String(r.request().postData() ?? '').includes('javax.faces.source=confirmar')) return;
        statusAjax = r.status();
        const txt = await r.text().catch(() => null);
        if (statusAjax === 405) corpo405 = txt;
        if (process.env.DEBUG_CEAT && txt) {
          const { mkdirSync, appendFileSync } = await import('node:fs');
          mkdirSync('/dados/debug', { recursive: true });
          appendFileSync('/dados/debug/trt11-ajax.txt', `\n==== ${statusAjax} ${r.request().postData()?.slice(0, 300)}\n${txt.slice(0, 4000)}\n`);
        }
      });
      let pronto = false;
      for (let envio = 0; envio < 4 && !pronto; envio++) {
        statusAjax = null;
        corpo405 = null;
        await clicar(page, '#confirmar');
        // Alvo grande: a origem pesquisa em segundo plano com barra "Aguarde ... n%" (Petrobras
        // passou de 2 min). Esperar enquanto a barra ANDA; parada por 90 s = desistir.
        pronto = await esperarResultado(page, () => statusAjax === 504);
        if (pronto || statusAjax !== 405) break;
        await dormir(500);
        vouchers++;
        await passarAwsDoCorpo(page, proxy, corpo405);
      }
      const baixar = await page.$('[id$="idBaixar"]');
      if (!pronto || !baixar) {
        const erro = await page.evaluate(() => (document.querySelector('.ui-messages-error, .ui-growl-message')?.innerText ?? '').trim());
        await depurar(page, 'trt11-sem-resultado');
        // 🔴 Alvo grande estoura o limite de 60 s do CloudFront: o "Confirmar" volta `504` e a barra
        // fica em 10% para sempre (medido 2026-09-29 com Banco do Brasil e Petrobras). Não é o
        // documento — a origem não termina a pesquisa a tempo, por caminho nenhum.
        if (statusAjax === 504) {
          throw new FalhaRpa(CODIGO.TIMEOUT, 'O TRT11 não terminou a pesquisa a tempo (504 da borda).', { recuperavel: true, contexto: { borda504: true, vouchers } });
        }
        if (/captcha/i.test(erro)) {
          throw new FalhaRpa(CODIGO.CAPTCHA_RECUSADO, `O TRT11 recusou o captcha: ${erro.slice(0, 160)}`, { recuperavel: true });
        }
        throw new FalhaRpa(CODIGO.FONTE_EM_MANUTENCAO, `O TRT11 não mostrou o resultado (HTTP ${statusAjax ?? '-'})${erro ? `: ${erro.slice(0, 160)}` : ''}.`, { recuperavel: true });
      }

      const dl = await pastaDeDownload(page);
      try {
        await clicar(page, baixar);
        await dormir(2000);
        // O POST do download também pode cair no desafio da AWS; se a página trocou, passa e repete.
        if (!(await page.$('[id$="idBaixar"]'))) {
          vouchers += await passarAws(page, proxy, { rotulo: 'TRT11', limite });
        }
        const bytes = await dl.esperar(150000);
        if (!bytes) {
          await depurar(page, 'trt11-sem-pdf');
          throw new FalhaRpa(CODIGO.FONTE_EM_MANUTENCAO, 'O TRT11 mostrou o resultado, mas não entregou o PDF.', { recuperavel: true });
        }
        return { estado: 'SUCESSO', ...guardarPdf(bytes, 11, documento), ms: Date.now() - t0, vouchers };
      } finally {
        dl.limpar();
      }
    }, args));
};
