import { CODIGO, ESTADO, FalhaRpa } from '../../erros.js';
import { caiuNoLogin, urlDaPagina } from './paginas.js';
import { extrairTabelas } from './tabelas.js';
import { restaurarSessao } from './sessao.js';
import { prazoVm } from './vm-prazo.js';

const limpo = s => String(s ?? '').replace(/\s+/g, ' ').trim();
const chave = s => limpo(s).normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();

/** Grade real da conta PJ, 09/10/2026. Doc. Fiscais é recibo, jamais a matrícula. */
export function normalizarVm(tabelas) {
  const grade = tabelas.find(t => t.id === 'Grid');
  const nomes = grade?.linhas?.[0]?.celulas?.map(c => chave(c.texto)) ?? [];
  const campos = ['abrir mat.', 'protocolo', 'data', 'matricula/cnm', 'cartorio', 'valor total'];
  if (!campos.every(c => nomes.includes(c))) throw new FalhaRpa(CODIGO.FORMA_INESPERADA, 'LAYOUT_DESCONHECIDO: grade VM');
  return grade.linhas.slice(1).flatMap(({ celulas }) => {
    const campo = nome => limpo(celulas[nomes.indexOf(nome)]?.texto);
    const protocolo = campo('protocolo');
    if (!/^VM\d{6,}$/.test(protocolo)) return [];
    const acoes = celulas[nomes.indexOf('abrir mat.')]?.acoes ?? [];
    const id = acoes.map(a => String(a.atributos?.href ?? '').match(/^PedidoFinalizadoVM\.aspx\?idpedido=(\d+)&abrir=1&convenio=$/)?.[1]).find(Boolean);
    if (id) detalheVm(protocolo, id);
    return [{ numero_pedido: protocolo, protocolo, data: campo('data'), matricula: campo('matricula/cnm'),
      cartorio: campo('cartorio'), valor: campo('valor total'), status_origem: null,
      itens: id ? [{ anexo_id: id, nome: 'Visualização de matrícula', status_origem: null }] : [] }];
  });
}

/** VM não expõe id de anexo: identidade da ação btnPDF é o idpedido, conferido no protocolo. */
export function detalheVm(protocolo, anexoId) {
  if (!/^VM\d{6,}$/.test(protocolo) || !/^\d{6,}$/.test(anexoId)
    || BigInt(protocolo.slice(2)) !== BigInt(anexoId)) {
    throw new FalhaRpa(CODIGO.FORMA_INESPERADA, 'protocolo/anexo VM inválido ou divergente');
  }
  return `https://ridigital.org.br/VisualizarMatricula/PedidoFinalizadoVM.aspx?idpedido=${anexoId}&abrir=1&convenio=`;
}

// A grade VM não tem status. Ausência/transição nunca prova cancelamento de pedido pago.
export const estadoVm = () => 'PROCESSANDO';

export function filtrarJanelaVm(pedidos, { desde = null, ate = null } = {}) {
  const iso = s => {
    if (!/^\d{4}-\d{2}-\d{2}$/.test(s ?? '')) return false;
    const data = new Date(`${s}T12:00:00Z`);
    return Number.isFinite(data.getTime()) && data.toISOString().startsWith(s);
  };
  if ((desde && !iso(desde)) || (ate && !iso(ate)) || (desde && ate && desde > ate)) {
    throw new FalhaRpa(CODIGO.FORMA_INESPERADA, 'janela VM inválida');
  }
  if (!desde && !ate) return pedidos;
  return pedidos.filter(p => {
    const partes = p.data.match(/^(\d{2})\/(\d{2})\/(\d{4})(?:\s|$)/);
    const data = partes ? `${partes[3]}-${partes[2]}-${partes[1]}` : '';
    if (!iso(data)) throw new FalhaRpa(CODIGO.FORMA_INESPERADA, 'data VM desconhecida');
    return (!desde || data >= desde) && (!ate || data <= ate);
  });
}

