import { ENTRADA_RR } from './medicao.mjs';
export async function prepararRr(page, documento, nome, guarda) {
  await page.goto(ENTRADA_RR, { waitUntil: 'networkidle2', timeout: 45000 });
  await page.click('[name="vDMNTIPODOCUMENTOCONTRIBUINTE"][value="3"]');
  // ISVALID do tipo também é acionado pelo foco; aguardar o DOM atualizado antes de digitar.
  await page.focus('#vCONTRIBUINTEDOCUMENTO');await guarda.drenar();
  await page.waitForFunction(() => document.querySelector('[name="vDMNTIPODOCUMENTOCONTRIBUINTE"]:checked')?.value === '3', { timeout: 10000 });
  await page.type('#vCONTRIBUINTEDOCUMENTO', documento, { delay: 40 });await page.keyboard.press('Tab');await guarda.drenar();
  await page.waitForFunction(() => document.querySelector('#TXTDOCUMENTO')?.innerText.includes('CNPJ'), { timeout: 10000 });await guarda.drenar();
  if (await page.$eval('#vCONTRIBUINTEDOCUMENTO', e => e.value.replace(/\D/g, '')) !== documento) throw Error('DOCUMENTO_RR_DIVERGENTE');
  // O portal pode preencher a razão social ao validar o CNPJ; aí vale a dele. Vazio: digita a do pedido.
  const campo = (await page.$eval('#vRAZAOSOCIAL', e => e.value)).trim();
  if (!campo) {
    if (typeof nome !== 'string' || !nome.trim()) throw Error('NOME_RR_AUSENTE');
    await page.type('#vRAZAOSOCIAL', nome.trim(), { delay: 15 });
    if (await page.$eval('#vRAZAOSOCIAL', e => e.value.trim()) !== nome.trim()) throw Error('NOME_RR_DIVERGENTE');
  }
  const imagem = await page.$('img[width="140"]');if (!imagem) throw Error('CAPTCHA_RR_AUSENTE');
  return { imagem, bytes: Buffer.from(await imagem.screenshot()) };
}
export async function confirmarRr(page, texto, documento) {
  await page.type('#_cfield', texto, { delay: 50 });await page.click('[name="BTNCONFIRMAR"]');
  await page.waitForSelector('#jsmsgbox_btnOk', { visible: true, timeout: 12000 });
  const s = await page.evaluate(() => ({ texto: document.body.innerText, documento: document.querySelector('#vCONTRIBUINTEDOCUMENTO')?.value }));
  if (!s.texto.includes('Emitir Certidão ?') || !documento || s.documento?.replace(/\D/g, '') !== documento) throw Error('DIALOGO_RR_NAO_CONFERIDO');
}
