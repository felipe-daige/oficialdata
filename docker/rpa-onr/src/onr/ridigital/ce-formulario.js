import { CODIGO, FalhaRpa } from '../../erros.js';
import { layout, mesmaCidade, reais, texto } from './certidao-formulario.js';
import { URL_CE, executarPasso, passoProibido, travarAtoPago } from './ce-medir.js';
import { caiuNoLogin } from './paginas.js';

/**
 * Cotação da Pesquisa Qualificada (`/CE/`), R$ 0. Medido logado em 01/12/2026 (SP e MS).
 *
 * A grade de cartórios NÃO traz CNS nem código: a identidade é cidade + ordinal ("01º Cartório"). O preço
 * por cartório é `intValorPesquisa` (script) + o ISS da linha (`data-iss`), e essa soma é o número da
 * tabela pública do ONR. Tudo aqui é passos 1 a 3; nenhum toca no CPF, e a trava de rede fica ligada.
 */

/** Portão do ato pago, lido a cada chamada. Desligado por padrão. */
export const cePermitido = () => (process.env.RPA_ONR_CE_PERMITIR ?? 'false').toLowerCase() === 'true';

const centavos = (n) => Math.round(n * 100);

export function lerCidadesCE(html) {
  const h = String(html ?? '');
  const cidades = [...h.matchAll(/<input id="(GridCidades__ctl\d+_chkCidade)"[^>]*>\s*<\/td>\s*<td[^>]*>([^<]*)<\/td>/g)]
    .map(([, id, nome]) => ({ id, nome: texto(nome) })).filter((c) => c.nome !== '');
  if (cidades.length === 0) throw layout('grade de cidades ausente');
  return cidades;
}

export function cidadeCE(lista, municipio) {
  const achadas = lista.filter((c) => mesmaCidade(c.nome, municipio));
  if (achadas.length !== 1) throw layout(`cidade ${achadas.length === 0 ? 'ausente' : 'ambígua'} na lista`);
  return achadas[0];
}

