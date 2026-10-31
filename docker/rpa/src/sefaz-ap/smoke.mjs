/** Smoke de descoberta/emissão AP. Sem --confirmo não abre navegador nem envia alvo.
 * Executar no nó RPA existente, nunca pelo endpoint comercial ou pela revenda.
 */
import { mkdir, writeFile } from 'node:fs/promises';
import { isAbsolute, join } from 'node:path';
import { abrirFormulario, lerContrato, conferirContrato, planoDoAto, submeterUmaVez } from './formulario.mjs';
import { vigiarDocumento } from './documento.mjs';

const args = process.argv.slice(2);
const valor = nome => args.find(x => x.startsWith(`--${nome}=`))?.slice(nome.length + 3);
const plano = planoDoAto(valor('cnpj'));
const confirmo = args.includes('--confirmo');
console.log(JSON.stringify({ ...plano, confirmado: confirmo }));
if (confirmo) {
  const destino = valor('saida');
  if (!destino || !isAbsolute(destino)) throw Error('--saida deve ser diretório privado absoluto.');
  await mkdir(destino, { recursive: true, mode: 0o700 });
  const { comChromeHonesto } = await import(process.env.RPA_CHROME_MODULO ?? '../navegador-honesto.js');
  await comChromeHonesto('cnd-ap-smoke', async (page, browser) => {
    const navegacoes = [];
    page.on('response', r => {
      if (r.request().isNavigationRequest()) navegacoes.push({ url: r.url().split('?')[0], http: r.status() });
    });
    page.on('requestfailed', r => {
      if (r.isNavigationRequest()) navegacoes.push({ url: r.url().split('?')[0], falha: r.failure()?.errorText });
    });
    let frame;
    try { frame = await abrirFormulario(page); }
    catch (e) {
      await writeFile(join(destino, 'preflight.html'), await page.content(), { mode: 0o600 });
      await page.screenshot({ path: join(destino, 'preflight.png'), fullPage: true }).catch(() => {});
      const resumo = { instante: new Date().toISOString(), fase: 'FORMULARIO', submissoes: 0,
        falha: e.message, navegacoes, url: page.url().split('?')[0] };
      await writeFile(join(destino, 'preflight.json'), JSON.stringify(resumo, null, 2), { mode: 0o600 });
      console.log(JSON.stringify(resumo));
      return;
    }
    conferirContrato(await lerContrato(frame));
    await writeFile(join(destino, 'formulario.html'), await frame.content(), { mode: 0o600 });
    // Abrir o destino nomeado antes do submit permite preservar sua PRIMEIRA resposta.
    const esperarPopup = new Promise(resolve => page.once('popup', resolve));
    await frame.evaluate(() => window.open('about:blank', 'blank'));
    const popup = await Promise.race([esperarPopup,
      new Promise((_, reject) => { const t = setTimeout(() => reject(Error('Destino blank não abriu; nada submetido.')), 10000); t.unref(); })]);
    const cdp = await browser.target().createCDPSession();
    await cdp.send('Browser.setDownloadBehavior', { behavior: 'allow', downloadPath: destino, eventsEnabled: true });
    const eventos = [];
    const captura = await vigiarDocumento(popup);
    for (const aba of [page, popup]) aba.on('dialog', async dialog => {
      eventos.push({ dialogo: dialog.message() });
      await dialog.dismiss();
    });
    // O popup fica em primeiro plano; o formulário precisa recuperar foco para teclado/máscara.
    await page.bringToFront();
    // Marcador exclusivo impede repetir este ato se o processo cair depois do clique.
    await writeFile(join(destino, 'ato-iniciado.json'), JSON.stringify({ ...plano, instante: new Date().toISOString() }),
      { flag: 'wx', mode: 0o600 });
    const navegacao = popup.waitForNavigation({ waitUntil: 'domcontentloaded', timeout: 35000 }).catch(() => null);
    let falha = null;
    try { await submeterUmaVez(frame, plano.documento, { confirmo }); }
    catch (e) { falha = e.message; }
    await navegacao;
    await new Promise(resolve => setTimeout(resolve, 2000));
    const original = await captura.esperar();
    await captura.fechar();
    if (original.bytes.length) await writeFile(join(destino, original.pdf ? 'documento-original.pdf' : 'resposta-sem-pdf.html'),
      original.bytes, { mode: 0o600 });
    await writeFile(join(destino, 'resultado.html'), await popup.content(), { mode: 0o600 });
    await writeFile(join(destino, 'resultado.txt'), await popup.evaluate(() => document.body?.innerText ?? ''), { mode: 0o600 });
    await popup.screenshot({ path: join(destino, 'resultado.png'), fullPage: true }).catch(() => {});
    const resumo = { instante: new Date().toISOString(), submissoes: original.submissoes,
      falha: falha ?? original.falha, pdf_original: original.pdf, origem_http: original.http, eventos,
      url: popup.url().split('?')[0], veredito: 'NAO_CLASSIFICADO', gate_aberto: false };
    await writeFile(join(destino, 'ato.json'), JSON.stringify(resumo, null, 2), { mode: 0o600 });
    console.log(JSON.stringify(resumo));
  });
}
