/** Observador passivo: não navega, não clica, não altera Fetch, cookies ou desafios. */
import { readFile, open } from 'node:fs/promises';
import { createHash, createCipheriv, randomBytes } from 'node:crypto';
import { conectarCdpManterSp } from '../src/sefaz-sp/manter.mjs';
import { comChromeDedicadoSp } from '../src/sefaz-sp/dedicado.mjs';
import { etapaCaptchaSp, metadadosPedidoCaptchaSp, respostaCaptchaSp, conclusaoCaptchaSp, snapshotSessaoGovSp, metadadosHeadersGovSp, metadadosRetornoGovSp, compararContinuidadeGovSp } from '../src/sefaz-sp/diagnostico-captcha.mjs';
const base=process.argv[2], prefixo='diagnostico-captcha-20261105-1750';
if(!process.argv.includes('--observar-sem-acao')||!process.env.RPA_TOKEN)throw Error('OBSERVADOR_SP_EXIGE_ESCOPO');
const key=createHash('sha256').update('sefaz-sp-captcha-diagnostico-v1:'+base+':'+process.env.RPA_TOKEN).digest();let seq=0;
async function salvar(nome,dados){const f=await open(base+'/'+nome,'wx',0o600);try{await f.writeFile(JSON.stringify(dados));await f.sync()}finally{await f.close()}}
async function privado(tipo,dados){const iv=randomBytes(12),c=createCipheriv('aes-256-gcm',key,iv),b=Buffer.concat([c.update(JSON.stringify(dados)),c.final()]);await salvar(prefixo+'-'+(++seq)+'-'+tipo+'.enc',{iv:iv.toString('base64'),tag:c.getAuthTag().toString('base64'),bytes:b.toString('base64')})}
await comChromeDedicadoSp({base,conectar:async browserURL=>{const c=await conectarCdpManterSp({browserURL});return{...c,disconnect:()=>c.fechar()}},executar:async cdp=>{
 await salvar(prefixo+'-reserva.json',{iniciado_em:new Date().toISOString(),hipotese:'Distinguir confirmação recusada pelo hCaptcha de token aprovado consumido/recusado no gov.br',navegacoes:0,cliques_automaticos:0,emissoes:0,solver_pago:0,interceptacao:false});
 const sessoes=new Map(),pedidos=new Map(),extras=new Map(),eventos=[],pendentes=new Set();let falhas=0,terminal=false,pronto=false,snapshot;
 const guardar=p=>{pendentes.add(p);p.catch(()=>falhas++).finally(()=>pendentes.delete(p))};
 const registrarExtra=async k=>{
  const q=pedidos.get(k),e=extras.get(k);if(!q||!e)return;extras.delete(k);
  if(q.etapa!=='CONSUMO_GOVBR'||etapaCaptchaSp(q.url_para_headers??q.url)!=='CONSUMO_GOVBR')return;
  const h=metadadosHeadersGovSp(q.url,e.headers,e.associatedCookies);
  q.pedido.cabecalhos=h;Object.assign(q.pedido,compararContinuidadeGovSp(snapshot,q.pedido,h));
  await privado('CONTINUIDADE_PEDIDO',{pedido_id_local:k,...q.pedido});
 };
 const remover=cdp.ouvir(e=>{
  if(![...sessoes.values()].includes(e.sessionId))return;
  const p=e.params,k=e.sessionId+':'+p.requestId;
  if(e.method==='Network.requestWillBeSentExtraInfo'){
   if(extras.size<100)extras.set(k,p);guardar(registrarExtra(k));
  }
  if(e.method==='Network.requestWillBeSent'){
   if(p.redirectResponse&&pedidos.has(k)){
    const q=pedidos.get(k);q.redirecionamentos++;q.metodo_final=p.request.method;q.url_para_headers=p.request.url;
    guardar(privado('REDIRECIONAMENTO',{pedido_id_local:k,etapa:q.etapa,url_anterior:p.redirectResponse.url,http:p.redirectResponse.status,destino:p.request.url,metodo_seguinte:p.request.method}));
    return;
   }
   const etapa=etapaCaptchaSp(p.request.url);if(!etapa||p.request.method!=='POST')return;
   const pedido=etapa==='CONSUMO_GOVBR'?metadadosPedidoCaptchaSp(p.request.postData):null;
   pedidos.set(k,{etapa,url:p.request.url,pedido,instante:Date.now(),metodo_final:'POST',redirecionamentos:0});
   guardar(privado('PEDIDO',{etapa,url:p.request.url,metodo:'POST',pedido,timestamp:p.timestamp,wallTime:p.wallTime,observado_em:new Date().toISOString()}));
   guardar(registrarExtra(k));
  }
  if(e.method==='Network.responseReceived'&&pedidos.has(k)){
   const q=pedidos.get(k);q.http=p.response.status;q.url_final=p.response.url;
   guardar(privado('HTTP_FINAL',{pedido_id_local:k,etapa:q.etapa,http:q.http,url:q.url_final,metodo:q.metodo_final,redirecionamentos:q.redirecionamentos}));
  }
  if(e.method==='Network.responseReceivedExtraInfo'&&pedidos.get(k)?.etapa==='CONSUMO_GOVBR')guardar(privado('RETORNO_SESSAO',{pedido_id_local:k,http:p.statusCode,...metadadosRetornoGovSp(p.headers)}));
  if(e.method==='Network.loadingFailed'&&pedidos.has(k))guardar(privado('TRANSPORTE_FALHOU',{etapa:pedidos.get(k).etapa,codigo:p.errorText,abortado:p.canceled===true}));
  if(e.method==='Network.loadingFinished'&&pedidos.has(k)&&!pedidos.get(k).concluido){
   const q=pedidos.get(k);q.concluido=true;
   guardar((async()=>{
    const b=await cdp.send('Network.getResponseBody',{requestId:p.requestId},e.sessionId),corpo=Buffer.from(b.body,b.base64Encoded?'base64':'utf8');
    if(corpo.length>2*1024*1024)throw Error('CORPO_DIAGNOSTICO_SP_EXCESSIVO');
    const r={...respostaCaptchaSp(q.etapa,q.http,corpo.toString()),pedido:q.pedido,metodo_http_final:q.metodo_final,redirecionamentos_capturados:q.redirecionamentos,observado_em:new Date().toISOString(),duracao_ms:Date.now()-q.instante};
    await privado('RESPOSTA',{...r,...(q.etapa==='VALIDACAO_HCAPTCHA'?{corpo_base64:corpo.toString('base64')}:{})});eventos.push(r);
    console.log(JSON.stringify({evento:'RESPOSTA_DIAGNOSTICA',etapa:r.etapa,http:r.http,aprovado:r.aprovado,token_emitido:r.token_emitido,erros_govbr:r.erros_govbr}));
    if(r.erros_govbr?.length||r.aprovado===false)terminal=true;
   })());
  }
 });
 try{
  const fim=Date.now()+10*60*1000;
  while(Date.now()<fim&&!terminal){
   const ts=(await cdp.send('Target.getTargets')).targetInfos;
   for(const t of ts){
    let u;try{u=new URL(t.url)}catch{continue}
    const permitido=t.type==='page'&&u.hostname==='sso.acesso.gov.br'||t.type==='iframe'&&(u.hostname==='newassets.hcaptcha.com'||u.hostname.endsWith('.hcaptcha.com'));
    if(!permitido||sessoes.has(t.targetId))continue;
    const s=(await cdp.send('Target.attachToTarget',{targetId:t.targetId,flatten:true})).sessionId;sessoes.set(t.targetId,s);await cdp.send('Network.enable',{},s);
    if(t.type==='page'&&u.hostname==='sso.acesso.gov.br'&&!snapshot){
     const dom=await cdp.send('Runtime.evaluate',{expression:'({url:location.href,csrf:document.querySelector("input[name=_csrf]")?.value??null})',returnByValue:true,timeout:3000},s);
     if(!dom.exceptionDetails){snapshot=snapshotSessaoGovSp({...dom.result.value,cookies:(await cdp.send('Storage.getCookies')).cookies});await privado('SESSAO_ANTES',snapshot)}
    }
   }
   if(!pronto){await privado('OBSERVADOR_PRONTO',{sessoes:sessoes.size,instante:new Date().toISOString()});console.log('SP_CAPTURA_PASSIVA_PRONTA_SEM_ACAO_AUTOMATICA');pronto=true}
   await new Promise(r=>setTimeout(r,500));
  }
 }finally{
  await Promise.allSettled([...pendentes]);remover();
  for(const s of sessoes.values())await cdp.send('Target.detachFromTarget',{sessionId:s}).catch(()=>{});
  const r={estado:conclusaoCaptchaSp(eventos),falhas_captura:falhas,concluido_em:new Date().toISOString(),eventos:eventos.map(({token_sha256,pedido,...r})=>({...r,pedido:pedido?{captcha_presente:pedido.captcha_presente,captcha_tamanho:pedido.captcha_tamanho,csrf_presente:pedido.csrf_presente,operacao:pedido.operacao}:undefined})),navegacoes_automaticas:0,emissoes:0,solver_tarefas:0,custo_externo_reais:0};
  await salvar(prefixo+'-resultado.json',r);console.log(JSON.stringify(r));
 }
}});
