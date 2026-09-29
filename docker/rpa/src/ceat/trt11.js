/**
 * CEAT do TRT11 (AM/RR) — `certtrab.trt11.jus.br/ceat` (PrimeFaces), físico (APT) + PJe.
 *
 * Medido em 2026-09-29, só pelo residencial (o IPv4 do datacenter leva `403` do CloudFront):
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

/** Espera a navegação disparada por um clique e passa a AWS de novo, se ela aparecer. */
const clicarENavegar = async (page, proxy, alvo) => {
  await Promise.all([
    page.waitForNavigation({ waitUntil: 'domcontentloaded', timeout: 90000 }).catch(() => null),
    clicar(page, alvo),
  ]);
  await dormir(1500);
  return passarAws(page, proxy, { rotulo: 'TRT11' });
};

const resultado = (page) => page.evaluate(() => {
  if (document.querySelector('[id$="idBaixar"]')) return { fim: true };
  const erro = (document.querySelector('.ui-messages-error, .ui-growl-message')?.innerText ?? '').trim();
  if (erro) return { fim: true };
  const m = /(\d{1,3})\s*%/.exec(document.querySelector('[id$="idStatus"]')?.innerText ?? document.body.innerText);
  return { fim: false, pct: m ? Number(m[1]) : null };
}).catch(() => ({ fim: false, pct: null }));

const esperarResultado = async (page, { parada = 90000, teto = 330000 } = {}) => {
  const limite = Date.now() + teto;
  let ultimo = null;
  let mudou = Date.now();
  while (Date.now() < limite) {
    const r = await resultado(page);
    if (r.fim) return true;
    if (r.pct !== ultimo) { ultimo = r.pct; mudou = Date.now(); }
    if (Date.now() - mudou > parada) return false;
    await dormir(1500);
  }
  return false;
};

export const emitirTrt11 = async ({ documento }) => {
  const proxy = exigirProxy();
  return comPonte(proxy, (args) => comChromeHonesto('ceat-trt11', async (page) => {
      const t0 = Date.now();
      let vouchers = 0;
      await page.goto(INICIO, { waitUntil: 'domcontentloaded', timeout: 60000 }).catch(() => {});
      vouchers += await passarAws(page, proxy, { rotulo: 'TRT11' });

      const link = await page.waitForSelector('a[id$="j_idt16"]', { visible: true, timeout: 30000 }).catch(() => null);
      if (!link) {
        await depurar(page, 'trt11-sem-link');
        throw new FalhaRpa(CODIGO.SELETOR_AUSENTE, 'A página do TRT11 não mostrou o link da CEAT.', { recuperavel: true });
      }
      vouchers += await clicarENavegar(page, proxy, link);
      vouchers += await clicarENavegar(page, proxy, 'button[id$="j_idt19"]'); // "Emitir"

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
        pronto = await esperarResultado(page);
        if (pronto || statusAjax !== 405) break;
        await dormir(500);
        vouchers++;
        await passarAwsDoCorpo(page, proxy, corpo405);
      }
      const baixar = await page.$('[id$="idBaixar"]');
      if (!pronto || !baixar) {
        const erro = await page.evaluate(() => (document.querySelector('.ui-messages-error, .ui-growl-message')?.innerText ?? '').trim());
        await depurar(page, 'trt11-sem-resultado');
        // 🔴 Alvo grande (Banco do Brasil) estoura o limite de 60 s do CloudFront: a origem ainda
        // pesquisa e a borda devolve `504`. Não é o documento — é a origem sem fôlego.
        if (statusAjax === 504) {
          throw new FalhaRpa(CODIGO.TIMEOUT, 'O TRT11 não terminou a pesquisa a tempo (504 da borda) — alvo com muitos processos.', { recuperavel: true });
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
          vouchers += await passarAws(page, proxy, { rotulo: 'TRT11' });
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
