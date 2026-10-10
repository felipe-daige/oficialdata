import { createHash } from 'node:crypto';

/** Fronteira do ato pago; testes com fakes, nunca emolumento para provar retry/concorrência. */
export async function executarAtoVm(alvo, d) {
  if (!d.permitir) return { estado: 'PROTOCOLO_DESLIGADO' };
  if (!/^[a-f0-9-]{36}$/i.test(alvo.chave_idempotencia ?? '') || !['1', '2', '3'].includes(String(alvo.finalidade))) {
    return { estado: 'PEDIDO_INVALIDO' };
  }
  const chave = alvo.chave_idempotencia;
  const identidade = createHash('sha256').update(JSON.stringify([
    alvo.uf, alvo.municipio, String(alvo.cartorio), String(alvo.matricula), String(alvo.finalidade),
  ])).digest('hex');
  const imovel = createHash('sha256').update(JSON.stringify([
    String(alvo.uf).toUpperCase(), String(alvo.municipio).normalize('NFD').replace(/[\u0300-\u036f]/g, '').toUpperCase(),
    Number(alvo.cartorio), String(alvo.matricula).replace(/\D/g, '').replace(/^0+/, ''),
  ])).digest('hex');
  const existente = await d.ler(chave);
  if (existente) {
    if (existente.identidade !== identidade) return { estado: 'CHAVE_DIVERGENTE' };
    return existente.protocolo ? { ...existente, estado: 'JA_EXISTE' } : { estado: 'AMBIGUO', chave_idempotencia: chave };
  }
  const protocolos = await d.listar(alvo);
  if (protocolos.length) return { estado: 'JA_EXISTE_NA_ORIGEM', protocolos };
  const preparo = await d.preparar(alvo);
  if (preparo.captcha && !alvo.captcha_token) return { estado: 'CAPTCHA_NECESSARIO', sitekey: preparo.captcha, url: preparo.url };
  const cotado = Math.round(Number(alvo.emolumento) * 100);
  const real = Math.round(Number(preparo.emolumento) * 100);
  if (!Number.isFinite(real) || real <= 0 || real !== cotado) return { estado: 'COTACAO_DIVERGENTE' };
  if (!Number.isFinite(d.teto) || real > Math.round(d.teto * 100)) return { estado: 'TETO_EXCEDIDO' };
  if (!Number.isFinite(preparo.saldo) || Math.round(preparo.saldo * 100) < real) return { estado: 'SEM_SALDO' };
  const intento = { estado: 'AMBIGUO', identidade, imovel, chave_idempotencia: chave, saldo_antes: preparo.saldo,
    emolumento_cotado: real / 100, criado_em: new Date().toISOString() };
  // Reserva EXCLUSIVA e durável ANTES do único clique. Intenção sem protocolo jamais é repetida.
  if (!await d.reservar(chave, intento)) return { estado: 'AMBIGUO', chave_idempotencia: chave };
  let protocolo;
  try { protocolo = await d.protocolar(alvo); } catch { /* Só a leitura pode recuperar o ato. */ }
  if (!/^VM\d{6,}$/.test(protocolo ?? '') && d.reconciliar) {
    try {
      const candidatos = await d.reconciliar(alvo, intento);
      if (candidatos.length === 1 && /^VM\d{6,}$/.test(candidatos[0])) protocolo = candidatos[0];
    } catch { /* Sem prova única, permanece ambíguo para o job Laravel. */ }
  }
  if (!/^VM\d{6,}$/.test(protocolo ?? '')) return { estado: 'AMBIGUO', chave_idempotencia: chave };
  const aceito = { ...intento, estado: 'PROTOCOLADO', protocolo };
  await d.gravar(chave, aceito); // protocolo durável antes de saldo/download/qualquer outro efeito
  try {
    const depois = await d.saldo();
    if (Number.isFinite(depois)) {
      aceito.saldo_depois = depois;
      const delta = Math.round((preparo.saldo - depois) * 100);
      aceito.emolumento_debitado = delta === real ? delta / 100 : null;
      aceito.debito_divergente = delta !== real;
      await d.gravar(chave, aceito);
    }
  } catch { /* Protocolo já salvo: leitura transitória não desfaz ato. */ }
  return aceito;
}
