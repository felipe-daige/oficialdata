/** TJTO: sessão gov.br existente. Nunca encerra o Chrome; cookies ficam no navegador.
 *
 * Só toca abas PRÓPRIAS (incidente de 2026-10-09). Uma ficha presa em "carregando" manteve o GPU
 * process do Chrome confiável em 2 núcleos por 9 h; quando o renderer parou de responder, um iframe
 * derrubou o atendente com `Network.enable timed out` — rejeição sem dono dentro do puppeteer — e as
 * abas dele ficaram órfãs. Daí:
 * - `targetFilter`: nunca anexa às abas alheias (nem aos iframes delas);
 * - toda aba aberta aqui fecha no `finally` (sucesso, erro, teto); a reservada pelo PREPARAR fecha
 *   no BUSCAR ou ao vencer a reserva;
 * - fechamento por HTTP (`/json/close`), que funciona com o renderer congelado, e nunca da última
 *   aba — fecharia o Chrome do login confiável;
 * - ids das abas vão para um registro em disco: a partida seguinte fecha as órfãs de um processo morto;
 * - rejeição sem dono não mata o processo: a conexão vira suspeita e o laço reconecta limpando as abas. */
import puppeteer from 'puppeteer-core';
import {mkdir,readFile,readdir,writeFile,rename,rm,stat} from 'node:fs/promises';
import {join} from 'node:path';
const raiz='/dados/app/private/rpa/tjto';
const perfil='/tmp/login-humano-tjsp-eproc-processos/perfil';
const REGISTRO='/tmp/tjto-atendente-abas.json';
// O BUSCAR roda um fetch de até 60 s dentro do `evaluate`: o teto do protocolo fica acima dele.
export const PROTOCOLO=75000;
// O Laravel (`TjtoTransporte`) desiste da resposta em 90 s: pedido que passa disso não serve a ninguém.
const TETO=90000,RESERVA=300000;
const atomico=async(p,d)=>{await writeFile(p+'.tmp',JSON.stringify(d),{mode:0o600});await rename(p+'.tmp',p);};
// Fechar a aba no teto derruba o `goto`/`evaluate` em voo; o `race` já segura a rejeição tardia.
const comTeto=(promessa,ms,motivo)=>Promise.race([promessa,new Promise((_,n)=>{setTimeout(()=>n(Error(motivo)),ms).unref?.();})]);
const dormir=ms=>new Promise(r=>setTimeout(r,ms));
const http=(porta,caminho,metodo='GET')=>fetch(`http://127.0.0.1:${porta}${caminho}`,{method:metodo,signal:AbortSignal.timeout(10000)});
export function validar(p){
 if(!/^[a-f0-9-]{36}$/.test(p?.id??'')||![1,2].includes(p.grau)||!['PREPARAR','BUSCAR','FICHA'].includes(p.acao))throw Error('pedido inválido');
 if(p.acao==='BUSCAR'&&(!Number.isInteger(p.pagina)||p.pagina<1||p.pagina>10000))throw Error('página inválida');
 if(p.acao==='BUSCAR'&&!/^(\d{11}|\d{14})$/.test(p.documento??''))throw Error('documento inválido');
 if(p.acao==='FICHA'&&!/^\d{20}$/.test(p.processo??''))throw Error('processo inválido');
 return p;
}
/** Fecha uma aba pelo id sem passar pelo renderer. Se ela for a última página, abre `about:blank`
 * antes: fechar a última aba encerra o Chrome. Só devolve true quando a aba SUMIU da lista — o
 * `/json/close` responde antes, e a conferência da próxima aba contaria esta como "outra página". */
export async function fecharAba(porta,id){
 try{
  const listar=async()=>(await (await http(porta,'/json/list')).json());
  const lista=await listar();
  if(!lista.some(t=>t.id===id))return true;
  if(!lista.some(t=>t.type==='page'&&t.id!==id))await http(porta,'/json/new?about:blank','PUT');
  if(!(await http(porta,`/json/close/${id}`)).ok)return false;
  for(let i=0;i<50;i++){if(!(await listar()).some(t=>t.id===id))return true;await dormir(100);}
  return false;
 }catch{return false;}
}
/** Dono das abas. Passa no filtro: o próprio browser; aba própria; aba nova enquanto o `newPage` dela
 * está em voo; e alvo cujo PAI já passou (iframe, worker, a página dentro do alvo `tab`). Iframe de
 * aba alheia não passa: além de não anexar, o `connect` deixaria de esperar por ele na partida. */
