import test from'node:test';import assert from'node:assert/strict';
import{vigiarSe}from'../src/sefaz-se/medicao.mjs';import{EMISSOR_SE}from'../src/sefaz-se/contrato.mjs';
const documento='63112970000107',corpo=JSON.stringify({cdPessoa:documento,tpPessoa:'PJN'});
function fixture(){let handler;const comandos=[],cliente={on:(_,f)=>handler=f,off:()=>{},send:async(m,p)=>{comandos.push([m,p]);if(m==='Fetch.getResponseBody')return{body:'{}',base64Encoded:false};return{};}};return{cliente,comandos,event:e=>handler(e)};}
test('SE preflight OPTIONS não consome emissão ou download e permite o único POST posterior',async()=>{
 const f=fixture(),tipos=[],g=await vigiarSe(f.cliente,{documento,privado:async t=>tipos.push(t),reservarEmissao:async()=>{},reservarDownload:async()=>{},cookies:async()=>[]});
 const q={url:EMISSOR_SE,method:'OPTIONS'};
 await f.event({requestId:'cors1',request:q});await f.event({requestId:'cors2',responseStatusCode:200,request:q});
 assert.deepEqual(g.estado(),{post:0,get:0,falhou:false});assert.deepEqual(tipos,['CORS_PREFLIGHT','CORS_PREFLIGHT']);
 await f.event({requestId:'post1',networkId:'post',request:{url:EMISSOR_SE,method:'POST',postData:corpo,headers:{}}});
 assert.equal(g.estado().post,1);assert.equal(g.estado().falhou,false);await g.fechar();
});
test('SE reserva e checkpoint são duráveis antes de continuar o único POST',async()=>{
 const f=fixture(),passos=[],g=await vigiarSe(f.cliente,{documento,privado:async t=>passos.push(t),reservarEmissao:async()=>passos.push('RESERVA'),reservarDownload:async()=>{},cookies:async()=>[]});
 const e={requestId:'f1',networkId:'n1',request:{url:EMISSOR_SE,method:'POST',postData:corpo,headers:{}}};await f.event(e);
 assert.deepEqual(passos.slice(0,3),['CHECKPOINT_PRE_EMISSAO','RESERVA','EMISSAO_PEDIDO']);assert.equal(f.comandos.filter(x=>x[0]==='Fetch.continueRequest').length,1);
 await f.event({...e,requestId:'f2'});assert.equal((await g.resultado).estado,'FALHA');assert.equal(f.comandos.filter(x=>x[0]==='Fetch.continueRequest').length,1);await g.fechar();
});
test('SE falha da reserva impede o POST e resposta não pareada não é sucesso',async()=>{
 const f=fixture(),g=await vigiarSe(f.cliente,{documento,privado:async()=>{},reservarEmissao:async()=>{throw Error('RESERVA_FALHOU');},reservarDownload:async()=>{},cookies:async()=>[]});
 await f.event({requestId:'f',networkId:'n',request:{url:EMISSOR_SE,method:'POST',postData:corpo,headers:{}}});assert.equal((await g.resultado).codigo,'RESERVA_FALHOU');assert(!f.comandos.some(x=>x[0]==='Fetch.continueRequest'));await g.fechar();
 const h=fixture(),v=await vigiarSe(h.cliente,{documento,privado:async()=>{},reservarEmissao:async()=>{},reservarDownload:async()=>{},cookies:async()=>[]});
 await h.event({requestId:'f',networkId:'outro',responseStatusCode:200,request:{url:EMISSOR_SE,method:'POST',postData:corpo,headers:{}}});assert.equal((await v.resultado).codigo,'RETORNO_SE_NAO_PAREADO');await v.fechar();
});
