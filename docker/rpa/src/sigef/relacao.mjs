/** Decide apenas sobre uma relação efetivamente submetida e vinculada ao alvo. */
export function interpretarRelacao(tela, pedido) {
  const falha = codigo => ({estado:'FALHA',codigo});
  if (!tela || /requested URL was rejected|Request Rejected/i.test(tela.texto ?? '')) return falha('F5_REJEITOU');
  if (tela.caminho !== '/consultar/parcelas/' && tela.caminho !== '/consultar/parcelas') return falha('SESSAO_EXPIRADA');
  if (tela.validacaoHttp !== 200 || tela.documento !== pedido.documento || tela.pagina !== pedido.pagina) return falha('ALVO_NAO_COMPROVADO');
  if (!Number.isInteger(tela.resultados) || !Number.isInteger(tela.total) || tela.resultados < 0 || tela.total < 0) return falha('RELACAO_ILEGIVEL');
  if (tela.resultados === 0 && tela.total === 0 && tela.ausenciaExplicita === true && pedido.pagina === 1) {
    return {estado:'VAZIO',documento_consultado:pedido.documento,pagina_atual:1,total_registros:0,total_paginas:1,parcelas:[]};
  }
  if (tela.total === 0 || tela.ausenciaExplicita || !Array.isArray(tela.parcelas) || tela.parcelas.length === 0
    || tela.parcelas.length !== tela.resultados || tela.total < tela.resultados
    || !Number.isInteger(tela.totalPaginas) || tela.totalPaginas < pedido.pagina) return falha('RELACAO_ILEGIVEL');
  const codigos = new Set();
  for (const p of tela.parcelas) {
    if (!/^[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}$/i.test(p.codigo_parcela ?? '')
      || codigos.has(p.codigo_parcela) || p.pagina !== pedido.pagina) return falha('RELACAO_ILEGIVEL');
    codigos.add(p.codigo_parcela);
  }
  return {estado:'SUCESSO',documento_consultado:pedido.documento,pagina_atual:pedido.pagina,
    total_registros:tela.total,total_paginas:tela.totalPaginas,parcelas:tela.parcelas};
}
