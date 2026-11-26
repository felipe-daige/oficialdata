import { createHash } from 'node:crypto';
import { mkdir, writeFile } from 'node:fs/promises';

import { matriculaCertidao } from './certidao-ato.js';
import { diaDeHoje } from './certidao-dia.js';
import { URL_ASSISTENTE, andarCertidao, enviarPassoPagoCertidao, layout, mesmaCidade, normal, reais, texto } from './certidao-formulario.js';
import { redigir } from './redigir.js';
import { estadoPedidosVm } from './vm-estado.js';
import { prazoVm } from './vm-prazo.js';

/**
 * Pedido da certidão de CADEIA DOMINIAL (tipo 18): nasce a R$ 0 e o cartório orça depois.
 * Contrato e provas: docs/provedores/onr/cadeia-dominial.md. Concluir o PEDIDO não debita (medido em
 * 18/11/2026); a quitação é outro ato, noutro módulo.
 */
export const TIPO_CADEIA = Object.freeze({ valor: '18', rotulo: 'CADEIA DOMINIAL', opcional: true });
export const RAIZ_CADEIA = '/estado/onr/cadeia/pedidos';
export const EVIDENCIA_CADEIA = '/dados/app/private/rpa/ridigital/pedido-certidao';
const PROTOCOLO = /^P\d{11}D$/;
const sha = (v) => createHash('sha256').update(JSON.stringify(v)).digest('hex');

export const cadeiaPermitida = () => (process.env.RPA_ONR_CADEIA_PERMITIR ?? 'false').toLowerCase() === 'true';

/** A grade desta tela NÃO traz coluna de tipo nem linha de total (medido em 18/11/2026). */
export function lerConfirmacaoCadeia(html) {
  const h = String(html ?? '');
  const i = h.indexOf('id="Confirmacao_gdvConfirmacao"');
  if (i < 0) throw layout('confirmação sem a grade de itens');
  const linhas = [...h.slice(h.lastIndexOf('<table', i), h.indexOf('</table>', i)).matchAll(/<tr[^>]*>([\s\S]*?)<\/tr>/gi)]
    .map((tr) => [...tr[1].matchAll(/<t[dh][^>]*>([\s\S]*?)<\/t[dh]>/gi)].map((c) => texto(c[1])));
  const cabecalho = (linhas.shift() ?? []).map(normal);
  const idx = Object.fromEntries([['cartorio', 'NOME DO CARTORIO - UF'], ['pedido', 'TIPO DO PEDIDO'], ['prazo', 'PRAZO'], ['valor', 'VALOR']]
    .map(([k, nome]) => [k, cabecalho.indexOf(nome)]));
  if (Object.values(idx).some((n) => n < 0)) throw layout('grade da confirmação com colunas desconhecidas');
  const select = h.match(/<select[^>]*name="Confirmacao:ddlTipoFinalidade"[\s\S]*?<\/select>/i)?.[0] ?? '';
  return {
    itens: linhas.filter((l) => normal(l[idx.prazo]) !== 'TOTAL' && l.some(Boolean))
      .map((l) => Object.fromEntries(Object.entries(idx).map(([k, n]) => [k, l[n] ?? '']))),
    custas: /id="Confirmacao_pnlInformarCustas"/.test(h) && /NECESSITA QUE O CARTORIO INFORME CUSTAS/.test(normal(texto(h))),
    concluir: /name="Confirmacao:btnConcluirPedido"/.test(h),
    finalidades: [...select.matchAll(/<option[^>]*value="([^"]*)"/gi)].map((m) => m[1]).filter((v) => v !== '-1'),
  };
}

export function validarConfirmacaoCadeia(tela, alvo) {
  if (tela.itens.length !== 1) throw layout(`carrinho com ${tela.itens.length} itens`);
  const [item] = tela.itens;
  const c = item.cartorio.match(/^\s*(\d+)\s*[º°]?\s*-\s*(.+?)\s*-\s*([A-Z]{2})\s*$/);
  if (!c || Number(c[1]) !== Number(alvo.cartorio) || c[3] !== normal(alvo.uf) || !mesmaCidade(c[2], alvo.municipio)) {
    throw layout('cartório divergente na confirmação');
  }
  const matricula = item.pedido.match(/Matr[ií]cula\s*\/\s*CNM\s*:\s*([\d.\-/]+)/i)?.[1];
  if (!matricula || matriculaCertidao(matricula) !== matriculaCertidao(alvo.matricula)) throw layout('matrícula divergente');
  // Valor na tela do pedido = este tipo é cobrado na hora neste cartório: não é o fluxo de orçamento.
  if (reais(item.valor) !== 0) throw layout('pedido com valor na confirmação');
  if (!tela.custas) throw layout('confirmação sem o aviso de custas');
  if (!tela.concluir) throw layout('confirmação sem o botão de concluir');
  return { emolumento: 0, prazo: item.prazo, finalidades: tela.finalidades };
}

