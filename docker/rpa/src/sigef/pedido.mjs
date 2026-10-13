/** Entrada sem sessão/credenciais. Pedidos antigos continuam sendo de parcelas. */
export const UUID = /^[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}$/i;

export function validarEntrada(p, operacao = 'parcelas') {
  if (!p || (p.operacao !== undefined && p.operacao !== operacao)) return null;
  if (operacao === 'detalhes') {
    if (typeof p.codigo_parcela !== 'string' || !UUID.test(p.codigo_parcela)
      || p.documento !== undefined || p.pagina !== undefined) return null;
    return {operacao:'detalhes',codigo_parcela:p.codigo_parcela.toLowerCase()};
  }
  if (operacao !== 'parcelas' || typeof p.documento !== 'string'
    || !/^\d{11}(?:\d{3})?$/.test(p.documento) || p.codigo_parcela !== undefined
    || !Number.isInteger(p.pagina) || p.pagina < 1 || p.pagina > 5) return null;
  return {documento:p.documento,pagina:p.pagina};
}
