/** Família negativa CADINE medida. Não infere situação a partir do nome da rota. */
export function identificarHtmlCertidaoCe(bytes, documento) {
 const texto=bytes.toString('utf8').replace(/<!--[\s\S]*?-->/g,'').replace(/<(script|style)\b[^>]*>[\s\S]*?<\/\1>/gi,' ')
  .replace(/<[^>]+>/g,' ').replace(/&nbsp;/gi,' ').replace(/&Aacute;/g,'Á').replace(/&aacute;/g,'á');
 return identificarTextoCertidaoCe(texto,documento);
}
export function identificarTextoCertidaoCe(texto,documento){
 const t=texto.normalize('NFD').replace(/[\u0300-\u036f]/g,'').replace(/\s+/g,' ').trim();
 const codigo=t.match(/Certidao Negativa de Debitos Estaduais\s+(\d{10,24})/i)?.[1];
 const alvo=t.match(/CNPJ\s*\/\s*CPF:\s*([\d.\/-]+)/i)?.[1]?.replace(/[.\/-]/g,'');
 const e=t.match(/EMITIDA VIA INTERNET EM\s*(\d{2})\s*\/\s*(\d{2})\s*\/\s*(\d{4})/i);
 const v=t.match(/VALIDA ATE\s*(\d{2})\/(\d{2})\/(\d{4})/i);
 if(!/^\d{14}$/.test(documento)||alvo!==documento||!codigo||!e||!v||!t.includes('Procuradoria Geral do Estado')
  ||!t.includes('CADINE')||!t.includes('verificou-se nada existir')||!t.includes('www.sefaz.ce.gov.br'))return null;
 const data=x=>{const s=`${x[3]}-${x[2]}-${x[1]}`,d=new Date(s+'T00:00:00Z');return Number.isFinite(d.getTime())&&d.toISOString().slice(0,10)===s?s:null;};
 const inicio=data(e),fim=data(v);if(!inicio||!fim||fim<inicio)return null;
 return{documento,situacao:'NEGATIVA',certidao_codigo:codigo,data_emissao:inicio,data_validade:fim,validade_calculada:false,escopo:'cadine_fazenda_publica_estadual'};
}
