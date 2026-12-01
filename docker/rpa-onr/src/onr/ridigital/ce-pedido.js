import { createHash } from 'node:crypto';
import { mkdir, writeFile } from 'node:fs/promises';

import { config } from '../../config.js';
import { prepararCE, cePermitido } from './ce-formulario.js';
import { PASTA_CE, travarAtoPago } from './ce-medir.js';
import { diaDeHoje } from './certidao-dia.js';
import { layout, normal, semCapital } from './certidao-formulario.js';
import { redigir } from './redigir.js';
import { estadoPedidosVm } from './vm-estado.js';
import { prazoVm } from './vm-prazo.js';

/**
 * O ATO PAGO da Pesquisa Qualificada: o "Finalizar" (`btnProsseguirCPFCNPJ`) da tela do CPF, que busca
 * os cartórios e debita, sem tela de confirmação. Contrato: docs/provedores/onr/f4-f5-multi-uf-e-qualificada.md.
 *
 * 🔴 Duas fronteiras, e o código se comporta diferente em cada lado:
 *   - ANTES do clique no Finalizar nada foi cobrado: `NAO_ENVIADO`, com a intenção solta.
 *   - DEPOIS dele, qualquer dúvida (timeout, erro, resposta estranha) é `AMBIGUO`: a intenção fica em
 *     disco para sempre e a mesma chave NUNCA clica de novo. Quem resolve é a reconciliação, não um retry.
 *
 * A tela do CPF e os passos seguintes nunca foram vistos com dinheiro: o primeiro pedido real é a prova.
 * Por isso o resultado por cartório não é lido aqui (o HTML vai como evidência) e só o protocolo sai.
 */
export const RAIZ_CE = '/estado/onr/ce/pedidos';
const CHAVE = /^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/i;
const PROTOCOLO = /^\d{4,15}$/;
const WS_REGISTRO = /WS_CadastraPesquisaCartorio/i;
const sha = (v) => createHash('sha256').update(JSON.stringify(v)).digest('hex');
const documentoDe = (s) => String(s ?? '').toUpperCase().replace(/[^0-9A-Z]/g, '');
const documentoValido = (d) => /^\d{11}$/.test(d) || /^[0-9A-Z]{12}\d{2}$/.test(d);
const antes = (motivo) => Object.assign(new Error(motivo), { antesDoClique: true });

export function lerRespostaWs(corpo) {
  const [estado, saldo] = String(corpo ?? '').split(';');
  if (estado.trim() !== 'OK') return { ok: false, saldo: null };
  const n = saldo !== undefined && /^[\d.]+,\d{2}$/.test(saldo.trim()) ? Number(saldo.trim().replace(/\./g, '').replace(',', '.')) : null;
  return n === null ? { ok: true, saldo: null } : { ok: true, saldo: n };
}

/** Protocolo da consulta: `hdIDPesquisa` (o site o usa no comprovante) e, na falta, o texto `lblProtocolo`. */
export function lerProtocoloCE(html) {
  const h = String(html ?? '');
  const id = h.match(/id="hdIDPesquisa"[^>]*value="(\d+)"/)?.[1];
  const rotulo = h.match(/id="lblProtocolo"[^>]*>([^<]*)</)?.[1]?.match(/\d{4,15}/)?.[0];
  const achado = id ?? rotulo ?? null;
  return achado !== null && PROTOCOLO.test(achado) ? achado : null;
}

/** O passo pago sobre a página que o `prepararCE` deixou na tela do CPF (com a trava de rede já solta). */
export async function protocolarCE(page, alvo, { aguardar = 120000, pausa = 800, guardar = guardarEvidencia } = {}) {
  const avisos = [];
  const aoDialogo = (d) => { avisos.push(String(d.message?.() ?? '').slice(0, 200)); d.dismiss?.().catch?.(() => {}); };
  page.on('dialog', aoDialogo);
  let esperaWs;
  try {
    try {
      await page.type('#txtCPFCNPJ', documentoDe(alvo.documento), { delay: 40 });
      const posto = await page.evaluate((token) => {
        const caixa = document.querySelector('#g-recaptcha-response');
        if (!caixa) return false;
        caixa.value = token;
        window.responseCaptcha = token;
        if (typeof window.correctCaptcha === 'function') window.correctCaptcha(token);
        return true;
      }, String(alvo.captcha_token));
      if (!posto) throw antes('campo do captcha ausente na tela do CPF');
      await Promise.all([page.waitForNavigation({ waitUntil: 'domcontentloaded', timeout: 30000 }).catch(() => null), page.click('#btnOkCPF')]);
      await new Promise((r) => setTimeout(r, pausa));
      const nome = String(await page.$eval('#txtNome', (el) => el.value) ?? '').trim();
      if (nome === '' || /AGUARDE/i.test(nome)) throw antes('o ONR não devolveu o nome do CPF/CNPJ');
      await page.select('#dpdFinalidade', String(alvo.finalidade));
      await page.click('#rblImoveisDireitos_0');
      if (await page.$eval('#btnProsseguirCPFCNPJ', (el) => el.disabled === true)) throw antes('botão Finalizar desabilitado');
    } catch (e) {
      throw e?.antesDoClique ? e : antes(String(e?.message ?? e).slice(0, 200));
    }

    esperaWs = page.waitForResponse((r) => WS_REGISTRO.test(r.url()) && r.request().method() === 'POST'
      && /actionType=0\b/.test(String(r.request().postData() ?? '')), { timeout: aguardar });
    esperaWs.catch(() => {});
    // 🔴 A partir daqui o dinheiro pode ter saído: nenhum erro volta como "antes do clique".
    await page.click('#btnProsseguirCPFCNPJ');
    const resposta = lerRespostaWs(await (await esperaWs).text());
    const html = await page.content();
    await guardar(alvo.chave_idempotencia, html, avisos);
    if (!resposta.ok) throw layout('o registro da pesquisa não confirmou (sem OK)');
    return { protocolo: lerProtocoloCE(html), saldo_depois: resposta.saldo };
  } finally {
    page.off('dialog', aoDialogo);
  }
}

