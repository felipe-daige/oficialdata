/**
 * `POST /ceat/emitir` — CEAT "física" dos TRTs cujo sistema exige navegador (5, 11, 18) ou cujo PDF
 * só o `pdftotext` lê (7). Quem decide o veredito é o Laravel (`CeatRpaProvider` + parsers); aqui
 * só se emite, guarda o PDF no volume e devolve o texto.
 *
 * Corpo: `{ trt, documento, requerente_nome?, requerente_cpf? }` (o requerente só no TRT18).
 * Resposta: `{ estado: SUCESSO, trt, arquivo, texto, ms, vouchers, tentativas }` ou
 * `{ estado: SUCESSO, documento_recusado: true, mensagem }`.
 *
 * A AWS WAF (TRT5, TRT11) é loteria: ~1 em 2–3 vouchers abre. Uma volta que morre no desafio
 * repete o pedido INTEIRO com sessão residencial nova (IP novo) — `tentativas` vezes.
 */
import { CODIGO, FalhaRpa } from '../erros.js';
import { log } from '../log.js';
import { soDigitos } from './comum.js';
import { emitirTrt11 } from './trt11.js';
import { emitirTrt18 } from './trt18.js';
import { emitirTrt5 } from './trt5.js';
import { emitirTrt7 } from './trt7.js';

const EMISSORES = { 5: emitirTrt5, 7: emitirTrt7, 11: emitirTrt11, 18: emitirTrt18 };

/** Códigos em que vale refazer do zero com outro IP. */
const REPETIVEIS = new Set([CODIGO.DESAFIO_ANTIBOT, CODIGO.CAPTCHA_RECUSADO, CODIGO.SELETOR_AUSENTE]);

export const trtsAtendidos = () => Object.keys(EMISSORES).map(Number);

/**
 * Uma fila POR TRT, fora do semáforo global do nó (que é 1): o TRT5 leva ~2 min por certidão, e
 * um lote com alvos de TRTs diferentes esperaria em fila única. Mesmo TRT segue em série — a
 * origem e a sessão residencial não ganham nada com dois pedidos juntos. Teto: 3 Chromes (5, 11,
 * 18); o 7 é HTTP puro.
 */
const filas = new Map();
const naFilaDoTrt = (trt, tarefa) => {
  const anterior = filas.get(trt) ?? Promise.resolve();
  const atual = anterior.then(tarefa, tarefa);
  filas.set(trt, atual.then(() => undefined, () => undefined));
  return atual;
};

export const pedirCertidao = async (corpo) => {
  const trt = Number(corpo?.trt);
  const emitir = EMISSORES[trt];
  if (!emitir) throw new FalhaRpa(CODIGO.FORMA_INESPERADA, `TRT${trt || '?'} não tem rota de navegador para a CEAT.`);

  const documento = soDigitos(corpo.documento);
  if (![11, 14].includes(documento.length)) throw new FalhaRpa(CODIGO.FORMA_INESPERADA, 'A CEAT exige CPF (11) ou CNPJ (14 dígitos).');

  // Prazo do pedido INTEIRO: abaixo do timeout HTTP do Laravel (`rpa.ceat.timeout`, 600 s), senão o
  // nó segue comprando voucher para uma resposta que ninguém vai ler (medido 2026-09-29: 1ª volta do
  // TRT5 com 5 vouchers recusados = ~4 min, e a 2ª estourou o Laravel).
  const orcamentoMs = Math.max(60000, Number(process.env.RPA_CEAT_ORCAMENTO_MS ?? 540000));
  const pedido = {
    limite: Date.now() + orcamentoMs,
    documento,
    requerenteNome: String(corpo.requerente_nome ?? '').trim(),
    requerenteCpf: soDigitos(corpo.requerente_cpf),
  };
  const tentativas = Math.max(1, Math.min(3, Number(process.env.RPA_CEAT_TENTATIVAS ?? 2)));

  return naFilaDoTrt(trt, async () => {
    let ultima = null;
    for (let t = 1; t <= tentativas; t++) {
      try {
        const r = await emitir(pedido);
        return { ...r, trt, tentativas: t };
      } catch (e) {
        ultima = e;
        if (!(e instanceof FalhaRpa) || !REPETIVEIS.has(e.codigo) || t === tentativas) break;
      // Volta nova só se couber: o TRT5 leva ~2–3 min por volta.
      if (pedido.limite - Date.now() < Number(process.env.RPA_CEAT_VOLTA_MIN_MS ?? 180000)) break;
        log.info('ceat: nova volta com outro IP', { trt, tentativa: t, codigo: e.codigo });
      }
    }
    throw ultima;
  });
};
