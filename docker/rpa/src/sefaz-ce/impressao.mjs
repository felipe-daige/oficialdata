import{ENTRADA_CE}from'./medicao.mjs';import{identificarHtmlCertidaoCe}from'./documento.mjs';
export const TIPO_HTML_CE='text/html;charset=UTF-8';
export const BRASAO_CE='https://consultapublica.sefaz.ce.gov.br/img/brasao_estado.gif';
export async function imprimirHtmlCe(page,html,brasao,documento){
 const dados=identificarHtmlCertidaoCe(html,documento);
 if(!dados||brasao.length<100||!/^GIF8[79]a$/.test(brasao.subarray(0,6).toString()))throw Error('ORIGINAL_CE_INCOMPLETO');
 await page.setJavaScriptEnabled(false);await page.setRequestInterception(true);
 page.on('request',r=>{if(r.method()==='GET'&&r.url()===ENTRADA_CE)return r.respond({status:200,headers:{'Content-Type':TIPO_HTML_CE},body:html});
  if(r.method()==='GET'&&r.url()===BRASAO_CE)return r.respond({status:200,contentType:'image/gif',body:brasao});return r.abort();});
 await page.goto(ENTRADA_CE,{waitUntil:'networkidle2',timeout:15000});
 const texto=await page.evaluate(()=>document.body.innerText);if(!texto.includes(dados.certidao_codigo)||!texto.includes(documento))throw Error('IMPRESSAO_CE_DIVERGENTE');
 return Buffer.from(await page.pdf({format:'A4',printBackground:true,margin:{top:'12mm',bottom:'12mm',left:'12mm',right:'12mm'}}));
}
