import test from 'node:test';import assert from 'node:assert/strict';import {observarValidacao} from './validacao.mjs';
const origem='https://sigef.incra.gov.br';
const enviar=(ws,method,params)=>ws.dispatchEvent(new MessageEvent('message',{data:JSON.stringify({method,params})}));
const aguardar=()=>new Promise(r=>setImmediate(r));
test('resposta vazia oficial sobrevive à navegação sem alterar submit',async()=>{
 const ws=new EventTarget(),chamadas=[];
 const s={ws,cmd:async(m,p)=>{chamadas.push([m,p]);return {body:'',base64Encoded:false};}};
 const o=await observarValidacao(s,origem,async()=>{});
 enviar(ws,'Network.responseReceived',{requestId:'validar',response:{url:origem+'/recaptcha/validacao',status:200}});
 enviar(ws,'Network.responseReceived',{requestId:'pesquisa',type:'Document',response:{url:origem+'/consultar/parcelas',status:200}});
 enviar(ws,'Network.loadingFinished',{requestId:'validar'});await aguardar();
 assert.deepEqual(o.ler(),{validacao:{http:200,valida:true},navegou:true});
 assert.equal(chamadas[0][1].enableDurableMessages,true);o.fechar();
});
test('corpo perdido, F5 HTTP200 e HTTP400 não habilitam sucesso',async()=>{
 for(const body of [null,'Request Rejected','']){
  const ws=new EventTarget(),s={ws,cmd:async(m)=>{if(m==='Network.enable')return {};if(body===null)throw Error('evicted');return {body,base64Encoded:false};}};
  const o=await observarValidacao(s,origem,async()=>{});
  enviar(ws,'Network.responseReceived',{requestId:'v',response:{url:origem+'/recaptcha/validacao',status:body===''?400:200}});
  enviar(ws,'Network.loadingFinished',{requestId:'v'});await aguardar();
  assert.notEqual(o.ler().validacao?.valida,true);o.fechar();
 }
});
