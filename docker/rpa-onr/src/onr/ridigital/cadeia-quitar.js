import { createHash } from 'node:crypto';
import { mkdir, writeFile } from 'node:fs/promises';

import { abrirCarrinho, creditosDaListagem } from './cadeia-carrinho.js';
import { EVIDENCIA_CADEIA, cadeiaPermitida } from './cadeia-pedido.js';
import { normal, texto } from './certidao-formulario.js';
import { urlDaPagina } from './paginas.js';
import { redigir } from './redigir.js';
import { estadoPedidosVm } from './vm-estado.js';
import { prazoVm } from './vm-prazo.js';

/**
 * Quitação da cadeia dominial: o ÚNICO ato deste robô que debita a conta ONR (`btnConcluir` do
 * carrinho). Contrato: docs/provedores/onr/cadeia-dominial.md.
 *
 * 🔴 A tela depois de "Concluir" NUNCA foi vista (Felipe decidiu não pagar o pedido de 23/11/2026).
 * Por isso só vale QUITADO quando os créditos caem EXATAMENTE o valor aprovado; qualquer outra coisa
 * depois do clique é AMBIGUO: sem segundo clique, sem estorno, conferência humana.
 *
 * Estados: QUITADO · AMBIGUO (depois do clique) · RECUSADO_SEM_ATO (o carrinho diverge do aprovado:
 * nada foi clicado, o valor pode voltar ao cliente) · NAO_PRONTO (créditos curtos, sessão, listagem:
 * nada foi clicado, tentar de novo) · CHAVE_DIVERGENTE · PROTOCOLO_DESLIGADO · PEDIDO_INVALIDO.
 */
export const RAIZ_QUITAR = '/estado/onr/cadeia/quitar';
const UUID = /^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/i;
const sha = (v) => createHash('sha256').update(JSON.stringify(v)).digest('hex');
const cent = (v) => (v === null || v === undefined || !Number.isFinite(Number(v)) ? null : Math.round(Number(v) * 100));
const curto = (e) => String(e?.message ?? e).slice(0, 200);

/** Só para o motivo do AMBIGUO: o modal de boleto da ARISP mora oculto em toda página do carrinho. */
export function telaPosConcluir(html) {
  const h = String(html ?? '').replace(/<div[^>]*id="divBoletoArisp"[\s\S]*?<\/div>/gi, '');
  const t = normal(texto(h));
  return /FORMA DE PAGAMENTO|\bPIX\b|BOLETO (BANCARIO|GERADO)|GERAR BOLETO|QR ?CODE/.test(t) || /id="rb(Pix|Boleto|Credito)/i.test(h)
    ? 'FORMA_DE_PAGAMENTO' : 'OUTRA';
}

export const identidadeQuitacao = (protocolo, valor) => sha(['cadeia-quitar', String(protocolo), cent(valor)]);

