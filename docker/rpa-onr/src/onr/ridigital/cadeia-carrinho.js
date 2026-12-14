import { mkdir, writeFile } from 'node:fs/promises';

import { CODIGO, FalhaRpa } from '../../erros.js';
import { matriculaCertidao } from './certidao-ato.js';
import { EVIDENCIA_CADEIA } from './cadeia-pedido.js';
import { layout, normal, texto } from './certidao-formulario.js';
import { filtrarPorNumero } from './listagem.js';
import { caiuNoLogin, urlDaPagina } from './paginas.js';
import { redigir } from './redigir.js';

/**
 * Orçamento do cartório, lido no carrinho que "Gerar Pagamento" abre. O único evento que este módulo
 * aciona é o `bt_gerarPagamento` da linha do próprio pedido — medido UMA vez sem débito (23/11/2026),
 * por isso os créditos são conferidos antes e depois. `btnConcluir` nunca é tocado aqui.
 */
export const URL_CARRINHO = /^https:\/\/ridigital\.org\.br\/CertidaoDigital\/lstSolicitacoes\.aspx\?/i;
const centavos = (s) => {
  const m = String(s ?? '').trim().match(/^(\d{1,3}(?:\.\d{3})*|\d+),(\d{2})(?:00)?$/);
  return m ? Number(m[1].replace(/\./g, '')) * 100 + Number(m[2]) : NaN;
};
const oculto = (h, nome) => h.match(new RegExp(`<input[^>]*name="${nome}"[^>]*value="([^"]*)"`, 'i'))?.[1] ?? '';
const celulas = (tr) => [...tr.matchAll(/<t[dh][^>]*>([\s\S]*?)<\/t[dh]>/gi)].map((c) => texto(c[1]));
const linhasDaGrade = (h) => {
  const i = h.search(/<table[^>]*\bid="Grid"/i);
  return i < 0 ? null : [...h.slice(i, h.indexOf('</table>', i)).matchAll(/<tr[^>]*>([\s\S]*?)<\/tr>/gi)].map((m) => m[1]);
};

export function creditosDaListagem(html) {
  const m = texto(html).match(/Cr[ée]ditos:?\s*R\$\s*(\d{1,3}(?:\.\d{3})*,\d{2}|\d+,\d{2})/i);
  return m ? centavos(m[1]) / 100 : null;
}

/** Estado do pedido na listagem. Zero ou duas linhas, ou status fora do mapa, nunca libera o botão. */
export function linhaDoPedido(html, protocolo) {
  const achadas = (linhasDaGrade(String(html ?? '')) ?? []).map((tr) => ({ tr, c: celulas(tr) })).filter((l) => l.c.includes(protocolo));
  const nada = (estado, status) => ({ estado, status, botao: null });
  if (achadas.length !== 1) return nada('DESCONHECIDO', `${achadas.length} linhas`);
  const [{ tr, c }] = achadas;
  const status = c[c.indexOf(protocolo) + 3] ?? '';
  const s = normal(status);
  if (s === 'INFORMAR VALOR DOS EMOLUMENTOS') return nada('AGUARDANDO_CARTORIO', status);
  if (s.startsWith('CANCELAD')) return nada('CANCELADO', status);
  const botoes = [...tr.matchAll(/id="(Grid__ctl\d+_bt_gerarPagamento)"/g)].map((m) => m[1]);
  if (s !== 'AGUARDANDO PAGAMENTO' || botoes.length !== 1) return nada('DESCONHECIDO', status);
  return { estado: 'ORCADO', status, botao: botoes[0] };
}

export function lerCarrinho(html) {
  const h = String(html ?? '');
  const pedido = h.match(/id="lblNumeroPedido"[^>]*>\s*(P\d{11}D)\s*</)?.[1];
  const linhas = linhasDaGrade(h);
  if (!pedido || !linhas) throw layout('carrinho sem pedido ou grade');
  const cab = celulas(linhas.shift() ?? '').map(normal);
  const idx = ['PROTOCOLO', 'QTD', 'NUMERO', 'VALOR'].map((n) => cab.indexOf(n));
  if (idx.some((n) => n < 0)) throw layout('carrinho com colunas desconhecidas');
  const itens = linhas.map(celulas).filter((c) => c.some(Boolean)).map((c) => {
    const valor = centavos(c[idx[3]]);
    if (!Number.isFinite(valor)) throw layout('valor do carrinho ilegível');
    return { protocolo: c[idx[0]], qtd: Number(c[idx[1]]), numero: c[idx[2]], valor: valor / 100 };
  });
  const informado = centavos(oculto(h, 'hvlCustasInformadas'));
  const d = oculto(h, 'hvlDataCustasInformadas').match(/^(\d{2})\/(\d{2})\/(\d{4}) (\d{2}:\d{2}:\d{2})$/);
  if (!Number.isFinite(informado) || !d) throw layout('custas informadas ilegíveis');
  return { pedido, valor_informado: informado / 100, orcado_em: `${d[3]}-${d[2]}-${d[1]}T${d[4]}-03:00`, itens };
}

