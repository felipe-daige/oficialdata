import { createHash } from 'node:crypto';
import { mkdir, writeFile } from 'node:fs/promises';

import { config } from '../../config.js';
import { CODIGO, FalhaRpa } from '../../erros.js';
import { diaDeHoje } from './certidao-dia.js';
import { layout, mesmaCidade, normal, reais, semCapital } from './certidao-formulario.js';
import { caiuNoLogin } from './paginas.js';
import { redigir } from './redigir.js';
import { estadoPedidosVm } from './vm-estado.js';
import { prazoVm } from './vm-prazo.js';

/**
 * Monitor Registral (RI Digital): vigia UMA matrícula por 30 dias ou até a primeira ocorrência (registro ou
 * averbação). Medido em 03/12/2026, R$ 0, logado: o mapa `MR/MapaMR.aspx` liga 15 UFs direto a
 * `frmSolicitacaoMR.aspx?UF=<id>&convenio=0` (a lista de celular usa `convenio=1`, que pede outro login: nunca).
 * Formulário: `dpdCidade` (postback) → `dpdCartorio` → `txtMatricula` → `btnGerar` ("Prosseguir") → confirmação com
 * "Emolumentos ao cartório + ISS: R$ X" e o botão `btnConcluir` ("Concluir Pedido"), o ATO PAGO. Sem captcha.
 * 1º RI de Florianópolis: R$ 70,40 (igual à tabela pública). As datas o servidor fixa em 30 dias.
 *
 * O que vem depois do "Concluir" nunca foi visto com dinheiro: a tela e a listagem com linha são a prova do
 * primeiro pedido real. Por isso o protocolo é procurado no HTML e, sem ele, o resultado é AMBIGUO e a
 * reconciliação lê a listagem `MR/ListagemPedidosMR.aspx`.
 */
export const UFS_MR = Object.freeze({
  DF: 7, ES: 8, MG: 11, MS: 12, MT: 13, PA: 14, PB: 15, PI: 17, PR: 18, RJ: 19, RO: 21, RS: 23, SC: 24, SE: 25, SP: 26,
});
export const RAIZ_MR = '/estado/onr/mr/pedidos';
export const PASTA_MR = '/dados/app/private/rpa/ridigital/mr';
export const URL_LISTAGEM_MR = 'https://ridigital.org.br/MR/ListagemPedidosMR.aspx?convenio=0';
export const urlFormularioMR = (uf) => `https://ridigital.org.br/MR/frmSolicitacaoMR.aspx?UF=${UFS_MR[uf]}&convenio=0`;
/** Portão do ATO PAGO. Desligado por padrão: o preparo (R$ 0) funciona sem ele. */
export const mrPermitido = () => process.env.RPA_ONR_MR_PERMITIR === 'true';