/** R$ 0, nada é pedido. TIPO_INDISPONIVEL = este cartório não oferece a cadeia dominial. */
export async function prepararCadeia(page, alvo) {
  const r = await andarCertidao(page, alvo, TIPO_CADEIA);
  const valores = validarConfirmacaoCadeia(lerConfirmacaoCadeia(r.html), alvo);
  const matricula = matriculaCertidao(alvo.matricula);
  if (matricula.length === 16 && !matricula.startsWith(r.cns)) throw layout('CNS divergente do CNM');
  return { ...valores, cns: r.cns, tela: { url: r.url, html: r.html, campos: r.campos } };
}

/** Fronteira do pedido, testada com fakes: intenção durável ANTES do POST, nunca dois POSTs por chave. */
export async function executarPedidoCadeia(alvo, d) {
  const chave = String(alvo.chave_idempotencia ?? '');
  const matricula = matriculaCertidao(alvo.matricula);
  if (!/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/i.test(chave) || !['1', '2', '3', '4', '5'].includes(String(alvo.finalidade))
    || !/^(?:\d{1,7}|\d{16})$/.test(matricula) || !(Number.isInteger(Number(alvo.cartorio)) && Number(alvo.cartorio) >= 1)
    || !normal(alvo.municipio) || !/^[A-Z]{2}$/.test(normal(alvo.uf))) return { estado: 'PEDIDO_INVALIDO' };
  const imovel = [normal(alvo.uf), normal(alvo.municipio), Number(alvo.cartorio), matricula];
  const identidade = sha([...imovel, 'cadeia_dominial', String(alvo.finalidade)]);
  const existente = await d.ler(chave);
  if (existente) {
    if (existente.identidade !== identidade) return { estado: 'CHAVE_DIVERGENTE' };
    return { ...existente, estado: existente.protocolo ? 'JA_EXISTE' : 'AMBIGUO' };
  }
  if (!d.permitir) return { estado: 'PROTOCOLO_DESLIGADO' };
  let preparo;
  try { preparo = await d.preparar(alvo); } catch (e) {
    const motivo = String(e?.message ?? e).slice(0, 200);
    return { estado: /TIPO_INDISPONIVEL/.test(motivo) ? 'TIPO_INDISPONIVEL' : 'NAO_ENVIADO', motivo };
  }
  if (preparo.emolumento !== 0) return { estado: 'COTACAO_DIVERGENTE' };
  if (!/^\d{6}$/.test(preparo.cns) || !(preparo.finalidades ?? []).includes(String(alvo.finalidade))) {
    return { estado: 'NAO_ENVIADO', motivo: 'CNS ou finalidade fora da tela' };
  }
  // A reserva do imóvel é pela CHAVE, não pelo imóvel: pedido vencido sem pagar tem de poder ser refeito,
  // e quem impede dois pedidos abertos do mesmo imóvel é o Laravel (estado do pedido).
  const intento = { estado: 'AMBIGUO', identidade, imovel: sha(['chave', chave]), chave_idempotencia: chave, cns: preparo.cns,
    alvo: { uf: imovel[0], municipio: imovel[1], cartorio: imovel[2], matricula }, finalidade: String(alvo.finalidade),
    dia: d.dia, criado_em: new Date().toISOString() };
  if (!await d.reservar(chave, intento)) return { estado: 'AMBIGUO', chave_idempotencia: chave };
  const registrar = async (protocolo) => {
    if (!PROTOCOLO.test(protocolo ?? '')) throw new Error('protocolo inválido');
    await d.gravar(chave, { ...intento, estado: 'PROTOCOLADO', protocolo });
  };
  let protocolo;
  try { protocolo = (await d.protocolar(alvo, preparo, chave, registrar))?.protocolo; } catch { /* a intenção conserva a dúvida */ }
  if (!PROTOCOLO.test(protocolo ?? '')) protocolo = (await d.ler(chave))?.protocolo;
  if (!PROTOCOLO.test(protocolo ?? '')) return intento;
  const aceito = { ...intento, estado: 'PROTOCOLADO', protocolo };
  await d.gravar(chave, aceito);
  return aceito;
}

async function protocolarCadeia(page, alvo, preparo, chave, registrar) {
  if (preparo.tela?.url !== URL_ASSISTENTE) throw layout('URL da confirmação divergente');
  const r = await page.evaluate(enviarPassoPagoCertidao, { tela: preparo.tela, finalidade: String(alvo.finalidade), etapa: 'concluir' });
  if (r.protocolo) await registrar(r.protocolo);
  await mkdir(EVIDENCIA_CADEIA, { recursive: true });
  await writeFile(`${EVIDENCIA_CADEIA}/cadeia-${chave}-concluir.html`, redigir(r.html), { mode: 0o600 });
  return { protocolo: r.protocolo };
}

export const pedirCadeia = (page, alvo) => executarPedidoCadeia(alvo, {
  ...estadoPedidosVm(RAIZ_CADEIA), permitir: cadeiaPermitida(), dia: diaDeHoje(),
  preparar: (a) => prazoVm(() => prepararCadeia(page, a), 85000),
  protocolar: (a, p, chave, registrar) => prazoVm(() => protocolarCadeia(page, a, p, chave, registrar), 90000),
});
