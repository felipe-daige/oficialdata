import { CODIGO, FalhaRpa } from '../../erros.js';
import { layout, normal } from './certidao-formulario.js';
import { caiuNoLogin } from './paginas.js';

/**
 * "Listagem de pedidos Pesquisa Qualificada", medida a R$ 0 em 07/12/2026 com a sessão própria (`CE/DefaultCE.aspx` cai
 * nela) e nenhuma pesquisa paga nossa. Filtro pelo número em `txtNumero` e `btnFiltrar2`. Situações da ajuda da própria
 * tela: Não enviado, Processando, Sem ocorrências, Com respostas (parte dos cartórios respondeu) e Disponível (todos
 * responderam). A resposta de cada cartório abre por "Visualizar Resposta" (ainda não vista com pedido real).
 */
export const URL_LISTAGEM_CE = 'https://ridigital.org.br/CE/ListagemPesquisasCE.aspx';

const PROTOCOLO = /^\d{4,15}$/;

const texto = (html) => String(html ?? '').replace(/<script[\s\S]*?<\/script>|<style[\s\S]*?<\/style>/gi, ' ').replace(/<[^>]+>/g, ' ')
  .replace(/&nbsp;/g, ' ').replace(/&#(\d+);/g, (_, n) => String.fromCharCode(Number(n))).replace(/\s+/g, ' ').trim();

const reais = (s) => {
  const m = String(s ?? '').match(/(\d{1,3}(?:\.\d{3})*|\d+),(\d{2})/);
  return m ? Number(`${m[1].replace(/\./g, '')}.${m[2]}`) : null;
};

const comNavegacao = async (page, acao, timeout = 30000) => {
  const [r] = await Promise.all([page.waitForNavigation({ waitUntil: 'domcontentloaded', timeout }).catch(() => null), acao()]);
  await new Promise((ok) => setTimeout(ok, 800));
  return r;
};

/**
 * A tabela `Grid` pelas colunas do cabeçalho (Visualizar Resposta, Protocolo, Data, CPF/CNPJ, Nome, Status, Valor Total).
 * Linha real ainda não vista: da primeira coluna só se diz se há algo para abrir; documento e nome do pesquisado não saem
 * daqui (o sistema já os tem). O que não casa com o cabeçalho é ignorado.
 */
export function lerListagemCE(html) {
  const tabelas = [...String(html ?? '').matchAll(/<table\b[\s\S]*?<\/table>/gi)].map((m) => m[0]);
  for (const tabela of tabelas) {
    const linhas = [...tabela.matchAll(/<tr\b[\s\S]*?<\/tr>/gi)].map((m) => [...m[0].matchAll(/<t[hd]\b[^>]*>([\s\S]*?)<\/t[hd]>/gi)].map((c) => c[1]));
    const i = linhas.findIndex((l) => l.some((c) => normal(texto(c)) === 'PROTOCOLO') && l.some((c) => /^STATUS/.test(normal(texto(c)))));
    if (i < 0) continue;
    const cab = linhas[i].map((c) => normal(texto(c)));
    const col = (teste) => cab.findIndex(teste);
    const cr = col((c) => c === 'VISUALIZAR RESPOSTA');
    const cp = col((c) => c === 'PROTOCOLO');
    const cd = col((c) => c === 'DATA');
    const cs = col((c) => /^STATUS/.test(c));
    const cv = col((c) => c === 'VALOR TOTAL');
    return linhas.slice(i + 1).filter((l) => l.length === cab.length && PROTOCOLO.test(texto(l[cp])))
      .map((l) => ({
        protocolo: texto(l[cp]),
        data: cd >= 0 ? texto(l[cd]) || null : null,
        status: cs >= 0 ? texto(l[cs]) || null : null,
        valor_total: cv >= 0 ? reais(texto(l[cv])) : null,
        resposta: cr >= 0 && /<(a|img|input|button)\b/i.test(l[cr] ?? ''),
      }));
  }
  return [];
}

/** R$ 0: a listagem, opcionalmente filtrada por protocolo. Sessão caída é falha, nunca "nenhum pedido". */
export async function listarCE(page, { protocolo = null } = {}) {
  const numero = protocolo === null ? null : String(protocolo).trim();
  if (numero !== null && !PROTOCOLO.test(numero)) return { estado: 'PEDIDO_INVALIDO' };
  const aoDialogo = async (d) => { await d.dismiss?.().catch?.(() => {}); };
  page.on('dialog', aoDialogo);
  try {
    await page.goto(URL_LISTAGEM_CE, { waitUntil: 'domcontentloaded', timeout: 60000 });
    if (caiuNoLogin(page.url())) throw new FalhaRpa(CODIGO.SESSAO_EXPIRADA, 'listagem da pesquisa qualificada mandou para o login');
    if (numero !== null) {
      await page.evaluate((n) => { document.querySelector('#txtNumero').value = n; }, numero);
      await comNavegacao(page, () => page.click('#btnFiltrar2'));
    }
    const html = await page.content();
    if (!/Listagem de pedidos Pesquisa Qualificada/i.test(html) || !/id="Grid"/i.test(html)) throw layout('listagem da pesquisa qualificada desconhecida');
    return { estado: 'SUCESSO', pedidos: lerListagemCE(html) };
  } finally {
    page.off?.('dialog', aoDialogo);
  }
}
