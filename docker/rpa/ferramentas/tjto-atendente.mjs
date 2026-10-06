/** TJTO: sessão gov.br existente. Nunca encerra o Chrome; cookies ficam no navegador. */
import puppeteer from 'puppeteer-core';
import {mkdir,readFile,readdir,writeFile,rename,rm} from 'node:fs/promises';
import {join} from 'node:path';
const raiz='/dados/app/private/rpa/tjto';
const atomico=async(p,d)=>{await writeFile(p+'.tmp',JSON.stringify(d),{mode:0o600});await rename(p+'.tmp',p);};
export function validar(p){
 if(!/^[a-f0-9-]{36}$/.test(p?.id??'')||![1,2].includes(p.grau)||!['PREPARAR','BUSCAR','FICHA'].includes(p.acao))throw Error('pedido inválido');
 if(p.acao==='BUSCAR'&&(!Number.isInteger(p.pagina)||p.pagina<1||p.pagina>10000))throw Error('página inválida');
 if(p.acao==='BUSCAR'&&!/^(\d{11}|\d{14})$/.test(p.documento??''))throw Error('documento inválido');
 if(p.acao==='FICHA'&&!/^\d{20}$/.test(p.processo??''))throw Error('processo inválido');
 return p;
}
const entrada=g=>`https://eproc${g}.tjto.jus.br/eprocV2_prod_${g}grau/externo_controlador.php?acao=tjto@md_tjto_consulta_publica/listar`;
const ficha=(g,n,s)=>`https://eproc${g}.tjto.jus.br/consulta_publica/${g}G/processo/${n}/${s}`;
const dormir=ms=>new Promise(r=>setTimeout(r,ms));
export async function executar(){
 for(const d of ['pedidos','respostas'])await mkdir(join(raiz,d),{recursive:true,mode:0o700});
 let b;const abas=new Map(),reservas=new Map();let parar=false,ultimo=0;
 process.once('SIGTERM',()=>{parar=true;});process.once('SIGINT',()=>{parar=true;});
 const preparar=async g=>{
 let q=abas.get(g);if(!q||q.isClosed()){q=await b.newPage();abas.set(g,q);}
 await q.goto(entrada(g),{waitUntil:'networkidle2',timeout:45000});
 // A aplicação pode expirar apesar de ping. Reentrada somente pelo broker TJTO medido.
 if(!await q.$('#cpf')){
  const link=await q.$('a[href^="https://idp.tjto.jus.br/connect/authorize"]');
  if(link){await q.goto(await link.evaluate(a=>a.href),{waitUntil:'networkidle2',timeout:45000});}
 }
 if(new URL(q.url()).hostname!==`eproc${g}.tjto.jus.br`)throw Error('login humano necessário');
 await q.waitForSelector('#cpf',{timeout:10000});
 return q;
 };
 try{while(!parar){
 try{
 if(!b?.connected){const port=(await readFile('/tmp/login-humano-tjsp-eproc-processos/perfil/DevToolsActivePort','utf8')).split('\n')[0];b=await puppeteer.connect({browserURL:`http://127.0.0.1:${port}`,defaultViewport:null,protocolTimeout:90000});}
 if(Date.now()-ultimo>120000){const graus={};for(const g of[1,2]){try{const res=reservas.get(g);if(res&&Date.now()-res.ts<300000){graus[g]=!!await abas.get(g)?.$('#cpf');continue;}reservas.delete(g);await preparar(g);graus[g]=true;}catch{graus[g]=false;}}await atomico(join(raiz,'status.json'),{ts:new Date().toISOString(),graus});ultimo=Date.now();}
 for(const nome of(await readdir(join(raiz,'pedidos'))).filter(n=>n.endsWith('.json')).sort()){
 const arq=join(raiz,'pedidos',nome),em=arq+'.atendendo';let p;
 try{await rename(arq,em);}catch{continue;}
 try{
 p=validar(JSON.parse(await readFile(em,'utf8')));if(p.id+'.json'!==nome||Math.abs(Date.now()/1000-p.criado_em)>100)throw Error('vencido');
 let q=abas.get(p.grau);let r;
 if(p.acao==='PREPARAR'){
 if(reservas.has(p.grau)&&Date.now()-reservas.get(p.grau).ts<300000)throw Error('grau ocupado');
 q=await preparar(p.grau);await q.waitForFunction(()=>document.readyState==='complete'&&typeof window.jQuery==='function',{timeout:20000});await dormir(500);await q.evaluate(()=>{document.querySelector('#aba_ativa').value='3';return eproc.ajax.load('ajax-tab-panel-3',document.querySelector('#urlTab').value+'&tabId=3');});await q.waitForSelector('#txtCpfCnpj',{timeout:20000});
 await q.waitForFunction(()=>[...document.querySelectorAll('iframe')].some(f=>f.src.includes('/recaptcha/api2/anchor')),{timeout:20000});
 reservas.set(p.grau,{id:p.id,ts:Date.now()});
 r={sessao:p.id,sitekey:q.frames().map(f=>{try{return new URL(f.url()).searchParams.get('k');}catch{return null;}}).find(Boolean),url:entrada(p.grau)};
 }else if(p.acao==='BUSCAR'){
 if(reservas.get(p.grau)?.id!==p.sessao||Date.now()-reservas.get(p.grau).ts>300000)throw Error('reserva inválida');
 if(!q||q.isClosed()||!await q.$('#txtCpfCnpj'))throw Error('sessão indisponível');
 r=await q.evaluate(async ({documento,token,pagina})=>{
 document.querySelector('#txtCpfCnpj').value=documento;document.querySelector('#tokenReCaptchaV2').value=token;document.querySelector('#bolConsultar').value='true';
 const dt=$('#tblProcessosPorCpfCnpj').DataTable();const data=new URLSearchParams($('#frmConsultaP').serialize());data.set('draw','2');data.set('start',String((pagina-1)*100));data.set('length','100');data.set('columns[0][data]','NumProcesso');data.set('order[0][column]','0');data.set('order[0][dir]','asc');
 const resp=await fetch(dt.ajax.url(),{method:'POST',body:data,signal:AbortSignal.timeout(60000)});return{http:resp.status,corpo:await resp.text()};
 },p);reservas.delete(p.grau);
 }else{
 if(reservas.has(p.grau)&&Date.now()-reservas.get(p.grau).ts<300000)throw Error('grau ocupado');
 q=await preparar(p.grau);r={};for(const s of['informacoes_adicionais','partes','eventos']){const resp=await q.goto(ficha(p.grau,p.processo,s),{waitUntil:'domcontentloaded',timeout:45000});if(resp.status()!==200)throw Error('ficha recusada');r[s]=await q.content();}
 }
 await atomico(join(raiz,'respostas',nome),r);
 }catch(e){console.error(JSON.stringify({acao:p?.acao,grau:p?.grau,tipo:e.name,etapa:String(e.message).replace(/https?:[^ ]+/g,'[url]').slice(0,160)}));await atomico(join(raiz,'respostas',nome),{erro:'TJTO indisponível ou sessão expirada.'});}
 finally{await rm(em,{force:true});}
 }
 for(const nome of await readdir(join(raiz,'respostas'))){const p=join(raiz,'respostas',nome);const{stat}=await import('node:fs/promises');if(Date.now()-(await stat(p)).mtimeMs>180000)await rm(p,{force:true});}
 }catch{await rm(join(raiz,'status.json'),{force:true});b?.disconnect();b=null;}
 await dormir(500);
 }}finally{for(const q of abas.values())if(!q.isClosed())await q.close();b?.disconnect();await rm(join(raiz,'status.json'),{force:true});}
}
if(process.argv.includes('--executar'))await executar();
