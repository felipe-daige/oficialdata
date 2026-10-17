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
  const dados = grade.linhas.slice(1).filter((l) => (l.celulas ?? []).length >= 2);
  if (dados.some(l => l.celulas.length !== cabecalho.length)) throw layout('linha da listagem lida parcialmente');
  const linhas = dados.map((l) => {
    const c = l.celulas.map((x) => String(x.texto ?? '').trim());
    const data = c[col.data].match(/^(\d{2})\/(\d{2})\/(\d{4})/);
    return { protocolo: c[col.protocolo], blocos: c[col.registral].split('-'), dia: data ? `${data[3]}${data[2]}${data[1]}` : null };
  });
  if (linhas.some((l) => !/^P\d{11}D$/.test(l.protocolo) || l.dia === null
    || l.blocos.length < 3 || !/^\d{8}$/.test(l.blocos[0]) || !/^\d{6}$/.test(l.blocos[2]))) throw layout('linha da listagem sem protocolo, CNS ou data');
  if (new Set(linhas.map(l => l.protocolo)).size !== linhas.length) throw layout('protocolo repetido na listagem');
  for (let i = 1; i < linhas.length; i += 1) {
    if (linhas[i].dia > linhas[i - 1].dia) throw layout('listagem fora da ordem do mais novo para o mais antigo');
  }
  if (paginas > 1 && (linhas.length === 0 || linhas.at(-1).dia >= dia)) throw layout('listagem do dia incompleta: mais de uma página de hoje');
  return linhas.filter((l) => l.blocos[0] === dia && l.blocos[2] === cns).map((l) => l.protocolo);
}

/** Roda na página. Contrato dos controles conferido no HTML salvo de 09/10/2026. Só POSTs de leitura. */
export async function lerListaCertidaoCompleta({ url }) {
  const inicio = Date.now();
  const limpo = (s) => String(s ?? '').replace(/\s+/g, ' ').trim();
  const falhar = m => { throw new Error(`LAYOUT_DESCONHECIDO: ${m}`); };
  const ler = async (u, opcoes = {}) => {
    const restante = 35000 - (Date.now() - inicio);
    if (restante <= 0) throw new Error('TIMEOUT na listagem completa');
    const r = await fetch(u, { credentials: 'include', cache: 'no-store', signal: AbortSignal.timeout(Math.min(restante, 25000)), ...opcoes });
    if (!r.ok || new URL(r.url).origin !== 'https://ridigital.org.br' || /\/(Acesso|LoginGeral)\.aspx/i.test(r.url)) throw new Error('SESSAO_EXPIRADA na listagem');
    return new DOMParser().parseFromString(await r.text(), 'text/html');
  };
  const filtros = { txtNumero: '', txtProtocoloS: '', txtProtocoloNS: '', dpdMensagens: '0', dpdStatus: '0', ddlTipoCE: 'Todos', ddlStatus: 'Todos' };
  const campos = (doc) => {
    const form = doc.querySelector('#Form1');
    if (!form || new URL(form.getAttribute('action') || url, url).href !== url) falhar('formulário da lista ausente ou ação mudou');
    const p = new URLSearchParams();
    for (const e of form.querySelectorAll('input[name], select[name]')) {
      const tipo = (e.getAttribute('type') ?? '').toLowerCase();
      if (['submit', 'image', 'button', 'reset', 'file'].includes(tipo) || (['checkbox', 'radio'].includes(tipo) && !e.hasAttribute('checked'))) continue;
      p.set(e.getAttribute('name'), e.tagName === 'SELECT'
        ? (e.querySelector('option[selected]') ?? e.querySelector('option'))?.getAttribute('value') ?? '' : e.getAttribute('value') ?? '');
    }
    for (const [k, v] of Object.entries(filtros)) {
      const e = doc.getElementById(k);
      if (!e || (e.tagName === 'SELECT' && ![...e.querySelectorAll('option')].some(o => o.getAttribute('value') === v))) falhar(`filtro ${k} mudou`);
      p.set(k, v);
    }
    p.set('__EVENTTARGET', ''); p.set('__EVENTARGUMENT', '');
    return p;
  };
  let doc = await ler(url);
  // A própria tela invalida o cache por este endpoint quando seus filtros mudam.
  await ler(`${url}/InvalidateMyLastListCache`, { method: 'POST', headers: { 'Content-Type': 'application/json; charset=utf-8' }, body: '{}' });
  const p = campos(doc);
  if (!doc.getElementById('btnFiltrar')) falhar('botão de filtro ausente');
  p.set('btnFiltrar', doc.getElementById('btnFiltrar').getAttribute('value') ?? ' Filtrar ');
  p.set('HpgGrid', '1');
  const post = body => ler(url, { method: 'POST', headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body });
  doc = await post(p);
  const tabelas = [];
  let totalPaginas = null;
  let totalItens = null;
  for (let pagina = 1; pagina <= 100; pagina += 1) {
    const atuais = campos(doc);
    for (const [k, v] of Object.entries(filtros)) {
      const e = doc.getElementById(k);
      const atual = e.tagName === 'SELECT' ? (e.querySelector('option[selected]') ?? e.querySelector('option'))?.getAttribute('value') ?? '' : e.getAttribute('value') ?? '';
      if (atual !== v) falhar('filtro não foi aplicado');
    }
    const atual = Number(limpo(doc.getElementById('lblCurrentPage')?.textContent));
    const paginas = Number(limpo(doc.getElementById('lblTotalPages')?.textContent));
    const itens = Number(limpo(doc.getElementById('lblTotalRegistros')?.textContent).match(/^(\d+)\s+Iten[st]?/i)?.[1]);
    if (atual !== pagina || !Number.isInteger(paginas) || paginas < pagina || paginas > 100 || !Number.isInteger(itens)) falhar('paginação ilegível');
    totalPaginas ??= paginas; totalItens ??= itens;
    if (totalPaginas !== paginas || totalItens !== itens) falhar('lista mudou durante a paginação');
    const grid = doc.getElementById('Grid');
    if (!grid) falhar('grade ausente');
    tabelas.push({ id: 'Grid', linhas: [...grid.rows].map(tr => ({ celulas: [...tr.cells].map(td => ({ texto: limpo(td.textContent) })) })) });
    if (pagina === paginas) break;
    const next = doc.getElementById('lbtnNextPage');
    if (!next || next.hasAttribute('disabled')) falhar('próxima página ausente');
    atuais.set('lbtnNextPage.x', '1'); atuais.set('lbtnNextPage.y', '1');
    doc = await post(atuais);
  }
  const linhas = tabelas.flatMap((t, i) => i === 0 ? t.linhas : t.linhas.slice(1));
  if (linhas.slice(1).filter(l => l.celulas.length >= 2).length !== totalItens) falhar('contagem da lista incompleta');
  return { tabelas: [{ id: 'Grid', linhas }], pagina: 1, paginas: 1 };
}

export async function lerProtocolosDoDia(page, { cns, dia = diaDeHoje() }) {
  let lista;
  try { lista = await page.evaluate(lerListaCertidaoCompleta, { url: urlDaPagina('certidao') }); }
  catch (e) {
    const m = String(e?.message ?? e);
    throw new FalhaRpa(/SESSAO_EXPIRADA/.test(m) ? CODIGO.SESSAO_EXPIRADA : /LAYOUT_DESCONHECIDO/.test(m) ? CODIGO.FORMA_INESPERADA : CODIGO.TIMEOUT, m.slice(0, 160));
  }
  return protocolosDoDia(lista, { cns, dia });
}
