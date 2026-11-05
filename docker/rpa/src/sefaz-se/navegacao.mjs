/** Navegação/formulário medidos. Autenticador é dependência explícita; não restaura por humano. */
export const ENTRADA_SE = 'https://portais-fazendario.apps.sefaz.se.gov.br/private/portal-fazendario/modulo?sistema=SERVICOSONLINE&descricao=Servi%C3%A7os%20Online&menu=S88ddff7d';
export function conferirAlvoFormularioSe(documento, tipoSelecionado) {
  return typeof documento === 'string' && documento.replace(/\D/g, '') === '63112970000107' && tipoSelecionado === true;
}
export async function prepararFormularioSe(page, p, { autenticar, registrar } = {}) {
  if (p.documento !== '63112970000107' || typeof autenticar !== 'function' || typeof registrar !== 'function') throw Error('PREPARO_SE_SEM_AUTENTICADOR');
  await autenticar(page, p);
  await page.goto(ENTRADA_SE, { waitUntil: 'domcontentloaded', timeout: 40000 });
  const frame = await page.waitForFrame(f => f.url() === 'https://sic-emissao.apps.sefaz.se.gov.br/private/certidao-negativa', { timeout: 30000 });
  await frame.waitForSelector('form p-selectbutton button', { timeout: 15000 });
  const botoes = await frame.$$('form p-selectbutton button');let selecionou = false;
  for (const botao of botoes) {
    const info = await botao.evaluate(e => ({ nome: e.textContent.trim(), ativo: e.getAttribute('aria-pressed') === 'true' }));
    if (info.nome === 'CNPJ') { if (!info.ativo) await botao.click();selecionou = true;break; }
  }
  if (!selecionou) throw Error('CNPJ_SE_OPCAO_AUSENTE');
  await frame.waitForSelector('input[name="cdPessoa"]', { timeout: 10000 });
  const input = await frame.$('input[name="cdPessoa"]');
  await input.click({ clickCount: 3 });await input.press('Backspace');await input.type(p.documento, { delay: 20 });await input.press('Tab');
  await frame.waitForFunction(() => document.querySelector('input[name="cdPessoa"]')?.value.replace(/\D/g, '') === '63112970000107'
    && [...document.querySelectorAll('p-selectbutton button')].some(b => b.textContent.trim() === 'CNPJ' && b.getAttribute('aria-pressed') === 'true')
    && document.querySelector('#confirm-button button')?.disabled === false, { timeout: 10000 });
  const lido = await frame.$eval('input[name="cdPessoa"]', e => e.value);
  if (!conferirAlvoFormularioSe(lido, true)) throw Error('ALVO_SE_DIVERGENTE');
  await registrar('FORMULARIO_CONFERIDO', { documento: p.documento, tipo: 'PJN', max_post: 1, instante: new Date().toISOString() });
  return frame;
}
