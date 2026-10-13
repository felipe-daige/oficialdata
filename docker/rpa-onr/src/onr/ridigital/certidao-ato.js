import { createHash } from 'node:crypto';

/**
 * Fronteira do ato pago da CERTIDÃO (F4). Testada com fakes — nunca emolumento para provar retry ou
 * concorrência. Ordem: intenção existente → preparo gratuito (dá o CNS) → pedidos do dia na serventia
 * → cotação, teto, saldo e crédito → reserva durável → o par pago → protocolo durável → saldo.
 * Falha ANTES da reserva é `NAO_ENVIADO` (nada foi enviado); depois dela, só a listagem decide.
 */
const PROTOCOLO = /^P\d{11}D$/;
const sha = (v) => createHash('sha256').update(JSON.stringify(v)).digest('hex');
const normal = (s) => String(s ?? '').normalize('NFD').replace(/[̀-ͯ]/g, '').toUpperCase().trim();
const digitos = (s) => String(s ?? '').replace(/\D/g, '').replace(/^0+/, '');

export async function executarAtoCertidao(alvo, d) {
  if (!d.permitir) return { estado: 'PROTOCOLO_DESLIGADO' };
  if (!/^[a-f0-9-]{36}$/i.test(alvo.chave_idempotencia ?? '') || !['1', '2', '3', '4', '5'].includes(String(alvo.finalidade))
    || !/^\d{1,7}$/.test(digitos(alvo.matricula)) || !(Number(alvo.cartorio) >= 1) || !normal(alvo.municipio) || !/^[A-Z]{2}$/.test(normal(alvo.uf))) {
    return { estado: 'PEDIDO_INVALIDO' };
  }
  const chave = alvo.chave_idempotencia;
  const imovel = [normal(alvo.uf), normal(alvo.municipio), Number(alvo.cartorio), digitos(alvo.matricula)];
  const identidade = sha([...imovel, 'inteiro_teor', String(alvo.finalidade)]);
  const existente = await d.ler(chave);
  if (existente) {
    if (existente.identidade !== identidade) return { estado: 'CHAVE_DIVERGENTE' };
    return existente.protocolo ? { ...existente, estado: 'JA_EXISTE' } : { estado: 'AMBIGUO', chave_idempotencia: chave };
  }
  let preparo;
  let doDia;
  try {
    preparo = await d.preparar(alvo);
    doDia = await d.protocolosDoDia(preparo.cns);
  } catch (e) {
    return { estado: 'NAO_ENVIADO', motivo: String(e?.message ?? e).slice(0, 200) };
  }
  if (doDia.length) return { estado: 'JA_EXISTE_NA_ORIGEM', protocolos: doDia };
  const cotado = Math.round(Number(alvo.emolumento) * 100);
  const real = Math.round(Number(preparo.emolumento) * 100);
  if (!Number.isFinite(real) || real <= 0 || real !== cotado) return { estado: 'COTACAO_DIVERGENTE', emolumento: preparo.emolumento };
  if (!Number.isFinite(d.teto) || real > Math.round(d.teto * 100)) return { estado: 'TETO_EXCEDIDO' };
  if (!Number.isFinite(preparo.saldo) || Math.round(preparo.saldo * 100) < real) return { estado: 'SEM_SALDO', saldo: preparo.saldo };
  if (!preparo.credito_disponivel || !(preparo.finalidades ?? []).includes(String(alvo.finalidade))) return { estado: 'CREDITO_INDISPONIVEL' };
  const intento = { estado: 'AMBIGUO', identidade, imovel: sha([...imovel, d.dia]), chave_idempotencia: chave, cns: preparo.cns,
    dia: d.dia, saldo_antes: preparo.saldo, emolumento_cotado: real / 100, criado_em: new Date().toISOString() };
  // Reserva EXCLUSIVA e durável ANTES do 1º POST que pode debitar. Intenção sem protocolo nunca é repetida.
  if (!await d.reservar(chave, intento)) return { estado: 'AMBIGUO', chave_idempotencia: chave };
  let resultado = null;
  try { resultado = await d.protocolar(alvo, preparo, chave); } catch { /* só a listagem pode recuperar o ato */ }
  let protocolo = resultado?.protocolo;
  if (!PROTOCOLO.test(protocolo ?? '') && d.reconciliar) {
    try {
      const candidatos = await d.reconciliar(preparo.cns);
      if (candidatos.length === 1 && PROTOCOLO.test(candidatos[0])) protocolo = candidatos[0];
    } catch { /* sem prova única, segue ambíguo para o job do Laravel */ }
  }
  if (!PROTOCOLO.test(protocolo ?? '')) return { estado: 'AMBIGUO', chave_idempotencia: chave, etapas: resultado?.etapas ?? [] };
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
