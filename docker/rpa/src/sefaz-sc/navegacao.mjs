/** Preparação SC sem submit. Formulário público não prova sessão autenticada. */
import { ENTRADA_SC } from './medicao.mjs';
export async function prepararFormularioSc(page, documento) {
  if (!['63112970000107', '44230464000160'].includes(documento)) throw Error('ALVO_SC_NAO_AUTORIZADO');
  await page.goto(ENTRADA_SC, { waitUntil: 'networkidle2', timeout: 45000 });
  const seletor = '#Body_Main_Main_sepBusca_idnCnd_IdentificationTypeField';
  if (await page.$eval(seletor, e => e.value) !== '2') throw Error('TIPO_SC_DIVERGENTE');
  const campo = '#Body_Main_Main_sepBusca_idnCnd_MaskedField';await page.waitForSelector(campo, { visible: true });
  await page.type(campo, documento, { delay: 35 });
  if (await page.$eval(campo, e => e.value.replace(/[.\/-]/g, '')) !== documento) throw Error('DOCUMENTO_SC_DIVERGENTE');
  await page.waitForSelector('iframe[src*="recaptcha"][src*="anchor"]', { timeout: 20000 });
  return { estado: 'FORMULARIO_SC_PREENCHIDO_SEM_SUBMISSAO', emissao: false, solver: false };
}
