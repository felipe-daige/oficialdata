import test from 'node:test';import assert from 'node:assert/strict';import {EventEmitter} from 'node:events';
import {capturarRedeRo} from '../src/sefaz-ro/rede.mjs';
const url='https://portalcontribuinte.sefin.ro.gov.br/Publico/certidaoNegativaResultado.jsp';
async function fixture(t,falha=false){const cdp=new EventEmitter(),privados=[];cdp.send=async()=>{};const rede=await capturarRedeRo(cdp,url,async(tipo,e)=>{if(falha)throw Error('disco');privados.push([tipo,e]);});t.after(()=>rede.fechar());return{cdp,rede,privados};}
test('RO correlaciona ExtraInfo anterior ao pedido; cookies ficam só na captura privada',async t=>{
 const f=await fixture(t);f.cdp.emit('Network.requestWillBeSentExtraInfo',{requestId:'r',headers:{Cookie:'SEGREDO','Sec-Fetch-Site':'same-origin'}});f.cdp.emit('Network.requestWillBeSent',{requestId:'r',request:{url,method:'POST'}});f.cdp.emit('Network.responseReceivedExtraInfo',{requestId:'r',statusCode:302,headers:{'Set-Cookie':'SEGREDO'}});await f.rede.drenar();assert.equal(f.privados.length,3);assert.equal(f.privados[1][1].headers['Sec-Fetch-Site'],'same-origin');assert.equal(f.rede.resumo().headers_resposta_observados,true);assert.equal(JSON.stringify(f.rede.resumo()).includes('SEGREDO'),false);
});
test('RO mantém redirects do mesmo requestId e ignora cookies de terceiros',async t=>{
 const f=await fixture(t);f.cdp.emit('Network.requestWillBeSentExtraInfo',{requestId:'terceiro',headers:{Cookie:'OUTRO'}});f.cdp.emit('Network.requestWillBeSent',{requestId:'r',request:{url,method:'POST'}});f.cdp.emit('Network.requestWillBeSent',{requestId:'r',redirectResponse:{status:302},request:{url:url+'?retorno',method:'GET'}});await f.rede.drenar();assert.equal(f.privados.length,2);assert.equal(f.privados[1][1].redirectResponse.status,302);assert.equal(JSON.stringify(f.privados).includes('OUTRO'),false);
});
test('RO ausência de ExtraInfo não prova cabeçalho ausente; falha de disco interrompe diagnóstico',async t=>{
 const f=await fixture(t,true);f.cdp.emit('Network.requestWillBeSent',{requestId:'r',request:{url,method:'POST'}});await assert.rejects(f.rede.drenar(),/PERSISTENCIA_REDE_RO/);assert.equal(f.rede.resumo().headers_pedido_observados,false);assert.equal(f.rede.resumo().falha_persistencia,true);
});
