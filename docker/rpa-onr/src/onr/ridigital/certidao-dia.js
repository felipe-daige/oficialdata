import { CODIGO, FalhaRpa } from '../../erros.js';
import { urlDaPagina } from './paginas.js';

/**
 * Pedidos de certidão do DIA numa serventia, pela listagem "Meus pedidos" (`lstPedidos.aspx`). É o
 * que a §4.3 da spec dá para casar: o dia (1º bloco do Número Registral) e o CNS (3º bloco) — nem
 * matrícula nem município aparecem ali (F0, 2026-10-09). A lista vem do mais novo para o mais antigo
 * (#87 antes do #85), então os pedidos de hoje estão na página 1; se a página 1 inteira for de hoje e
 * houver mais páginas, a ausência não está provada e a leitura falha alto.
 */
const normal = (s) => String(s ?? '').normalize('NFD').replace(/[̀-ͯ]/g, '').toUpperCase().replace(/\s+/g, ' ').trim();
const layout = (m) => new FalhaRpa(CODIGO.FORMA_INESPERADA, `LAYOUT_DESCONHECIDO: ${m}`);

/** Hoje em America/Sao_Paulo, `AAAAMMDD` — o mesmo formato do 1º bloco do Número Registral. */
export const diaDeHoje = (agora = new Date()) =>
  agora.toLocaleDateString('sv-SE', { timeZone: 'America/Sao_Paulo' }).replace(/-/g, '');

export function protocolosDoDia({ tabelas, pagina, paginas }, { cns, dia }) {
  if (!/^\d{6}$/.test(String(cns ?? '')) || !/^\d{8}$/.test(String(dia ?? ''))) throw layout('CNS ou dia inválido');
  const grade = (tabelas ?? []).find((t) => t.id === 'Grid'
    && (t.linhas?.[0]?.celulas ?? []).some((c) => normal(c.texto) === 'NUMERO REGISTRAL'));
  if (!grade) throw layout('listagem sem a grade de pedidos');
  if (pagina !== 1 || !Number.isInteger(paginas) || paginas < 1) throw layout('paginação da listagem ilegível');
  const cabecalho = grade.linhas[0].celulas.map((c) => normal(c.texto));
  const col = { protocolo: cabecalho.indexOf('PROTOCOLO'), registral: cabecalho.indexOf('NUMERO REGISTRAL'), data: cabecalho.indexOf('DATA') };
  if (Object.values(col).some((n) => n < 0)) throw layout('colunas da listagem desconhecidas');
  const linhas = grade.linhas.slice(1).filter((l) => (l.celulas ?? []).length >= cabecalho.length).map((l) => {
    const c = l.celulas.map((x) => String(x.texto ?? '').trim());
    const data = c[col.data].match(/^(\d{2})\/(\d{2})\/(\d{4})/);
    return { protocolo: c[col.protocolo], blocos: c[col.registral].split('-'), dia: data ? `${data[3]}${data[2]}${data[1]}` : null };
  });
  if (linhas.some((l) => !/^P\d{11}D$/.test(l.protocolo) || l.dia === null)) throw layout('linha da listagem sem protocolo ou data');
  for (let i = 1; i < linhas.length; i += 1) {
    if (linhas[i].dia > linhas[i - 1].dia) throw layout('listagem fora da ordem do mais novo para o mais antigo');
  }
  if (paginas > 1 && (linhas.length === 0 || linhas.at(-1).dia >= dia)) throw layout('listagem do dia incompleta: mais de uma página de hoje');
  return linhas.filter((l) => l.blocos[0] === dia && l.blocos[2] === cns).map((l) => l.protocolo);
}

/** Roda na página: GET da listagem e as tabelas no formato do `extrairTabelas`, sem navegar a aba. */
async function lerLista({ url }) {
  let r;
  try { r = await fetch(url, { credentials: 'include', cache: 'no-store', signal: AbortSignal.timeout(25000) }); }
  catch { throw new Error('TIMEOUT na listagem do dia'); }
  if (!r.ok || new URL(r.url).origin !== 'https://ridigital.org.br' || /\/(Acesso|LoginGeral)\.aspx/i.test(r.url)) {
    throw new Error('SESSAO_EXPIRADA na listagem do dia');
  }
  const doc = new DOMParser().parseFromString(await r.text(), 'text/html');
  const limpo = (s) => String(s ?? '').replace(/\s+/g, ' ').trim();
  const pag = limpo(doc.body?.textContent).match(/P[áa]gina\s+(\d+)\s+de\s+(\d+)/i);
  return {
    tabelas: [...doc.querySelectorAll('table')].map((t) => ({ id: t.id || null,
      linhas: [...t.rows].map((tr) => ({ celulas: [...tr.cells].map((td) => ({ texto: limpo(td.textContent) })) })) })),
    pagina: pag ? Number(pag[1]) : null,
    paginas: pag ? Number(pag[2]) : null,
  };
}

export async function lerProtocolosDoDia(page, { cns, dia = diaDeHoje() }) {
  let lista;
  try { lista = await page.evaluate(lerLista, { url: urlDaPagina('certidao') }); }
  catch (e) {
    const m = String(e?.message ?? e);
    throw new FalhaRpa(/SESSAO_EXPIRADA/.test(m) ? CODIGO.SESSAO_EXPIRADA : CODIGO.TIMEOUT, m.slice(0, 160));
  }
  return protocolosDoDia(lista, { cns, dia });
}
