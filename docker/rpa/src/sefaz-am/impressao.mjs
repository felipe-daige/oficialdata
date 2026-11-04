import { ENTRADA_AM } from './medicao.mjs';
import { identificarHtmlCertidaoAm } from './documento.mjs';
export const TIPO_HTML_AM = 'text/html;charset=ISO-8859-1';
export const BRASAO_AM = 'https://sistemas.sefaz.am.gov.br/GAE/estatico/imagens/relatorios/brasao_estado_novo.jpg';

/** Impressão exclusivamente dos bytes locais. Toda a rede e JavaScript são desabilitados. */
export async function imprimirHtmlAm(page, html, brasao, documento) {
  const dados = identificarHtmlCertidaoAm(html, TIPO_HTML_AM, documento);
  if (!dados || brasao.length < 100 || brasao.subarray(0, 2).toString('hex') !== 'ffd8') throw Error('ORIGINAL_AM_INCOMPLETO');
  await page.setJavaScriptEnabled(false);await page.setRequestInterception(true);
  page.on('request', r => {
    if (r.method() === 'GET' && r.url() === ENTRADA_AM) return r.respond({ status: 200, headers: { 'Content-Type': TIPO_HTML_AM }, body: html });
    if (r.method() === 'GET' && r.url() === BRASAO_AM) return r.respond({ status: 200, contentType: 'image/jpeg', body: brasao });
    return r.abort();
  });
  await page.goto(ENTRADA_AM, { waitUntil: 'networkidle2', timeout: 15000 });
  const texto = await page.evaluate(() => document.body.innerText);
  if (!texto.includes(dados.certidao_codigo) || !texto.includes('CERTIDÃO NEGATIVA DE DÉBITOS')) throw Error('IMPRESSAO_AM_DIVERGENTE');
  return Buffer.from(await page.pdf({ format: 'A4', printBackground: true, preferCSSPageSize: true,
    margin: { top: 0, right: 0, bottom: 0, left: 0 } }));
}
