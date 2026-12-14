/** Preparação SC sem submit. Formulário público não prova sessão autenticada. */
import { ENTRADA_SC, cnpjValidoSc } from './medicao.mjs';
export async function prepararFormularioSc(page, documento) {
  if (!cnpjValidoSc(documento)) throw Error('ALVO_SC_NAO_AUTORIZADO');
  await page.goto(ENTRADA_SC, { waitUntil: 'networkidle2', timeout: 45000 });
  const seletor = '#Body_Main_Main_sepBusca_idnCnd_IdentificationTypeField';
  if (await page.$eval(seletor, e => e.value) !== '2') throw Error('TIPO_SC_DIVERGENTE');
  const campo = '#Body_Main_Main_sepBusca_idnCnd_MaskedField';await page.waitForSelector(campo, { visible: true });
  await page.type(campo, documento, { delay: 35 });
  if (await page.$eval(campo, e => e.value.replace(/[.\/-]/g, '')) !== documento) throw Error('DOCUMENTO_SC_DIVERGENTE');
  await page.waitForSelector('iframe[src*="recaptcha"][src*="anchor"]', { timeout: 20000 });
  return { estado: 'FORMULARIO_SC_PREENCHIDO_SEM_SUBMISSAO', emissao: false, solver: false };
}

export async function submeterSc(page) {
  // O textarea recebe token antes do fim da animação do iframe. Clicar nesse intervalo
  // pode atingir a sobreposição e não o Buscar. Esperar alvo efetivamente clicável.
  await page.waitForFunction(() => {
    const e = document.querySelector('#Body_Main_Main_sepBusca_btnBuscar');if (!e || e.disabled) return false;
    const r = e.getBoundingClientRect(), alvo = document.elementFromPoint(r.x + r.width / 2, r.y + r.height / 2);
    return !!alvo && (alvo === e || e.contains(alvo));
  }, { timeout: 10000 });
  // 09/12/2026, modo token: um clique registrado não gerou POST (nenhum pedido chegou à guarda). Se em 8 s
  // nenhum POST à entrada sair, dispara o mesmo evento do Buscar pelo WebForms; a guarda continua conferindo
  // o corpo e aceita uma única consulta.
  const post = typeof page.waitForRequest === 'function'
    ? page.waitForRequest(r => r.method() === 'POST' && r.url() === ENTRADA_SC, { timeout: 8000 }).then(() => true).catch(() => false)
    : Promise.resolve(true);
  await page.click('#Body_Main_Main_sepBusca_btnBuscar');
  if (await post) return;
  // Plano B sem trocar o formato da resposta: o `__doPostBack` puro mandava o formulário inteiro e a Fazenda
  // devolvia a página completa (o robô só lê a atualização parcial do UpdatePanel; DELTA_SC_INVALIDO,
  // 09/12/2026). O clique por JavaScript segue o mesmo caminho do clique real; por último, o envio parcial
  // do ASP.NET AJAX. A guarda continua aceitando uma única consulta.
  const espera = () => typeof page.waitForRequest === 'function'
    ? page.waitForRequest(r => r.method() === 'POST' && r.url() === ENTRADA_SC, { timeout: 8000 }).then(() => true).catch(() => false)
    : Promise.resolve(true);
  const segunda = espera();
  await page.evaluate(() => document.querySelector('#Body_Main_Main_sepBusca_btnBuscar')?.click());
  if (await segunda) return;
  await page.evaluate(() => window.Sys?.WebForms?.PageRequestManager?.getInstance?.()
    ?._doPostBack?.('ctl00$ctl00$ctl00$Body$Main$Main$sepBusca$btnBuscar', ''));
}
