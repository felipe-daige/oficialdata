import { createHash } from 'node:crypto';

/**
 * Fronteira do ato pago da CERTIDÃO (F4). Testada com fakes — nunca emolumento para provar retry ou
 * concorrência. Ordem: intenção existente → preparo gratuito (dá o CNS)
 * → cotação, teto, saldo e crédito → reserva durável → o par pago → protocolo durável → saldo.
 * Falha ANTES da reserva é `NAO_ENVIADO` (nada foi enviado); depois dela, só a listagem decide.
 */
const PROTOCOLO = /^P\d{11}D$/;
const sha = (v) => createHash('sha256').update(JSON.stringify(v)).digest('hex');
const normal = (s) => String(s ?? '').normalize('NFD').replace(/[̀-ͯ]/g, '').toUpperCase().trim();
export const matriculaCertidao = (s) => {
  const n = String(s ?? '').replace(/\D/g, '');
  return n.length === 16 ? n : n.replace(/^0+/, '');
};

export async function executarAtoCertidao(alvo, d) {
  if (!/^[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}$/i.test(alvo.chave_idempotencia ?? '') || !['1', '2', '3', '4', '5'].includes(String(alvo.finalidade))
    || !/^(?:\d{1,7}|\d{16})$/.test(matriculaCertidao(alvo.matricula)) || !(Number.isInteger(Number(alvo.cartorio)) && Number(alvo.cartorio) >= 1) || !normal(alvo.municipio) || !/^[A-Z]{2}$/.test(normal(alvo.uf))) {
    return { estado: 'PEDIDO_INVALIDO' };
  }
  const chave = alvo.chave_idempotencia;
  const imovel = [normal(alvo.uf), normal(alvo.municipio), Number(alvo.cartorio), matriculaCertidao(alvo.matricula)];
  const identidade = sha([...imovel, 'inteiro_teor', String(alvo.finalidade)]);
  const existente = await d.ler(chave);
  if (existente) {
    if (existente.identidade !== identidade) return { estado: 'CHAVE_DIVERGENTE' };
    return { ...existente, estado: existente.protocolo ? 'JA_EXISTE' : 'AMBIGUO' };
  }
  if (!d.permitir) return { estado: 'PROTOCOLO_DESLIGADO' };
  let preparo;
  try {
    preparo = await d.preparar(alvo);
    if (!/^\d{6}$/.test(preparo.cns) || (imovel[3].length === 16 && !imovel[3].startsWith(preparo.cns))) {
      return { estado: 'PEDIDO_INVALIDO' };
    }
  } catch (e) {
    return { estado: 'NAO_ENVIADO', motivo: String(e?.message ?? e).slice(0, 200) };
  }
  const cotado = Math.round(Number(alvo.emolumento) * 100);
  const real = Math.round(Number(preparo.emolumento) * 100);
  if (!Number.isFinite(real) || real <= 0 || real !== cotado) return { estado: 'COTACAO_DIVERGENTE', emolumento: preparo.emolumento };
  if (!Number.isFinite(d.teto) || real > Math.round(d.teto * 100)) return { estado: 'TETO_EXCEDIDO' };
  if (!Number.isFinite(preparo.saldo) || Math.round(preparo.saldo * 100) < real) return { estado: 'SEM_SALDO', saldo: preparo.saldo };
  if (!preparo.credito_disponivel || !(preparo.finalidades ?? []).includes(String(alvo.finalidade))) return { estado: 'CREDITO_INDISPONIVEL' };
  if (d.diaAtual && d.diaAtual() !== d.dia) return { estado: 'NAO_ENVIADO', motivo: 'O dia mudou durante a preparação; nenhum ato enviado.' };
  const intento = { estado: 'AMBIGUO', identidade, imovel: sha(imovel), chave_idempotencia: chave, cns: preparo.cns,
    alvo: { uf: imovel[0], municipio: imovel[1], cartorio: imovel[2], matricula: imovel[3] }, finalidade: String(alvo.finalidade),
    dia: d.dia, saldo_antes: preparo.saldo, emolumento_cotado: real / 100, criado_em: new Date().toISOString() };
  // Reserva EXCLUSIVA e durável ANTES do 1º POST que pode debitar. Intenção sem protocolo nunca é repetida.
  if (!await d.reservar(chave, intento)) return { estado: 'AMBIGUO', chave_idempotencia: chave };
  let resultado = null;
  // O protocolo da resposta é persistido antes de arquivar HTML ou enviar outro POST.
  const registrarProtocolo = async (protocolo) => {
    if (!PROTOCOLO.test(protocolo ?? '')) throw new Error('protocolo inválido');
    await d.gravar(chave, { ...intento, estado: 'PROTOCOLADO', protocolo });
  };
  try { resultado = await d.protocolar(alvo, preparo, chave, registrarProtocolo); } catch { /* intenção durável conserva a dúvida */ }
  let protocolo = resultado?.protocolo;
  if (!PROTOCOLO.test(protocolo ?? '')) protocolo = (await d.ler(chave))?.protocolo;
  // CNS + dia não identificam o imóvel: um pedido manual/revenda pode ser o único candidato.
  if (!PROTOCOLO.test(protocolo ?? '')) return { ...intento, etapas: resultado?.etapas ?? [] };
  const aceito = { ...intento, estado: 'PROTOCOLADO', protocolo, etapas: resultado?.etapas ?? [] };
  await d.gravar(chave, aceito); // protocolo durável antes de saldo ou qualquer outro efeito
  const depois = resultado?.saldo_depois;
  if (Number.isFinite(depois)) {
    const delta = Math.round((preparo.saldo - depois) * 100);
    aceito.saldo_depois = depois;
    aceito.emolumento_debitado = delta === real ? delta / 100 : null;
    aceito.debito_divergente = delta !== real;
    try { await d.gravar(chave, aceito); } catch { /* protocolo já salvo */ }
  }
  return aceito;
}
