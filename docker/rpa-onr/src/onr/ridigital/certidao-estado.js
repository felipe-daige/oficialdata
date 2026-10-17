import { estadoPedidosVm } from './vm-estado.js';

export const RAIZ_CERTIDAO = '/estado/onr/certidao/pedidos';

/** Reserva do imóvel não caduca. CNS/dia não identifica imóvel e não restringe outras matrículas. */
export function estadoPedidosCertidao(raiz = RAIZ_CERTIDAO) {
  return estadoPedidosVm(raiz);
}

/** Leitura local por intenção; AUSENTE nunca é prova de que o portal não recebeu o ato. */
export async function estadoCertidao(chave, raiz = RAIZ_CERTIDAO) {
  const r = await estadoPedidosCertidao(raiz).ler(chave);
  if (!r) return { estado: 'AUSENTE', chave_idempotencia: chave };
  if (r.chave_idempotencia !== chave) throw new Error('intenção de certidão divergente');
  const campos = ['chave_idempotencia', 'identidade', 'alvo', 'finalidade', 'cns', 'dia', 'criado_em',
    'emolumento_cotado', 'emolumento_debitado', 'saldo_antes', 'saldo_depois', 'debito_divergente', 'protocolo'];
  return { ...Object.fromEntries(campos.filter(k => Object.hasOwn(r, k)).map(k => [k, r[k]])),
    estado: /^P\d{11}D$/.test(r.protocolo ?? '') ? 'PROTOCOLADO' : 'AMBIGUO' };
}
