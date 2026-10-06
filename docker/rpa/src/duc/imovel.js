import { seletores } from '../config.js';
import { arquivar } from '../comprovante.js';
import { CODIGO, FalhaRpa } from '../erros.js';
import { contaDuc, desafioAntibot, garantirSessao } from './login.js';
import { espacar } from './ritmo.js';

const alvo = seletores.alvos.duc;

const existe = async (page, css) => (await page.$(css)) !== null;

/** Postback de `<input type=submit>` do WebForms: clique pelo DOM, por STRING (ver login.js). */
const submeter = (page, css) =>
  Promise.all([
    page.waitForNavigation({ waitUntil: 'domcontentloaded' }),
    page.evaluate(`document.querySelector(${JSON.stringify(css)}).click()`),
  ]);

/**
 * Postback PARCIAL (UpdatePanel): o `btnOkSQL` da Central re-renderiza o bloco sem navegar.
 * Medido em 2026-10-06: esperar `waitForNavigation` ali estoura 45 s com a sessão viva. Espera a
 * rede assentar — e, se o portal decidir navegar mesmo assim, a navegação também assenta a rede.
 */
const submeterParcial = async (page, css) => {
  await Promise.all([
    page.waitForNetworkIdle({ idleTime: 1500, timeout: 45000 }),
    page.evaluate(`document.querySelector(${JSON.stringify(css)}).click()`),
  ]);
  await page.waitForNetworkIdle({ idleTime: 1500, timeout: 15000 }).catch(() => undefined);
};

const exigir = async (page, seletores, rotulo) => {
  for (const css of seletores) {
    if (await existe(page, css)) continue;
    const comprovante = await arquivar(page, { conta: contaDuc(), rotulo });
    throw new FalhaRpa(CODIGO.SELETOR_AUSENTE, `o DUC não trouxe ${css}`, { contexto: { comprovante, url: page.url() } });
  }
};

const pararSeAntibot = async (page, rotulo) => {
  if (!(await desafioAntibot(page))) return;
  const comprovante = await arquivar(page, { conta: contaDuc(), rotulo });
  throw new FalhaRpa(
    CODIGO.DESAFIO_ANTIBOT,
    'o WAF da Prefeitura/Prodam-SP interpôs desafio de imagem. Parar e esperar, não repetir.',
    { contexto: { comprovante, url: page.url() } },
  );
};

/**
 * Débitos do imóvel pelo `frm014` — a consulta mais barata do portal.
 *
 * 🔴 Chega ao `frm014` pelo CAMINHO HUMANO: SQL no `txtSQL` da Home + `btnOKIPTU`. O GET direto em
 * `frm014_ConsultaSQL.aspx?doc=<SQL>` (que o recon de 2026-09-14 mediu funcionando a partir de um
 * navegador humano) devolveu `ERR_EMPTY_RESPONSE` em 2026-10-05, e a ida seguinte ao portal já
 * caiu no desafio de imagem do F5. Requisição sem Referer para página interna é o padrão que um
 * WAF marca; o formulário da Home é o que um contribuinte usa.
 *
 * `garantirSessao` termina SEMPRE na Home logada (jar reaproveitado passa por `conferirSessao`;
 * login novo termina em `conferirSessao` também) — por isso não há `goto` da Home aqui: seria uma
 * ida a mais ao portal, e cada ida conta para o WAF.
 *
 * 🔴 Devolve HTML CRU, em windows-1252. Quem interpreta é a `Fonte` no Laravel — assim o parser é
 * testável sobre fixture, sem subir navegador.
 */
export const debitosImovel = async (page, { sql }) => {
  await garantirSessao(page);

  const campo = alvo.imovel.campoSql.css;
  const ok = alvo.imovel.okIptu.css;
  await exigir(page, [campo, ok], 'duc-home-sem-campo-sql');

  await espacar('frm014');
  await page.$eval(campo, (el) => { el.value = ''; });
  await page.type(campo, sql, { delay: 60 });
  await submeter(page, ok);
  await pararSeAntibot(page, 'duc-frm014-antibot');

  return { sql, url: page.url(), html: await page.content() };
};

/**
 * O imóvel na CENTRAL DE CERTIDÕES: Home → `btnCentralCertidoes` → `txtSQL` → `btnOkSQL`.
 *
 * É o caminho do bloco imobiliário: os botões Emitir/Solicitar da certidão de tributos imobiliários
 * e a informativa só NASCEM do postback do `btnOkSQL` (recon §2). Também responde a pergunta do
 * portão (spec §13): a sessão de PJ enxerga SQL de terceiro?
 *
 * 🔴 SÓ LÊ. Para no re-render do `btnOkSQL` e devolve o HTML — nenhum Emitir/Solicitar é clicado.
 */
export const imovelNaCentral = async (page, { sql }) => {
  await garantirSessao(page);

  const central = alvo.sessao.marcaLogado.css;
  await exigir(page, [central], 'duc-home-sem-central');
  await espacar('central');
  await submeter(page, central);
  await pararSeAntibot(page, 'duc-central-antibot');

  const campo = alvo.imovel.campoSql.css;
  const ok = alvo.imovel.okSql.css;
  await exigir(page, [campo, ok], 'duc-central-sem-campo-sql');

  await espacar('central-sql');
  await page.$eval(campo, (el) => { el.value = ''; });
  await page.type(campo, sql, { delay: 60 });
  await submeterParcial(page, ok);
  await pararSeAntibot(page, 'duc-central-sql-antibot');

  return { sql, url: page.url(), html: await page.content() };
};