const CHAVE = /^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/i;
const PROTOCOLO = /^[A-Z]{0,3}\d{5,15}$/;
const sha = (v) => createHash('sha256').update(JSON.stringify(v)).digest('hex');
const texto = (html) => String(html ?? '').replace(/<script[\s\S]*?<\/script>|<style[\s\S]*?<\/style>/gi, ' ').replace(/<[^>]+>/g, ' ')
  .replace(/&nbsp;/g, ' ').replace(/&#(\d+);/g, (_, n) => String.fromCharCode(Number(n))).replace(/&ordm;/g, 'º').replace(/\s+/g, ' ').trim();
const antes = (motivo) => Object.assign(new Error(motivo), { antesDoClique: true });

/** Alvo limpo ou `null`. Matrícula: só dígitos (pontos e espaços de quem digita saem), 1 a 9 dígitos. */
export function validarAlvoMR(a) {
  const uf = normal(a?.uf);
  const municipio = String(a?.municipio ?? '').trim();
  const cartorio = Number(String(a?.cartorio ?? '').trim());
  const bruta = String(a?.matricula ?? '').trim();
  if (!Object.hasOwn(UFS_MR, uf) || !municipio || !Number.isInteger(cartorio) || cartorio < 1 || cartorio > 99
    || !/^\d[\d.\s]*$/.test(bruta)) return null;
  const matricula = String(Number(bruta.replace(/\D/g, '')));
  if (!/^\d{1,9}$/.test(matricula) || matricula === '0') return null;
  return { uf, municipio, cartorio, matricula };
}

/** A tela de confirmação, lida do HTML. Sem o "Concluir Pedido" ou sem valor, não é a tela esperada. */
export function lerConfirmacaoMR(html) {
  const h = String(html ?? '');
  if (!/name="btnConcluir"/.test(h)) throw layout('confirmação do monitor sem o botão Concluir');
  const t = texto(h);
  const m = t.match(/Matr[íi]cula\s+(\S+)\s+Cart[óo]rio\s+(\d{1,2})\s*[º°]?\s+Cidade\s+(.+?)\s+Data In[íi]cio\s+(\d{2}\/\d{2}\/\d{4})\s+Data T[ée]rmino\s+(\d{2}\/\d{2}\/\d{4})/i);
  const v = t.match(/Emolumentos ao cart[óo]rio \+ ISS\*?:\s*R\$\s*([\d.]+,\d{2})/i);
  if (!m || !v) throw layout('confirmação do monitor ilegível');
  const saldo = t.match(/Cr[ée]ditos RI Digital\s*R\$\s*([\d.]+,\d{2})/i)?.[1];
  // `reais` lê "R$ 70,40" (com o símbolo) e devolve NaN sem ele.
  const valor = reais(`R$ ${v[1]}`);
  const credito = saldo ? reais(`R$ ${saldo}`) : NaN;
  return { matricula: m[1], cartorio: Number(m[2]), cidade: m[3], inicio: m[4], termino: m[5], valor: Number.isFinite(valor) ? valor : null,
    saldo: Number.isFinite(credito) ? credito : null };
}

/** A confirmação é deste pedido? Matrícula, cartório e cidade conferidos; valor positivo. */
export function validarConfirmacaoMR(tela, v) {
  if (String(Number(String(tela.matricula).replace(/\D/g, ''))) !== v.matricula) throw layout('matrícula divergente na confirmação do monitor');
  if (tela.cartorio !== v.cartorio) throw layout('cartório divergente na confirmação do monitor');
  if (!mesmaCidade(tela.cidade, v.municipio)) throw layout('cidade divergente na confirmação do monitor');
  if (!(tela.valor > 0)) throw layout('valor do monitor ausente');
  return { valor: tela.valor, inicio: tela.inicio, termino: tela.termino, saldo: tela.saldo };
}

/** Protocolo do pedido na tela depois do "Concluir", se ela o mostrar (formato não medido: aceita só o inequívoco). */
export function lerProtocoloMR(html) {
  const t = texto(html);
  const achado = t.match(/(?:Protocolo|N[ºo°] do pedido|Pedido)\s*(?:n[ºo°])?\s*[:\-]?\s*([A-Z]{0,3}\d{5,15})\b/i)?.[1]?.toUpperCase();
  return achado && PROTOCOLO.test(achado) ? achado : null;
}

const comNavegacao = async (page, acao, timeout = 30000) => {
  const [r] = await Promise.all([page.waitForNavigation({ waitUntil: 'domcontentloaded', timeout }).catch(() => null), acao()]);
  await new Promise((ok) => setTimeout(ok, 600));
  return r;
};

/**
 * R$ 0: anda até a confirmação e confere a tela. Fica nela (o pedido pago clica dali).
 * `CIDADE_INDISPONIVEL`/`CARTORIO_INDISPONIVEL` são respostas: o serviço não cobre aquele ponto.
 */
export async function prepararMR(page, alvo) {
  const v = validarAlvoMR(alvo);
  if (!v) return { estado: 'PEDIDO_INVALIDO' };
  await page.goto(urlFormularioMR(v.uf), { waitUntil: 'domcontentloaded', timeout: 60000 });
  if (caiuNoLogin(page.url())) throw new FalhaRpa(CODIGO.SESSAO_EXPIRADA, 'monitor registral mandou para o login');
  const cidades = await page.$$eval('#dpdCidade option', (os) => os.map((o) => [o.value, o.textContent.trim()])).catch(() => null);
  if (!cidades) throw layout('formulário do monitor sem a lista de cidades');
  const exata = cidades.filter(([valor, nome]) => valor && normal(nome) === normal(v.municipio));
  const candidatas = exata.length ? exata : cidades.filter(([valor, nome]) => valor && semCapital(nome) === semCapital(v.municipio));
  const unicas = [...new Map(candidatas).keys()];
  if (unicas.length === 0) return { estado: 'CIDADE_INDISPONIVEL' };
  if (unicas.length > 1) throw layout('cidade ambígua no monitor');
  await comNavegacao(page, () => page.select('#dpdCidade', unicas[0]));
  const cartorios = await page.$$eval('#dpdCartorio option', (os) => os.map((o) => [o.value, o.textContent.trim()])).catch(() => []);
  const alvoCartorio = cartorios.filter(([valor, nome]) => valor && Number(nome.match(/^(\d{1,2})\s*[º°]/)?.[1]) === v.cartorio);
  if (alvoCartorio.length === 0) return { estado: 'CARTORIO_INDISPONIVEL' };
  if (alvoCartorio.length > 1) throw layout('cartório ambíguo no monitor');
  await page.select('#dpdCartorio', alvoCartorio[0][0]);
  await new Promise((ok) => setTimeout(ok, 400));
  await page.$eval('#txtMatricula', (el, m) => { el.value = m; }, v.matricula);
  await comNavegacao(page, () => page.click('#btnGerar'));
  const html = await page.content();
  const valores = validarConfirmacaoMR(lerConfirmacaoMR(html), v);
  return { estado: 'SUCESSO', ...valores, uf: v.uf, cartorio: v.cartorio, matricula: v.matricula };
}

async function guardarEvidencia(chave, html, avisos = []) {
  await mkdir(PASTA_MR, { recursive: true });
  await writeFile(`${PASTA_MR}/pedido-${chave}.html`, `${redigir(html)}\n<!-- avisos: ${redigir(JSON.stringify(avisos))} -->`, { mode: 0o600 });
}

/** O clique pago, sobre a confirmação que o `prepararMR` deixou na tela. Depois dele, toda dúvida é AMBIGUO. */
export async function protocolarMR(page, alvo, { guardar = guardarEvidencia, registrar = async () => {} } = {}) {
  const avisos = [];
  const aoDialogo = (d) => { avisos.push(String(d.message?.() ?? '').slice(0, 200)); d.dismiss?.().catch?.(() => {}); };
  page.on('dialog', aoDialogo);
  try {
    const rotulo = await page.$eval('#btnConcluir', (el) => (el.value || '').trim()).catch(() => null);
    if (!/^Concluir Pedido$/i.test(rotulo ?? '')) throw antes('a tela não é a confirmação do monitor');
    let guardou = false;
    try {
      await comNavegacao(page, () => page.click('#btnConcluir'), 60000);
      const html = await page.content();
      const protocolo = lerProtocoloMR(html);
      if (protocolo) await registrar({ protocolo });
      await guardar(alvo.chave_idempotencia, html, avisos);
      guardou = true;
      return { protocolo, avisos };
    } catch (e) {
      if (!guardou) {
        try { await guardar(alvo.chave_idempotencia, await page.content(), [...avisos, `falha: ${String(e?.message ?? e).slice(0, 120)}`]); } catch { /* sem tela */ }
      }
      throw e;
    }
  } finally {
    page.off('dialog', aoDialogo);
  }
}

/** Fronteira testável: validação, cotação, portão, teto, saldo e intenção durável ANTES do clique. */
export async function executarPedidoMR(alvo, d) {
  const chave = String(alvo?.chave_idempotencia ?? '');
  const v = validarAlvoMR(alvo);
  const autorizado = Number(alvo?.valor_autorizado);
  if (!CHAVE.test(chave) || !v || !Number.isFinite(autorizado) || !(autorizado > 0)) return { estado: 'PEDIDO_INVALIDO' };
  const limite = Number.isFinite(d.valorMaximo) ? Math.min(autorizado, d.valorMaximo) : autorizado;
  const identidade = sha([v.uf, semCapital(v.municipio), v.cartorio, v.matricula]);
  const existente = await d.ler(chave);
  if (existente) {
    if (existente.identidade !== identidade) return { estado: 'CHAVE_DIVERGENTE' };
    return { ...existente, estado: existente.estado === 'PROTOCOLADO' ? 'JA_EXISTE' : existente.estado };
  }
  if (!d.permitir) return { estado: 'PROTOCOLO_DESLIGADO' };

  let cotacao;
  try { cotacao = await d.preparar(v); } catch (e) { return { estado: 'NAO_ENVIADO', motivo: String(e?.message ?? e).slice(0, 200) }; }
  if (cotacao?.estado !== 'SUCESSO') return { estado: 'NAO_ENVIADO', motivo: String(cotacao?.estado ?? 'sem cotação') };
  if (!(cotacao.valor > 0) || cotacao.valor > limite + 0.009) return { estado: 'COTACAO_DIVERGENTE', valor: cotacao?.valor ?? null };
  if (cotacao.valor > d.teto) return { estado: 'ACIMA_DO_TETO', valor: cotacao.valor };
  if (cotacao.saldo === null || cotacao.saldo === undefined) return { estado: 'NAO_ENVIADO', motivo: 'saldo do ONR ilegível' };
  if (cotacao.saldo < cotacao.valor) return { estado: 'SALDO_INSUFICIENTE', valor: cotacao.valor, saldo: cotacao.saldo };

  const intento = { estado: 'AMBIGUO', identidade, imovel: sha(['mr', v.uf, v.cartorio, v.matricula, d.dia]), chave_idempotencia: chave,
    dia: d.dia, ...v, valor: cotacao.valor, inicio: cotacao.inicio, termino: cotacao.termino, saldo_antes: cotacao.saldo, criado_em: new Date().toISOString() };
  if (!await d.reservar(chave, intento)) return { estado: 'AMBIGUO', chave_idempotencia: chave };

  let atual = intento;
  const registrar = async (dados) => {
    if (dados?.protocolo !== undefined && !PROTOCOLO.test(String(dados.protocolo))) return;
    atual = { ...atual, ...dados, estado: 'AMBIGUO' };
    await d.gravar(chave, atual);
  };
  let aceito;
  try { aceito = await d.protocolar(alvo, cotacao, chave, registrar); } catch (e) {
    if (e?.antesDoClique) {
      const desistiu = { ...intento, estado: 'NAO_ENVIADO', motivo: String(e.message ?? '').slice(0, 200) };
      await d.liberar(chave, desistiu);
      return desistiu;
    }
    return (await d.ler(chave).catch(() => null)) ?? atual;
  }
  if (!PROTOCOLO.test(aceito?.protocolo ?? '')) {
    const semProtocolo = { ...atual, estado: 'AMBIGUO', avisos: aceito?.avisos ?? [] };
    await d.gravar(chave, semProtocolo);
    return semProtocolo;
  }
  const concluido = { ...atual, estado: 'PROTOCOLADO', protocolo: aceito.protocolo };
  await d.gravar(chave, concluido);
  return concluido;
}

const CAMPOS_ESTADO = ['chave_idempotencia', 'uf', 'municipio', 'cartorio', 'matricula', 'valor', 'inicio', 'termino', 'saldo_antes',
  'protocolo', 'motivo', 'dia', 'criado_em'];

/** Leitura local da intenção. AUSENTE não prova que o portal não recebeu nada. */
export async function estadoGuardadoMR(chave, ler) {
  if (!CHAVE.test(String(chave ?? ''))) return null;
  const r = await ler(chave);
  if (!r) return { estado: 'AUSENTE', chave_idempotencia: chave };
  return { ...Object.fromEntries(CAMPOS_ESTADO.filter((k) => Object.hasOwn(r, k)).map((k) => [k, r[k]])), estado: r.estado };
}

/**
 * A listagem "Meus pedidos" do monitor, pelas colunas do cabeçalho (Detalhes, Pedido, Protocolo, Matrícula,
 * Cartório, Status). Sem linha medida ainda: o que não casar com o cabeçalho é ignorado, nunca adivinhado.
 */
export function lerListagemMR(html) {
  const h = String(html ?? '');
  const tabelas = [...h.matchAll(/<table\b[\s\S]*?<\/table>/gi)].map((m) => m[0]);
  for (const tabela of tabelas) {
    const linhas = [...tabela.matchAll(/<tr\b[\s\S]*?<\/tr>/gi)].map((m) => [...m[0].matchAll(/<t[hd]\b[\s\S]*?<\/t[hd]>/gi)].map((c) => texto(c[0])));
    const i = linhas.findIndex((l) => l.some((c) => /^Protocolo$/i.test(c)) && l.some((c) => /^Matr[íi]cula$/i.test(c)));
    if (i < 0) continue;
    const cab = linhas[i].map((c) => normal(c));
    const col = (nome) => cab.indexOf(nome);
    const [cp, cm, cc, cs, cpe] = [col('PROTOCOLO'), col('MATRICULA'), col('CARTORIO'), col('STATUS'), col('PEDIDO')];
    return linhas.slice(i + 1).filter((l) => l.length === cab.length && PROTOCOLO.test((l[cp] ?? '').toUpperCase()))
      .map((l) => ({ protocolo: l[cp].toUpperCase(), matricula: l[cm] ?? null, cartorio: l[cc] ?? null, status: l[cs] ?? null,
        pedido: cpe >= 0 ? l[cpe] : null }));
  }
  return [];
}

/** R$ 0: a listagem, opcionalmente filtrada por protocolo. Sessão caída é falha, nunca "nenhum pedido". */
export async function listarMR(page, { protocolo = null } = {}) {
  await page.goto(URL_LISTAGEM_MR, { waitUntil: 'domcontentloaded', timeout: 60000 });
  if (caiuNoLogin(page.url())) throw new FalhaRpa(CODIGO.SESSAO_EXPIRADA, 'listagem do monitor mandou para o login');
  if (protocolo !== null) {
    if (!PROTOCOLO.test(String(protocolo).toUpperCase())) return { estado: 'PEDIDO_INVALIDO' };
    await page.$eval('#txtProtocolo', (el, p) => { el.value = p; }, String(protocolo));
    await comNavegacao(page, () => page.click('#btnFiltrar'));
  }
  const html = await page.content();
  if (!/ListagemPedidosMR|Monitor Registral/i.test(html)) throw layout('listagem do monitor desconhecida');
  return { estado: 'SUCESSO', pedidos: lerListagemMR(html) };
}

/** Deps reais: cotação e clique na mesma página, ato só com portão, autorização e intenção gravada. */
export const pedirMR = (page, alvo, { valorMaximo = null } = {}) => executarPedidoMR(alvo, {
  ...estadoPedidosVm(RAIZ_MR), permitir: mrPermitido(), teto: config.onr.tetoEmolumento, dia: diaDeHoje(), valorMaximo,
  preparar: (v) => prazoVm(() => prepararMR(page, v), 85000),
  protocolar: (a, _cotacao, _chave, registrar) => prazoVm(() => protocolarMR(page, a, { registrar }), 120000),
});

export const estadoMR = (chave) => estadoGuardadoMR(chave, (k) => estadoPedidosVm(RAIZ_MR).ler(k));
