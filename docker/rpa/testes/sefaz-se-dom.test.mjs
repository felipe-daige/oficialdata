import test from 'node:test';import assert from 'node:assert/strict';
import { lerDocumentoEmissorSe } from '../src/sefaz-se/dom.mjs';
const url='https://sic-emissao.apps.sefaz.se.gov.br/private/certidao-negativa';
test('SE não confunde documento do portal pai com formulário no mesmo processo',async()=>{
 const chamadas=[];const cliente={send:async(m,p)=>{chamadas.push([m,p]);return {
  'DOM.getDocument':{root:{documentURL:'https://portais-fazendario.apps.sefaz.se.gov.br/',backendNodeId:1}},
  'DOM.getFrameOwner':{backendNodeId:2},'DOM.describeNode':{node:{contentDocument:{documentURL:url,backendNodeId:3}}},
  'DOM.getOuterHTML':{outerHTML:'<form><input name="cdPessoa"></form>'},
 }[m];}};
 const r=await lerDocumentoEmissorSe({cliente,frameId:'f',url});assert.equal(r.formulario,true);assert.equal(r.metodo,'CONTENT_DOCUMENT_DO_IFRAME');
 assert.deepEqual(chamadas.at(-1),['DOM.getOuterHTML',{backendNodeId:3}]);
});
test('SE aceita cliente OOPIF e recusa documento divergente antes de lê-lo',async()=>{
 const cliente={send:async m=>m==='DOM.getDocument'?{root:{documentURL:url,backendNodeId:4}}:{outerHTML:'<form></form>'}};
 assert.equal((await lerDocumentoEmissorSe({cliente,frameId:'f',url})).metodo,'CLIENT_DO_EMISSOR');
 const ruim={send:async m=>m==='DOM.getDocument'?{root:{documentURL:'https://outro.example'}}:m==='DOM.getFrameOwner'?{backendNodeId:1}:{node:{contentDocument:{documentURL:'https://outro.example'}}}};
 await assert.rejects(()=>lerDocumentoEmissorSe({cliente:ruim,frameId:'f',url}),/DOCUMENTO_DIVERGENTE/);
});
test('SE CDP sem resposta termina com limite e não executa outro comando',async()=>{
 let n=0;await assert.rejects(()=>lerDocumentoEmissorSe({cliente:{send:()=>{n++;return new Promise(()=>{});}},frameId:'f',url,limiteMs:5}),/TEMPO_LIMITADO/);assert.equal(n,1);
});