export async function criarDono(registro=REGISTRO){
 const ids=new Set(),aceitos=new Set();let abrindo=0;
 try{for(const id of JSON.parse(await readFile(registro,'utf8')))ids.add(id);}catch{}
 const gravar=()=>atomico(registro,[...ids]);
 const pai=t=>{try{const s=t._session(),ps=s?.parentSession();return ps&&ps!==s?ps._target()._targetId:null;}catch{return null;}};
 return{ids,aceitos,
  filtro:t=>{
   if(t.type()==='browser'||ids.has(t._targetId)||aceitos.has(t._targetId))return true;
   // O alvo `tab` da aba nova chega com URL vazia; a página dentro dele, com `about:blank`.
   const p=pai(t),nova=abrindo>0&&['','about:blank'].includes(t.url())&&['page','tab'].includes(t.type());
   if(!nova&&!(p&&(ids.has(p)||aceitos.has(p))))return false;
   aceitos.add(t._targetId);return true;
  },
  async abrir(b){abrindo++;let q;try{q=await b.newPage();}finally{abrindo--;}ids.add(q.target()._targetId);await gravar();return q;},
  async fechar(porta,q){const id=q?.target()._targetId;if(!id||!ids.has(id))return true;if(!await fecharAba(porta,id))return false;ids.delete(id);await gravar();return true;},
  async fecharTodas(porta){for(const id of[...ids])if(await fecharAba(porta,id))ids.delete(id);await gravar();return ids.size===0;},
 };
}
export const conectar=(porta,dono,{protocolTimeout=PROTOCOLO}={})=>(dono.aceitos.clear(),
 comTeto(puppeteer.connect({browserURL:`http://127.0.0.1:${porta}`,defaultViewport:null,protocolTimeout,targetFilter:dono.filtro}),30000,'conexão travou'));
