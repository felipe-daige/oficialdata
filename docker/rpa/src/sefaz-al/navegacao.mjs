/** Seletores medidos no Angular AL. A validação nativa ocorre na mesma página do desafio. */
import { ENTRADA_AL, planoAl } from './medicao.mjs';
import { resolverCaptchaAl } from './captcha.mjs';
export async function prepararFormularioAl(page, p) {
  await page.goto(ENTRADA_AL, { waitUntil: 'networkidle2', timeout: 45000 });
  // O host mat-select existe antes do trigger Angular estar pronto. O clique no host se perde.
  await page.waitForSelector('#tipoInscricao .mat-select-trigger', { timeout: 25000, visible: true });
  await page.waitForNetworkIdle({ idleTime: 1000, timeout: 10000 }).catch(() => {});
  await new Promise(r => setTimeout(r, 750));
  await page.click('#tipoInscricao .mat-select-trigger');
  await page.waitForSelector('mat-option');
  const { tipo } = planoAl(p.documento);
  await page.evaluate(t => { const e = [...document.querySelectorAll('mat-option')].find(e => e.textContent.trim() === t);if (!e) throw Error('TIPO_AL_AUSENTE');e.click(); }, tipo);
  await page.waitForFunction(t => document.querySelector('#tipoInscricao')?.textContent.includes(t), { timeout: 5000 }, tipo);
  // A máscara pode engolir a 1ª tecla se a digitação começa logo após o foco (medido no SE): confere e redigita.
  const digitos = () => page.$eval('#inscricao', e => e.value.replace(/\D/g, ''));
  for (let i = 0; i < 3 && (await digitos()) !== p.documento; i++) {
    await page.click('#inscricao', { clickCount: 3 });await page.keyboard.press('Backspace');await new Promise(r => setTimeout(r, 300));
    await page.type('#inscricao', p.documento, { delay: 40 });await page.click('label[for="tipoInscricao"]');await new Promise(r => setTimeout(r, 300));
  }
  if ((await digitos()) !== p.documento) throw Error('PREENCHIMENTO_AL_DIVERGENTE');
  await page.waitForFunction(() => [...document.querySelectorAll('iframe')].some(e => e.src.includes('frame=checkbox')), { timeout: 20000 });
}
export async function resolverDesafioAl(page, { classificar, registrar, limite }) {
  return resolverCaptchaAl(page, { classificar, registrar, limite });
}
export async function submeterAl(page) {
  await page.waitForFunction(() => { const e = document.querySelector('button.action-button');return e && !e.disabled; }, { timeout: 5000 });
  await page.click('button.action-button');
}
