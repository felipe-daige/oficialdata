import { seletores } from '../config.js';
import { garantirSessao } from './login.js';
import { espacar } from './ritmo.js';

const alvo = seletores.alvos.duc;

/**
 * Débitos do imóvel pelo `frm014` — a consulta mais barata do portal.
 *
 * 🟢 É a EXCEÇÃO do DUC: GET puro com o SQL na query string, sem POST, sem ViewState e sem captcha.
 * Todo o resto do portal é WebForms com `__VIEWSTATE` fragmentado em 10 campos.
 *
 * 🔴 Devolve HTML CRU, em windows-1252. Quem interpreta é a `Fonte` no Laravel — assim o parser é
 * testável sobre fixture, sem subir navegador.
 */
export const debitosImovel = async (page, { sql }) => {
  await garantirSessao(page);
  await espacar('frm014');
  await page.goto(`${alvo.urls.debitosImovel}${encodeURIComponent(sql)}`, { waitUntil: 'domcontentloaded' });

  return { sql, url: page.url(), html: await page.content() };
};