export function lerCartoriosCE(html) {
  const h = String(html ?? '');
  const valor = Number((h.match(/var intValorPesquisa = ([\d.]+);/) ?? [])[1]);
  const linhas = [...h.matchAll(/<tr class="grid2_item[^"]*">([\s\S]*?)<\/tr>/g)].map((m) => m[1]).filter((l) => l.includes('chkCartorio'));
  if (linhas.length === 0 || !(valor > 0)) throw layout('grade de cartórios ou valor unitário ausente');

  return linhas.map((linha) => {
    const id = (linha.match(/id="(gridCartorios__ctl\d+_chkCartorio)"/) ?? [])[1];
    const issBruto = (linha.match(/data-iss="([^"]*)"/) ?? [])[1];
    const celulas = [...linha.matchAll(/<td[^>]*>([\s\S]*?)<\/td>/g)].map(([, c]) => texto(c));
    const [, cidade, nome, valorTela] = celulas;
    const numero = Number((String(nome ?? '').match(/^(\d{1,2})\D*Cart/i) ?? [])[1]);
    const iss = issBruto !== undefined && issBruto.trim() !== '' ? Number(issBruto) : NaN;
    const preco = reais(String(valorTela ?? '').replace(/\s+/g, ' ').trim());
    if (!id || !cidade || !Number.isInteger(numero) || numero < 1 || !Number.isFinite(iss) || iss < 0
      || !(preco > 0) || centavos(preco) !== centavos(valor)) {
      throw layout('linha de cartório ilegível');
    }
    return { id, cidade, numero, nome, valor: preco, iss, total: (centavos(preco) + centavos(iss)) / 100 };
  });
}

/** `pedidos` são os ordinais ("1", "03"). Faltou, repetiu ou a lista tem dois iguais: recusa o pedido INTEIRO. */
export function escolherCartoriosCE(lista, municipio, pedidos) {
  const numeros = (pedidos ?? []).map((p) => Number(String(p).trim()));
  if (numeros.length === 0 || numeros.some((n) => !Number.isInteger(n) || n < 1)) throw layout('nenhum cartório válido pedido');
  if (new Set(numeros).size !== numeros.length) throw layout('cartório repetido no pedido');

  const daCidade = lista.filter((c) => mesmaCidade(c.cidade, municipio));
  const escolhidos = numeros.map((n) => {
    const achados = daCidade.filter((c) => c.numero === n);
    if (achados.length > 1) throw layout(`cartório ${n} duplicado na lista`);
    if (achados.length === 0) throw layout(`cartório ${n} ausente na cidade`);
    return achados[0];
  });
  return { escolhidos, total: escolhidos.reduce((t, c) => t + centavos(c.total), 0) / 100 };
}

/** O total que a tela do CPF mostra (`15.24`): a segunda fonte do mesmo número, vinda do servidor. */
export function totalNaTelaCE(html) {
  const m = String(html ?? '').match(/id="hdValorTotalPesquisa"[^>]*value="([\d.]+)"/);
  const total = m ? Number(m[1]) : NaN;
  if (!(total > 0)) throw layout('total da pesquisa ausente na tela do CPF');
  return total;
}

/** Saldo de créditos do ONR mostrado no topo, ou null. Nunca cobra, nunca decide nada sozinho. */
export function saldoCE(html) {
  const m = String(html ?? '').match(/<span id="lblCreditos"[^>]*>\s*([\d.]+,\d{2})/);
  return m ? Number(m[1].replace(/\./g, '').replace(',', '.')) : null;
}

/**
 * Passos 1 a 3: cidade, aceite, cartórios e o total do servidor. Devolve a cotação e a página na tela do
 * CPF, SEM mexer nela. Qualquer divergência interrompe antes de qualquer coisa paga.
 */
export async function prepararCE(page, { uf, municipio, cartorios }, { travar = travarAtoPago, passo = executarPasso } = {}) {
  const andar = async (p) => {
    if (passoProibido(p)) throw new FalhaRpa(CODIGO.FORMA_INESPERADA, `PASSO_PROIBIDO: ${JSON.stringify(p)}`);
    await passo(page, p);
  };
  const url = URL_CE(uf);
  const abortadas = await travar(page);
  await page.goto(url, { waitUntil: 'domcontentloaded', timeout: 60000 });
  if (caiuNoLogin(page.url())) throw new FalhaRpa(CODIGO.SESSAO_EXPIRADA, 'a pesquisa qualificada mandou para o login');

  const cidade = cidadeCE(lerCidadesCE(await page.content()), municipio);
  await andar({ acao: 'marcar', seletor: `#${cidade.id}` });
  await andar({ acao: 'marcar', seletor: '#chkHabilitar' });
  await andar({ acao: 'clicar', seletor: '#btnProsseguirCidades' });

  const lista = lerCartoriosCE(await page.content());
  const { escolhidos, total } = escolherCartoriosCE(lista, municipio, cartorios);
  const saldo = saldoCE(await page.content());
  for (const c of escolhidos) await andar({ acao: 'marcar', seletor: `#${c.id}` });
  await andar({ acao: 'clicar', seletor: '#btnProsseguirCartorios' });

  const naTela = totalNaTelaCE(await page.content());
  if (centavos(naTela) !== centavos(total)) throw layout(`total da tela (${naTela}) diferente da soma (${total})`);
  if (abortadas().length > 0) throw new FalhaRpa(CODIGO.FORMA_INESPERADA, `ato pago tentado durante a cotação: ${abortadas()[0]}`);
  return {
    estado: 'SUCESSO', total, saldo,
    cartorios: escolhidos.map(({ cidade: c, numero, nome, valor, iss, total: t }) => ({ cidade: c, numero, nome, valor, iss, total: t })),
  };
}