/** Fronteira do ato pago, testada com fakes. Intenção durável ANTES do clique; nunca dois cliques. */
export async function executarQuitacao(corpo, d) {
  const chave = String(corpo?.chave_idempotencia ?? '');
  const protocolo = String(corpo?.protocolo ?? '');
  const valor = cent(corpo?.valor);
  if (!UUID.test(chave) || !/^P\d{11}D$/.test(protocolo) || !(valor > 0)) return { estado: 'PEDIDO_INVALIDO' };
  const identidade = identidadeQuitacao(protocolo, valor / 100);

  const existente = await d.ler(chave);
  if (existente) {
    if (existente.identidade !== identidade) return { estado: 'CHAVE_DIVERGENTE' };
    return existente;
  }
  if (!d.permitir) return { estado: 'PROTOCOLO_DESLIGADO' };

  let c;
  try { c = await d.abrir(); } catch (e) {
    const motivo = curto(e);
    return /CARRINHO_DIVERGENTE/.test(motivo) ? { estado: 'RECUSADO_SEM_ATO', motivo } : { estado: 'NAO_PRONTO', motivo };
  }
  if (c?.estado === 'CANCELADO') return { estado: 'RECUSADO_SEM_ATO', motivo: 'pedido cancelado no portal' };
  if (c?.estado !== 'ORCADO') return { estado: 'NAO_PRONTO', motivo: `pedido ${c?.estado ?? '?'}: ${c?.status ?? ''}`.trim() };
  if (cent(c.valor) !== valor) return { estado: 'RECUSADO_SEM_ATO', motivo: 'VALOR_DIVERGENTE', valor_carrinho: c.valor };
  const antes = cent(c.creditos);
  if (antes === null || antes < valor) return { estado: 'NAO_PRONTO', motivo: 'CREDITOS_INSUFICIENTES', creditos_antes: c.creditos };

  // Uma quitação por pedido do portal, qualquer que seja a chave: a reserva é pelo protocolo.
  const intento = { estado: 'AMBIGUO', identidade, imovel: sha(['cadeia-quitar', protocolo]), chave_idempotencia: chave,
    protocolo, solicitacao: c.solicitacao, valor: valor / 100, creditos_antes: antes / 100, criado_em: new Date().toISOString() };
  if (!await d.reservar(chave, intento)) return { estado: 'AMBIGUO', motivo: 'quitação deste pedido já reservada', chave_idempotencia: chave };

  let tela = 'SEM_RESPOSTA';
  try { tela = telaPosConcluir((await d.concluir())?.html); } catch (e) {
    const r = { ...intento, motivo: `depois do clique: ${curto(e)}` };
    await d.gravar(chave, r);
    return r;
  }
  let depois = null;
  try { depois = cent(await d.creditosDepois()); } catch { /* conserva a dúvida */ }
  const desfecho = depois !== null && antes - depois === valor
    ? { ...intento, estado: 'QUITADO', creditos_depois: depois / 100, tela, quitado_em: new Date().toISOString() }
    : { ...intento, creditos_depois: depois === null ? null : depois / 100, tela,
      motivo: depois === null ? 'créditos ilegíveis depois do clique'
        : depois === antes ? (tela === 'FORMA_DE_PAGAMENTO' ? 'o portal pediu forma de pagamento' : 'créditos não mudaram')
          : `créditos caíram ${((antes - depois) / 100).toFixed(2)}, não o valor` };
  await d.gravar(chave, desfecho);
  return desfecho;
}

/**
 * Guardas da rota, DENTRO da fila do nó (revisão de 24/11): o Laravel pode ter desistido (timeout) e a
 * autorização pode ter vencido enquanto o pedido esperava; sessão que não restaura é NAO_PRONTO, sem ato.
 */
export async function quitarComGuardas({ abandonada, autorizar, restaurar, quitar }) {
  if (abandonada()) return { estado: 'NAO_PRONTO', motivo: 'ABANDONADA: quem chamou desistiu antes de começar' };
  const aut = await autorizar();
  if (!aut.ok) return { estado: 'NAO_AUTORIZADO', motivo: aut.motivo };
  try { await restaurar(); } catch (e) { return { estado: 'NAO_PRONTO', motivo: `sessão: ${curto(e)}` }; }
  return quitar();
}

async function concluirCarrinho(page, protocolo) {
  if (!await page.$('#btnConcluir')) throw new Error('carrinho sem o botão Concluir');
  const navegou = page.waitForNavigation({ waitUntil: 'networkidle2', timeout: 45000 });
  await Promise.all([navegou, page.evaluate(() => document.getElementById('btnConcluir').click())]);
  const html = await page.content();
  await mkdir(EVIDENCIA_CADEIA, { recursive: true });
  await writeFile(`${EVIDENCIA_CADEIA}/cadeia-${protocolo}-quitar.html`, redigir(html), { mode: 0o600 });
  return { html };
}

export const quitarCadeia = (page, corpo) => executarQuitacao(corpo, {
  ...estadoPedidosVm(RAIZ_QUITAR), permitir: cadeiaPermitida(),
  abrir: () => prazoVm(() => abrirCarrinho(page, { protocolo: String(corpo.protocolo), matricula: String(corpo.matricula ?? '') }), 120000),
  concluir: () => prazoVm(() => concluirCarrinho(page, String(corpo.protocolo)), 60000),
  creditosDepois: () => prazoVm(async () => {
    await page.goto(urlDaPagina('certidao'), { waitUntil: 'networkidle2', timeout: 60000 });
    return creditosDaListagem(await page.content());
  }, 75000),
});
