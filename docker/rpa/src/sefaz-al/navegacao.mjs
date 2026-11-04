/** Seletores medidos no Angular AL. A validação nativa ocorre na mesma página do desafio. */
import { ENTRADA_AL } from './medicao.mjs';
import { resolverCaptchaAl } from './captcha.mjs';
export async function prepararFormularioAl(page, p) {
  await page.goto(ENTRADA_AL, { waitUntil: 'networkidle2', timeout: 45000 });
  // O host mat-select existe antes do trigger Angular estar pronto. O clique no host se perde.
  await page.waitForSelector('#tipoInscricao .mat-select-trigger', { timeout: 25000, visible: true });
  await page.waitForNetworkIdle({ idleTime: 1000, timeout: 10000 }).catch(() => {});
  await new Promise(r => setTimeout(r, 750));
  await page.click('#tipoInscricao .mat-select-trigger');
  await page.waitForSelector('mat-option');
  await page.evaluate(() => { const e = [...document.querySelectorAll('mat-option')].find(e => e.textContent.trim() === 'CNPJ');if (!e) throw Error('CNPJ_AL_AUSENTE');e.click(); });
  await page.type('#inscricao', p.documento, { delay: 35 });await page.click('label[for="tipoInscricao"]');
  if (await page.$eval('#inscricao', e => e.value.replace(/[.\/-]/g, '')) !== p.documento) throw Error('PREENCHIMENTO_AL_DIVERGENTE');
  await page.waitForFunction(() => [...document.querySelectorAll('iframe')].some(e => e.src.includes('frame=checkbox')), { timeout: 20000 });
}
export async function resolverDesafioAl(page, { classificar, registrar, limite }) {
  return resolverCaptchaAl(page, { classificar, registrar, limite });
}
export async function submeterAl(page) {
  await page.waitForFunction(() => { const e = document.querySelector('button.action-button');return e && !e.disabled; }, { timeout: 5000 });
  await page.click('button.action-button');
}