/** Lista truncada nunca autoriza concluir que um ato ambíguo não foi protocolado. */
export async function lerPaginasVm(d) {
  const total = await d.total();
  if (!Number.isInteger(total) || total < 1 || total > 30 || await d.atual() !== 1) {
    throw new FalhaRpa(CODIGO.FORMA_INESPERADA, 'listagem VM incompleta: paginação');
  }
  const pedidos = [];
  for (let pagina = 1; pagina <= total; pagina++) {
    if (await d.atual() !== pagina || await d.total() !== total) {
      throw new FalhaRpa(CODIGO.FORMA_INESPERADA, 'listagem VM incompleta: página divergente');
    }
    pedidos.push(...await d.ler());
    if (pagina < total) await d.proxima(pagina);
  }
  return pedidos;
}

/**
 * A tela devolve o ÚLTIMO filtro da sessão (lote 975, 2026-10-16): sem reaplicar, a "lista completa"
 * saía filtrada pelo protocolo da busca anterior, o pedido protocolado minutos antes não aparecia e a
 * reconciliação declarou "nada protocolado" sobre um ato pago. Sempre aplica o filtro pedido (vazio =
 * todos) e confere na tela; filtro não aplicado nunca vira lista que prova ausência.
 */
export async function aplicarFiltroVm(d, protocolo = null) {
  const alvo = protocolo ?? '';
  const conferir = c => c && c.numero === alvo && c.matricula === '';
  if (!await d.campos()) throw new FalhaRpa(CODIGO.FORMA_INESPERADA, 'filtro da listagem VM ausente na tela');
  await d.filtrar(alvo);
  if (!conferir(await d.campos())) {
    throw new FalhaRpa(CODIGO.FORMA_INESPERADA, 'filtro da listagem VM não foi aplicado: a lista não prova ausência');
  }
}

/** Leitura nunca abre login nem descarta a sessão forte compartilhada com Pesquisa Prévia. */
export const restaurarSessaoVm = restaurarSessao;

export const listarVm = (page, filtro = {}) => prazoVm(() => lerListagemVm(page, filtro), 70000);

async function lerListagemVm(page, { protocolo = null, desde = null, ate = null } = {}) {
  const inicio = Date.now();
  await page.goto(urlDaPagina('vm'), { waitUntil: 'networkidle2', timeout: 60000 });
  if (caiuNoLogin(page.url())) throw new FalhaRpa(CODIGO.SESSAO_EXPIRADA, 'sessão VM expirada');
  if (protocolo && !/^VM\d{6,}$/.test(protocolo)) throw new FalhaRpa(CODIGO.FORMA_INESPERADA, 'protocolo VM inválido');
  await aplicarFiltroVm({
    campos: () => page.evaluate(() => {
      const numero = document.querySelector('#txtNumero');
      const matricula = document.querySelector('#txtMatriculaCNM');
      return numero ? { numero: numero.value.trim(), matricula: (matricula?.value ?? '').trim() } : null;
    }),
    filtrar: async valor => {
      await page.evaluate(v => {
        document.querySelector('#txtNumero').value = v;
        const matricula = document.querySelector('#txtMatriculaCNM');
        if (matricula) matricula.value = '';
      }, valor);
      await Promise.all([page.waitForNavigation({ waitUntil: 'networkidle2', timeout: 60000 }), page.click('#btnFiltrar2')]);
      if (caiuNoLogin(page.url())) throw new FalhaRpa(CODIGO.SESSAO_EXPIRADA, 'sessão VM expirada');
    },
  }, protocolo);
  const numero = id => page.$eval(id, el => Number(el.textContent.trim())).catch(() => NaN);
  const todos = await lerPaginasVm({
    total: () => numero('#lblTotalPages'), atual: () => numero('#lblCurrentPage'),
    ler: async () => normalizarVm(await page.evaluate(extrairTabelas)),
    proxima: async atual => {
      await page.click('#lbtnNextPage');
      await page.waitForFunction(n => Number(document.querySelector('#lblCurrentPage')?.textContent.trim()) === n + 1,
        { timeout: 60000 }, atual);
      if (caiuNoLogin(page.url())) throw new FalhaRpa(CODIGO.SESSAO_EXPIRADA, 'sessão VM expirada');
    },
  });
  const pedidos = filtrarJanelaVm(protocolo ? todos.filter(p => p.numero_pedido === protocolo) : todos, { desde, ate });
  return { estado: pedidos.length ? ESTADO.SUCESSO : ESTADO.VAZIO, servico: 'vm', pedidos, duracao_ms: Date.now() - inicio };
}
