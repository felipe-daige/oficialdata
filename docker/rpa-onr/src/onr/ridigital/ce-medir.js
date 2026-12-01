import { mkdir, writeFile } from 'node:fs/promises';

import { CODIGO, FalhaRpa } from '../../erros.js';
import { caiuNoLogin } from './paginas.js';
import { redigir } from './redigir.js';

/**
 * Medição da Pesquisa Qualificada (`/CE/`), F1. Contrato: docs/provedores/onr/f4-f5-multi-uf-e-qualificada.md
 * § "Como o formulário cobra" (01/12/2026).
 *
 * 🔴 O ato pago é o "Prosseguir" do CPF/CNPJ (passo 4), SEM tela de confirmação: ele dispara a busca em
 * cada cartório e o próprio navegador chama `WS_CadastraPesquisaCartorio.aspx`, que registra e debita.
 * Esta rota anda os passos 1 a 3 (e abre o 4) sem nunca chegar lá, por DUAS travas independentes:
 * os passos vêm de uma lista de ações permitidas e nenhuma mexe no CPF/protocolo; e a rede aborta
 * qualquer requisição que leve ao débito, mesmo que um clique inocente a dispare.
 *
 * Os passos vêm no corpo para medir sem reconstruir a imagem a cada tentativa. Cada passo grava o HTML
 * redigido em `/dados/app/private/rpa/ridigital/ce/`.
 */
export const PASTA_CE = '/dados/app/private/rpa/ridigital/ce';

export const URL_CE = (uf) => {
  const u = String(uf ?? '').trim().toUpperCase();
  if (!/^[A-Z]{2}$/.test(u)) throw new FalhaRpa(CODIGO.FORMA_INESPERADA, `UF inválida para a pesquisa qualificada: ${uf}`);
  return `https://ridigital.org.br/CE/NewPesquisaPreviaCE.aspx?UF=${u}`;
};

/** Busca do nome, busca nos cartórios e registro com débito: as três que nunca saem daqui. */
export const REQUISICOES_PAGAS = /WS_CadastraPesquisaCartorio|BuscarDadosWsCentralSAEC|GetNomePessoa/i;

/** O AjaxPro põe o método no cabeçalho `X-AjaxPro-Method`, não na URL: olhar URL, cabeçalho e corpo. */
export const requisicaoPaga = ({ url, headers = {}, postData = null }) => {
  const metodo = Object.entries(headers ?? {}).find(([k]) => k.toLowerCase() === 'x-ajaxpro-method')?.[1] ?? '';
  return REQUISICOES_PAGAS.test(String(url ?? '')) || REQUISICOES_PAGAS.test(String(metodo))
    || REQUISICOES_PAGAS.test(String(postData ?? ''));
};

const ACOES = new Set(['clicar', 'marcar', 'selecionar', 'postback']);
// `btnOkCPF` ("Carregar nome") envia o CPF por postback e o botão pago se chama "Finalizar" (medido 01/12/2026).
const ALVO_PROIBIDO = /CPF|Finalizar|Concluir|Protocolo|GetNome|WS_/i;

export const passoProibido = (passo) => !ACOES.has(passo?.acao)
  || ALVO_PROIBIDO.test(`${passo?.seletor ?? ''} ${passo?.alvo ?? ''}`);

/**
 * Liga a interceptação. Devolve quem lista o que foi abortado (vazio = nada pago sequer tentado), com
 * `.soltar()`: só o pedido autorizado a chama, depois do portão e da intenção em disco.
 */
export async function travarAtoPago(page) {
  const abortadas = [];
  await page.setRequestInterception(true);
  const aoPedir = (req) => {
    if (req.isInterceptResolutionHandled?.()) return;
    if (requisicaoPaga({ url: req.url(), headers: req.headers(), postData: req.postData?.() })) {
      abortadas.push(req.url());
      req.abort().catch(() => {});
    } else {
      req.continue().catch(() => {});
    }
  };
  page.on('request', aoPedir);
  return Object.assign(() => [...abortadas], {
    soltar: async () => { page.off('request', aoPedir); await page.setRequestInterception(false); },
  });
}

const comNavegacao = async (page, acao) => {
  await Promise.all([page.waitForNavigation({ waitUntil: 'domcontentloaded', timeout: 30000 }).catch(() => null), acao()]);
  await new Promise((r) => setTimeout(r, 800));
};

/** Um passo da lista permitida. `marcar` é checkbox: não recarrega a página, então não espera navegação. */
export async function executarPasso(page, passo) {
  if (passo.acao === 'postback') {
    return comNavegacao(page, () => page.evaluate((a) => window.__doPostBack(a, ''), String(passo.alvo)));
  }
  if (passo.acao === 'selecionar') {
    const valor = await page.$eval(passo.seletor, (el, texto) => {
      const n = (s) => String(s).normalize('NFD').replace(/[̀-ͯ]/g, '').toUpperCase().trim();
      const o = [...el.options].find((x) => n(x.text) === n(texto) || x.value === texto);
      return o ? o.value : null;
    }, String(passo.texto ?? ''));
    if (valor === null) throw new FalhaRpa(CODIGO.SELETOR_AUSENTE, `opção ${passo.texto} ausente em ${passo.seletor}`);
    return comNavegacao(page, () => page.select(passo.seletor, valor));
  }
  if (passo.acao === 'marcar') {
    const marcado = await page.$eval(passo.seletor, (el) => el.checked === true);
    if (marcado) return undefined;
    await page.click(passo.seletor);
    return undefined;
  }
  return comNavegacao(page, () => page.click(passo.seletor));
}

export async function medirCE(page, { uf, passos = [] }, { pasta = PASTA_CE } = {}) {
  const proibido = (passos ?? []).find(passoProibido);
  if (proibido) throw new FalhaRpa(CODIGO.FORMA_INESPERADA, `PASSO_PROIBIDO: ${JSON.stringify(proibido)}`);
  const url = URL_CE(uf);

  const abortadas = await travarAtoPago(page);
  await page.goto(url, { waitUntil: 'domcontentloaded', timeout: 60000 });
  if (caiuNoLogin(page.url())) throw new FalhaRpa(CODIGO.SESSAO_EXPIRADA, 'a pesquisa qualificada mandou para o login');

  await mkdir(pasta, { recursive: true });
  const base = `${new Date().toISOString().replace(/[:.]/g, '-')}-${url.slice(-2).toLowerCase()}`;
  const arquivos = [];
  const guardar = async (n) => {
    const arquivo = `${pasta}/${base}-${n}.html`;
    await writeFile(arquivo, redigir(await page.content()), { mode: 0o600 });
    arquivos.push(arquivo);
  };

  await guardar(0);
  for (const [i, passo] of passos.entries()) {
    await executarPasso(page, passo);
    await guardar(i + 1);
  }

  return { estado: 'SUCESSO', url: page.url(), arquivos, abortadas: abortadas() };
}