const entrada=g=>`https://eproc${g}.tjto.jus.br/eprocV2_prod_${g}grau/externo_controlador.php?acao=tjto@md_tjto_consulta_publica/listar`;
const ficha=(g,n,s)=>`https://eproc${g}.tjto.jus.br/consulta_publica/${g}G/processo/${n}/${s}`;
const desligar=async b=>{try{await b?.disconnect();}catch{}};
const registrar=(tipo,e,p)=>console.error(JSON.stringify({ts:new Date().toISOString(),acao:p?.acao,grau:p?.grau,tipo,etapa:String(e?.message??e).replace(/https?:[^ ]+/g,'[url]').slice(0,160)}));
export async function executar(){
 for(const d of ['pedidos','respostas'])await mkdir(join(raiz,d),{recursive:true,mode:0o700});
 const dono=await criarDono();const reservas=new Map();
 let b,porta,suspeita=false,parar=false,ultimo=0,reconexao=0;
 process.once('SIGTERM',()=>{parar=true;});process.once('SIGINT',()=>{parar=true;});
 process.on('unhandledRejection',e=>{registrar('rejeicao_sem_dono',e);suspeita=true;});
 const ocupado=g=>{const r=reservas.get(g);return !!r&&Date.now()-r.ts<RESERVA;};
 // Chrome que não deixa fechar a aba está em apuros: o id fica no registro e a conexão é refeita.
 const fechar=async q=>{if(!await dono.fechar(porta,q)){registrar('aba_nao_fechou','HTTP do Chrome sem resposta');suspeita=true;}};
 const liberar=async g=>{const r=reservas.get(g);reservas.delete(g);if(r)await fechar(r.q);};
 const comAba=async(fn,motivo)=>{const q=await dono.abrir(b);try{return await comTeto(fn(q),TETO,motivo);}finally{await fechar(q);}};
 const preparar=async(q,g)=>{
 await q.goto(entrada(g),{waitUntil:'networkidle2',timeout:45000});
 // A aplicação pode expirar apesar de ping. Reentrada somente pelo broker TJTO medido.
 if(!await q.$('#cpf')){
  const link=await q.$('a[href^="https://idp.tjto.jus.br/connect/authorize"]');
  if(link){await q.goto(await link.evaluate(a=>a.href),{waitUntil:'networkidle2',timeout:45000});}
 }
 if(new URL(q.url()).hostname!==`eproc${g}.tjto.jus.br`)throw Error('login humano necessário');
 await q.waitForSelector('#cpf',{timeout:10000});
 };
 const atender=async p=>{
 if(p.acao==='PREPARAR'){
 if(ocupado(p.grau))throw Error('grau ocupado');
 await liberar(p.grau);const q=await dono.abrir(b);
 try{await comTeto((async()=>{
 await preparar(q,p.grau);await q.waitForFunction(()=>document.readyState==='complete'&&typeof window.jQuery==='function',{timeout:20000});await dormir(500);await q.evaluate(()=>{document.querySelector('#aba_ativa').value='3';return eproc.ajax.load('ajax-tab-panel-3',document.querySelector('#urlTab').value+'&tabId=3');});await q.waitForSelector('#txtCpfCnpj',{timeout:20000});
 await q.waitForFunction(()=>[...document.querySelectorAll('iframe')].some(f=>f.src.includes('/recaptcha/api2/anchor')),{timeout:20000});
 })(),TETO,'preparar travou');}catch(e){await fechar(q);throw e;}
 // A aba fica aberta só até o BUSCAR deste pedido ou o vencimento da reserva.
 reservas.set(p.grau,{id:p.id,ts:Date.now(),q});
 return{sessao:p.id,sitekey:q.frames().map(f=>{try{return new URL(f.url()).searchParams.get('k');}catch{return null;}}).find(Boolean),url:entrada(p.grau)};
 }
 if(p.acao==='BUSCAR'){
 const res=reservas.get(p.grau);
 // Reserva de outro pedido não é tocada aqui.
 if(res?.id!==p.sessao)throw Error('reserva inválida');
 try{
 if(Date.now()-res.ts>RESERVA)throw Error('reserva vencida');
 return await comTeto((async()=>{
 if(!await res.q.$('#txtCpfCnpj'))throw Error('sessão indisponível');
 return res.q.evaluate(async ({documento,token,pagina})=>{
 document.querySelector('#txtCpfCnpj').value=documento;document.querySelector('#tokenReCaptchaV2').value=token;document.querySelector('#bolConsultar').value='true';
 const dt=$('#tblProcessosPorCpfCnpj').DataTable();const data=new URLSearchParams($('#frmConsultaP').serialize());data.set('draw','2');data.set('start',String((pagina-1)*100));data.set('length','100');data.set('columns[0][data]','NumProcesso');data.set('order[0][column]','0');data.set('order[0][dir]','asc');
 const resp=await fetch(dt.ajax.url(),{method:'POST',body:data,signal:AbortSignal.timeout(60000)});return{http:resp.status,corpo:await resp.text()};
 },p);
 })(),TETO,'busca travou');
 }finally{await liberar(p.grau);}
 }
 if(ocupado(p.grau))throw Error('grau ocupado');
 return comAba(async q=>{await preparar(q,p.grau);const r={};for(const s of['informacoes_adicionais','partes','eventos']){const resp=await q.goto(ficha(p.grau,p.processo,s),{waitUntil:'domcontentloaded',timeout:45000});if(resp.status()!==200)throw Error('ficha recusada');r[s]=await q.content();}return r;},'ficha travou');
 };
 try{while(!parar){
 try{
 if(suspeita||!b?.connected){
 // Reconexão sempre limpa: abas da conexão anterior (e órfãs de um processo morto) fecham antes.
 // No máximo uma a cada 30 s — a própria desconexão pode soltar rejeições e não pode virar laço.
 const espera=reconexao+30000-Date.now();if(espera>0)await dormir(espera);reconexao=Date.now();
 suspeita=false;reservas.clear();await desligar(b);b=null;
 porta=(await readFile(join(perfil,'DevToolsActivePort'),'utf8')).split('\n')[0];
 if(!await dono.fecharTodas(porta))registrar('abas_proprias_abertas',`${dono.ids.size} sem fechar`);
 b=await conectar(porta,dono);
 }
 for(const g of[...reservas.keys()])if(!ocupado(g))await liberar(g);
 if(Date.now()-ultimo>120000){const graus={};for(const g of[1,2]){try{const res=reservas.get(g);if(res){graus[g]=!!await comTeto(res.q.$('#cpf'),15000,'aba reservada não respondeu');continue;}await comAba(q=>preparar(q,g),'keep-alive travou');graus[g]=true;}catch(e){registrar('keep_alive',e,{grau:g});graus[g]=false;}}await atomico(join(raiz,'status.json'),{ts:new Date().toISOString(),graus});ultimo=Date.now();}
 for(const nome of(await readdir(join(raiz,'pedidos'))).filter(n=>n.endsWith('.json')).sort()){
 const arq=join(raiz,'pedidos',nome),em=arq+'.atendendo';let p;
 try{await rename(arq,em);}catch{continue;}
 try{
 p=validar(JSON.parse(await readFile(em,'utf8')));if(p.id+'.json'!==nome||Math.abs(Date.now()/1000-p.criado_em)>100)throw Error('vencido');
 await atomico(join(raiz,'respostas',nome),await atender(p));
 }catch(e){registrar(e.name,e,p);await atomico(join(raiz,'respostas',nome),{erro:'TJTO indisponível ou sessão expirada.'});}
 finally{await rm(em,{force:true});}
 }
 for(const nome of await readdir(join(raiz,'respostas'))){const p=join(raiz,'respostas',nome);if(Date.now()-(await stat(p)).mtimeMs>180000)await rm(p,{force:true});}
 }catch(e){registrar('laco',e);await rm(join(raiz,'status.json'),{force:true});suspeita=true;await dormir(5000);}
 await dormir(500);
 }}finally{reservas.clear();if(porta)await dono.fecharTodas(porta);await desligar(b);await rm(join(raiz,'status.json'),{force:true});}
}
if(process.argv.includes('--executar'))await executar();
