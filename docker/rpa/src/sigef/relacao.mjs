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
    || tela.resultados !== tela.total || tela.parcelas.length > tela.total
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


/** Colunas e paginação medidas na relação própria em 2026-10-06. */
export function interpretarSnapshot(tela, pedido, validacaoHttp) {
  const falha = () => ({estado:'FALHA',codigo:'RELACAO_ILEGIVEL'});
  const pagina = tela?.paginaAtual ?? Number(tela?.paginacao?.find(p=>p.pagina===null&&/^\d+$/.test(p.texto))?.texto ?? 1);
  let parcelas=[],totalPaginas=1;
  if(tela?.total>0){
    const tabela=tela.tabelas?.find(t=>['Nome','Área (ha)','Detentor(a)','CNS','Matrícula'].every(h=>t.headers.includes(h)));
    if(!tabela||!Array.isArray(tabela.linhas)||!tabela.linhas.length)return falha();
    const pos=Object.fromEntries(tabela.headers.map((h,i)=>[h,i]));
    for(const linha of tabela.linhas){
      const codigos=[...new Set(linha.links.map(l=>l.path.match(/^\/geo\/parcela\/detalhe\/([0-9a-f-]{36})\/?$/i)?.[1]).filter(Boolean))];
      const areaTexto=linha.celulas[pos['Área (ha)']];
      const area=typeof areaTexto==='string'?Number(areaTexto.replace(/\./g,'').replace(',','.')):NaN;
      if(codigos.length!==1||!Number.isFinite(area)||area<=0||!linha.celulas[pos.Nome])return falha();
      parcelas.push({codigo_parcela:codigos[0],nome:linha.celulas[pos.Nome],area_ha:area,
        detentor:{nome:linha.celulas[pos['Detentor(a)']],cpf_cnpj:null},cns:linha.celulas[pos.CNS],matricula:linha.celulas[pos['Matrícula']],pagina});
    }
    const numeros=(tela.paginacao??[]).flatMap(p=>[Number(p.pagina),/^\d+$/.test(p.texto)?Number(p.texto):0]);
    totalPaginas=Math.max(1,...numeros.filter(Number.isFinite));
    if(tela.total>parcelas.length&&totalPaginas===1)return falha();
  }
  return interpretarRelacao({...tela,validacaoHttp,pagina,parcelas,totalPaginas},pedido);
}