/** O carrinho tem de ser SÓ este pedido: item a mais, matrícula ou valor diferente param tudo. */
export function conferirCarrinho(c, { protocolo, matricula }) {
  const erro = (m) => new FalhaRpa(CODIGO.FORMA_INESPERADA, `CARRINHO_DIVERGENTE: ${m}`);
  if (c.pedido !== protocolo) throw erro('outro pedido');
  if (c.itens.length !== 1 || c.itens[0].qtd !== 1 || !/^S\d{11}D$/.test(c.itens[0].protocolo)) throw erro(`${c.itens.length} itens`);
  if (matriculaCertidao(c.itens[0].numero) !== matriculaCertidao(matricula)) throw erro('outra matrícula');
  if (Math.round(c.itens[0].valor * 100) !== Math.round(c.valor_informado * 100) || c.valor_informado <= 0) throw erro('valores não conferem');
  return { valor: c.valor_informado, orcado_em: c.orcado_em, solicitacao: c.itens[0].protocolo };
}

const abrirListagem = async (page) => {
  await page.goto(urlDaPagina('certidao'), { waitUntil: 'networkidle2', timeout: 60000 });
  if (caiuNoLogin(page.url())) throw new FalhaRpa(CODIGO.SESSAO_EXPIRADA, 'a listagem de certidões mandou para o login');
  return page.content();
};

/** O que o campo "Protocolo P:" (`txtNumero`) da listagem traz: o portal guarda o último filtro na sessão. */
export function filtroDaListagem(html) {
  const campo = String(html ?? '').match(/<input\b[^>]*\bname="txtNumero"[^>]*>/i)?.[0] ?? '';
  return (campo.match(/\bvalue="([^"]*)"/i)?.[1] ?? '').trim().toUpperCase();
}

/**
 * A listagem com o pedido, filtrada pelo protocolo. A página padrão não serve: ela reabre com o último
 * filtro da sessão (o do inteiro teor, que filtra pelo próprio protocolo) e é paginada. Foi o pedido 181
 * (Limeira, 08 a 10/12/2026): 126 leituras com "0 linhas" e o orçamento do cartório sem ser lido.
 * Filtro que não pegou é falha de layout, nunca "pedido sumiu".
 */
const abrirListagemDoPedido = async (page, protocolo) => {
  await abrirListagem(page);
  await filtrarPorNumero(page, protocolo, { inicio: Date.now(), orcamento: 60000 });
  const html = await page.content();
  if (filtroDaListagem(html) !== protocolo) throw layout('o filtro por protocolo não pegou na listagem');
  return html;
};

/** Da listagem ao carrinho do pedido, com a evidência redigida em disco. Só clica em Gerar Pagamento. */
export async function abrirCarrinho(page, { protocolo, matricula }) {
  if (!/^P\d{11}D$/.test(protocolo ?? '')) throw layout('protocolo inválido');
  const lista = await abrirListagemDoPedido(page, protocolo);
  const linha = linhaDoPedido(lista, protocolo);
  const creditos = creditosDaListagem(lista);
  if (linha.estado !== 'ORCADO') return { estado: linha.estado, status: linha.status };
  const navegou = page.waitForNavigation({ waitUntil: 'networkidle2', timeout: 45000 });
  await Promise.all([navegou, page.evaluate((id) => document.getElementById(id).click(), linha.botao)]);
  if (!URL_CARRINHO.test(page.url())) throw layout('Gerar Pagamento não abriu o carrinho');
  const html = await page.content();
  await mkdir(EVIDENCIA_CADEIA, { recursive: true });
  await writeFile(`${EVIDENCIA_CADEIA}/cadeia-${protocolo}-carrinho.html`, redigir(html), { mode: 0o600 });
  return { estado: 'ORCADO', creditos, ...conferirCarrinho(lerCarrinho(html), { protocolo, matricula }) };
}

export async function orcamentoCadeia(page, alvo) {
  const r = await abrirCarrinho(page, alvo);
  if (r.estado !== 'ORCADO') return r;
  const depois = creditosDaListagem(await abrirListagem(page));
  if (r.creditos === null || depois !== r.creditos) {
    return { estado: 'DESCONHECIDO', status: 'créditos mudaram durante a leitura', creditos_antes: r.creditos, creditos_depois: depois };
  }
  return { estado: 'ORCADO', valor: r.valor, orcado_em: r.orcado_em, solicitacao: r.solicitacao, creditos_antes: r.creditos, creditos_depois: depois };
}