async function guardarEvidencia(chave, html, avisos = []) {
  await mkdir(PASTA_CE, { recursive: true });
  await writeFile(`${PASTA_CE}/pedido-${chave}.html`, `${redigir(html)}\n<!-- avisos: ${redigir(JSON.stringify(avisos))} -->`, { mode: 0o600 });
}

/** Fronteira testável: validação, cotação, portão, teto, saldo e intenção durável ANTES do clique. */
export async function executarPedidoCE(alvo, d) {
  const chave = String(alvo?.chave_idempotencia ?? '');
  const cartorios = (Array.isArray(alvo?.cartorios) ? alvo.cartorios : []).map((c) => Number(String(c).trim()));
  const documento = documentoDe(alvo?.documento);
  const finalidade = String(alvo?.finalidade ?? '2');
  const autorizado = Number(alvo?.total_autorizado);
  const uf = normal(alvo?.uf); const municipio = semCapital(alvo?.municipio);
  if (!CHAVE.test(chave) || !/^[A-Z]{2}$/.test(uf) || !municipio || cartorios.length === 0
    || cartorios.some((n) => !Number.isInteger(n) || n < 1) || new Set(cartorios).size !== cartorios.length
    || !documentoValido(documento) || !['1', '2', '3', '4'].includes(finalidade)
    || String(alvo?.captcha_token ?? '').trim() === '' || !(autorizado > 0)) return { estado: 'PEDIDO_INVALIDO' };

  const ordenados = [...cartorios].sort((a, b) => a - b);
  const identidade = sha([uf, municipio, ordenados, documento, finalidade]);
  const existente = await d.ler(chave);
  if (existente) {
    if (existente.identidade !== identidade) return { estado: 'CHAVE_DIVERGENTE' };
    return { ...existente, estado: existente.estado === 'PROTOCOLADO' ? 'JA_EXISTE' : existente.estado };
  }
  if (!d.permitir) return { estado: 'PROTOCOLO_DESLIGADO' };

  let cotacao;
  try { cotacao = await d.preparar({ ...alvo, uf, cartorios: ordenados.map(String) }); } catch (e) {
    return { estado: 'NAO_ENVIADO', motivo: String(e?.message ?? e).slice(0, 200) };
  }
  if (!(cotacao?.total > 0) || cotacao.total > autorizado + 0.009) return { estado: 'COTACAO_DIVERGENTE', total: cotacao?.total ?? null };
  if (cotacao.total > d.teto) return { estado: 'ACIMA_DO_TETO', total: cotacao.total };
  if (cotacao.saldo === null || cotacao.saldo === undefined) return { estado: 'NAO_ENVIADO', motivo: 'saldo do ONR ilegível' };
  if (cotacao.saldo < cotacao.total) return { estado: 'SALDO_INSUFICIENTE', total: cotacao.total, saldo: cotacao.saldo };

  const intento = { estado: 'AMBIGUO', identidade, imovel: sha(['chave', chave]), chave_idempotencia: chave, dia: d.dia,
    uf, municipio, cartorios: ordenados, finalidade, total: cotacao.total, saldo_antes: cotacao.saldo, criado_em: new Date().toISOString() };
  if (!await d.reservar(chave, intento)) return { estado: 'AMBIGUO', chave_idempotencia: chave };

  let aceito;
  try { aceito = await d.protocolar(alvo, cotacao, chave); } catch (e) {
    if (e?.antesDoClique) {
      const desistiu = { ...intento, estado: 'NAO_ENVIADO', motivo: String(e.message ?? '').slice(0, 200) };
      await d.liberar(chave, desistiu);
      return desistiu;
    }
    return intento;
  }
  if (!PROTOCOLO.test(aceito?.protocolo ?? '')) return intento;
  const concluido = { ...intento, estado: 'PROTOCOLADO', protocolo: aceito.protocolo, saldo_depois: aceito.saldo_depois ?? null };
  await d.gravar(chave, concluido);
  return concluido;
}

/** Deps reais: a cotação roda com a trava ligada e só ela se solta para o passo pago, na mesma página. */
export const pedirCE = (page, alvo) => {
  let trava;
  return executarPedidoCE(alvo, {
    ...estadoPedidosVm(RAIZ_CE), permitir: cePermitido(), teto: config.onr.tetoEmolumento, dia: diaDeHoje(),
    preparar: (a) => prazoVm(() => prepararCE(page, a, { travar: async (p) => { trava = await travarAtoPago(p); return trava; } }), 85000),
    protocolar: async (a) => {
      await trava.soltar();
      return prazoVm(() => protocolarCE(page, a), 170000);
    },
  });
};
