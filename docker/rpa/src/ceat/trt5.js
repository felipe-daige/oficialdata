/**
 * CEAT do TRT5 (BA) — `www.trt5.jus.br/certidao-eletronica/1` (Drupal), físico + PJe.
 *
 * Medido em 2026-09-28/29, só pelo residencial (o IPv4 do datacenter leva `403`):
 *   `202` (desafio JS da AWS, o Chrome passa sozinho) → `405` captcha VISUAL da AWS → 2Captcha
 *   `AmazonTask` com o nosso proxy (o CapSolver falha: `1006`) → `submitCaptcha(voucher)` + reload.
 *   Formulário: rádio `#edit-radios-cnpj` (AJAX, troca a máscara) → documento → "Verificar"
 *   (preenche o nome da Receita) → `#trt5-ceat-emitir` (fica sob a faixa de cookies: aceitar
 *   antes) → `POST /ceat/backend?ajax_form=1` → a resposta manda abrir
 *   `/exibe-relatorio` numa aba nova; o PDF é buscado nessa rota de dentro da página.
 */
import { CODIGO, FalhaRpa } from '../erros.js';
import { comChromeHonesto } from '../navegador-honesto.js';
import { comPonte, clicar, depurar, digitarComMascara, dormir, exigirProxy, guardarPdf, passarAws } from './comum.js';

const PAGINA = 'https://www.trt5.jus.br/certidao-eletronica/1';

const aceitarCookies = async (page) => {
  const botao = await page.evaluateHandle(() => [...document.querySelectorAll('button, a')]
    .find((b) => /^(aceitar|concordo|ok|entendi)/i.test((b.innerText || '').trim()) && b.offsetParent !== null) ?? null);
  const el = botao.asElement();
  if (el) await clicar(page, el).catch(() => {});
};

export const emitirTrt5 = async ({ documento, limite = Infinity }) => {
  const proxy = exigirProxy(5);
  return comPonte(proxy, (args) => comChromeHonesto('ceat-trt5', async (page) => {
      const t0 = Date.now();
      await page.goto(PAGINA, { waitUntil: 'domcontentloaded', timeout: 60000 }).catch(() => {});
      const vouchers = await passarAws(page, proxy, { rotulo: 'TRT5', limite });

      const campo = '[data-drupal-selector="edit-documento"]';
      await page.waitForSelector(campo, { visible: true, timeout: 30000 }).catch(async () => {
        await depurar(page, 'trt5-sem-form');
        throw new FalhaRpa(CODIGO.SELETOR_AUSENTE, 'O formulário da CEAT do TRT5 não montou.', { recuperavel: true });
      });
      await aceitarCookies(page);

      if (documento.length === 14) {
        await clicar(page, '#edit-radios-cnpj');
        await dormir(2500); // AJAX do Drupal troca a máscara do campo
      }
      await digitarComMascara(page, campo, documento);
      await dormir(500);

      const verificar = await page.$('[data-drupal-selector="edit-verificar"]');
      if (verificar) {
        await clicar(page, verificar);
        await page.waitForFunction(() => {
          const n = document.querySelector('[data-drupal-selector="edit-nomereceita"], [name="nomeReceita"]');
          return (n && n.value && n.value.trim().length > 1) || document.querySelector('.messages--error, [role=alert]');
        }, { timeout: 30000 }).catch(() => null);
      }

      const erro = await page.evaluate(() => (document.querySelector('.messages--error, .alert-danger, [role=alert]')?.innerText ?? '').trim());
      if (erro && /inv[aá]lid|n[aã]o encontrad|inexistente/i.test(erro)) {
        return { estado: 'SUCESSO', documento_recusado: true, mensagem: erro.slice(0, 300), ms: Date.now() - t0, vouchers };
      }

      await aceitarCookies(page);
      await clicar(page, '#trt5-ceat-emitir');
      // A emissão responde por AJAX com `window.open('/exibe-relatorio')`: o PDF é servido na sessão.
      // Buscar de dentro da página (mesmos cookies, mesmo IP) em vez de caçar a aba nova.
      // A emissão faz AJAX + `POST 303` (a página navega no meio): `waitForFunction` morre com o
      // contexto destruído e parecia "não emitiu" com a certidão pronta. Laço que tolera navegação.
      let pronta = false;
      for (const fim = Date.now() + 150000; !pronta && Date.now() < fim;) {
        pronta = await page.evaluate(() => /exibe-relatorio/.test(document.documentElement.innerHTML)
          || /Emiss[aã]o realizada com sucesso/i.test(document.body?.innerText ?? '')
          || (document.querySelector('#trt5-ceat-erros, .messages--error')?.innerText ?? '').trim().length > 0).catch(() => false);
        if (!pronta) await dormir(1000);
      }
      const erroEmissao = await page.evaluate(() => (document.querySelector('#trt5-ceat-erros, .messages--error')?.innerText ?? '').trim());
      if (!pronta || (erroEmissao && !/exibe-relatorio/.test(await page.content()))) {
        await depurar(page, 'trt5-sem-pdf');
        throw new FalhaRpa(CODIGO.FONTE_EM_MANUTENCAO, `O TRT5 não emitiu a certidão${erroEmissao ? `: ${erroEmissao.slice(0, 200)}` : ''}.`, { recuperavel: true });
      }
      // O "relatório" é HTML para o usuário imprimir. Abrir na MESMA aba (sessão e IP iguais) e
      // imprimir em PDF pelo próprio Chrome — é a peça que o cliente recebe.
      const rel = await page.goto(new URL('/exibe-relatorio', page.url()).href, { waitUntil: 'networkidle2', timeout: 90000 }).catch(() => null);
      const texto = await page.evaluate(() => document.body?.innerText ?? '').catch(() => '');
      if (!rel || rel.status() !== 200 || !/certid/i.test(texto)) {
        await depurar(page, 'trt5-relatorio');
        throw new FalhaRpa(CODIGO.FORMA_INESPERADA, `O TRT5 não mostrou a certidão (HTTP ${rel?.status() ?? '-'}).`, { recuperavel: true });
      }
      await depurar(page, 'trt5-relatorio');
      const bytes = Buffer.from(await page.pdf({ format: 'A4', printBackground: true, margin: { top: '12mm', bottom: '12mm', left: '10mm', right: '10mm' } }));

      return { estado: 'SUCESSO', ...guardarPdf(bytes, 5, documento), ms: Date.now() - t0, vouchers };
    }, args));
};
