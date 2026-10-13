/** DOM homologado em 2026-10-07. Só quatro seções; coordenadas não entram no JSON. */
import {UUID} from './pedido.mjs';
export const SECOES_DETALHES = ['Informações da parcela','Informações da Área Georreferenciada','Identificação do(a) detentor(a)','Informações de Registro'];
export const SCRIPT_DETALHES = `(()=>{
 const texto=e=>e.innerText.trim();
 const titulos=${JSON.stringify(SECOES_DETALHES)};
 return {caminho:location.pathname,texto:document.body.innerText.slice(0,1800),
 secoes:[...document.querySelectorAll('.panel.dv-expandable')].map(p=>({
 titulo:texto(p.querySelector('.panel-header')),
 tabelas:[...p.querySelectorAll('table')].map(t=>({headers:[...t.querySelectorAll('thead th')].map(texto),
 linhas:[...t.querySelectorAll('tbody tr')].map(tr=>[...tr.querySelectorAll('th,td')].map(texto))}))
 })).filter(s=>titulos.includes(s.titulo))};
})()`;
const texto=v=>typeof v==='string'&&v.trim()?v.trim():null;
const atributos=secao=>{
 const campos={};
 for(const t of secao.tabelas??[])for(const linha of t.linhas??[]){
  if(linha.length!==2||!texto(linha[0]))continue;
  if(Object.hasOwn(campos,linha[0]))throw Error('CAMPO_DUPLICADO');
  campos[linha[0]]=texto(linha[1]);
 }
 return campos;
};

export function interpretarDetalhes(tela, pedido) {
 const falha=codigo=>({estado:'FALHA',codigo});
 const codigo=pedido?.codigo_parcela?.toLowerCase();
 if(!codigo||!UUID.test(codigo))return falha('PARAMETRO_INVALIDO');
 if(/Request Rejected|requested URL was rejected/i.test(tela?.texto??''))return falha('F5_REJEITOU');
 if(tela?.caminho!==`/geo/parcela/detalhe/${codigo}/`)return falha('UUID_NAO_COMPROVADO');
 try{
  if(!Array.isArray(tela.secoes))return falha('FICHA_INCOMPLETA');
  const secoes=SECOES_DETALHES.map(t=>{
   const encontrados=tela.secoes.filter(s=>s.titulo===t);
   if(encontrados.length!==1)throw Error('FICHA_INCOMPLETA');return encontrados[0];
  });
  const p=atributos(secoes[0]),a=atributos(secoes[1]),r=atributos(secoes[3]);
  if(p.Código?.toLowerCase()!==codigo)return falha('UUID_DIVERGENTE');
  const area=p['Área']?.match(/^([\d.,]+)\s+ha$/)?.[1];
  const n=area?Number(area.replace(/\./g,'').replace(',','.')):NaN;
  if(!Number.isFinite(n)||n<=0||!p.Denominação||!p.Situação||!p['Responsável Técnico(a)']
   ||!a.Denominação||!a.Situação||!a.Natureza||!Object.keys(r).length)return falha('FICHA_INCOMPLETA');
  const det=secoes[2].tabelas?.filter(t=>t.headers?.join('|')==='Nome|CPF/CNPJ');
  if(det?.length!==1||!det[0].linhas?.length)return falha('DETENTORES_ILEGIVEIS');
  const detentores=det[0].linhas.map(l=>{
   if(l.length!==2||!texto(l[0])||!texto(l[1]))throw Error('DETENTORES_ILEGIVEIS');
   return {nome:texto(l[0]),cpf_cnpj:texto(l[1])};
  });
  const situacao=p.Situação.split('\n').map(s=>s.trim()).filter(Boolean);
  const registro={cartorio:r.Cartório??null,municipio_uf:r['Município - UF']??null,
   cns:r['Código Nacional de Serventia (CNS)']??null,matricula:r['Matrícula']??r['Transcrição']??null,
   situacao:r['Situação do Registro']??null};
  if(!Object.values(registro).some(Boolean)||/\(\s*\d+\s+de\s+\d+\)/i.test(registro.matricula??''))return falha('REGISTRO_ILEGIVEL');
  return {estado:'SUCESSO',codigo_parcela_consultado:codigo,secoes_lidas:SECOES_DETALHES,
   informacoes_parcela:{codigo,denominacao:p.Denominação,area,data_entrada:p['Data de Entrada']??null,
    situacao:situacao[0],mensagem:situacao.slice(1).join(' ')||null,
    responsavel_tecnico:p['Responsável Técnico(a)'],documento_rt:p['Documento de RT']??null},
   registro,area_georreferenciada:{denominacao:a.Denominação,situacao:a.Situação,natureza:a.Natureza,
    codigo_imovel:a['Código do Imóvel (SNCR/INCRA)']??null,numero_parcelas:a['Número parcelas']??null},
   identificacao_detentor:detentores};
 }catch(e){return falha(['DETENTORES_ILEGIVEIS','CAMPO_DUPLICADO'].includes(e.message)?e.message:'FICHA_INCOMPLETA');}
}

/** Ausência só após nova pesquisa pelo código e validação oficial do captcha. */
export function interpretarPesquisaDetalhes(tela, pedido, validacaoHttp) {
 const codigo=pedido.codigo_parcela?.toLowerCase();
 if(validacaoHttp!==200||!codigo||tela?.codigoParcela?.toLowerCase()!==codigo
  ||!['/consultar/parcelas','/consultar/parcelas/'].includes(tela?.caminho))return {estado:'FALHA',codigo:'UUID_NAO_COMPROVADO'};
 if(tela.resultados===0&&tela.total===0&&tela.ausenciaExplicita===true)return {
  estado:'VAZIO',codigo_parcela_consultado:codigo,ausencia_explicita:true,mensagem:'Não foram encontradas parcelas.'};
 const links=tela.tabelas?.flatMap(t=>(t.linhas??[]).flatMap(l=>l.links??[]))??[];
 const caminho=`/geo/parcela/detalhe/${codigo}/`;
 if(tela.resultados!==1||tela.total!==1||tela.ausenciaExplicita||!links.some(l=>l.path===caminho))return {estado:'FALHA',codigo:'UUID_EXATO_NAO_ENCONTRADO'};
 return {estado:'ABRIR',caminho};
}
