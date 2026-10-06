import test from 'node:test';
import assert from 'node:assert/strict';
import {interpretarRelacao} from './relacao.mjs';
const pedido={documento:'52998224725',pagina:1};
const negativa={caminho:'/consultar/parcelas/',validacaoHttp:200,documento:pedido.documento,pagina:1,
  resultados:0,total:0,ausenciaExplicita:true,parcelas:[]};
test('ausência exige marcadores, validação e alvo juntos',()=>{
  assert.equal(interpretarRelacao(negativa,pedido).estado,'VAZIO');
  for(const alteracao of [{texto:'The requested URL was rejected'},{documento:'outro'},
    {validacaoHttp:403},{ausenciaExplicita:false},{total:undefined},{caminho:'/'}]) {
    assert.equal(interpretarRelacao({...negativa,...alteracao},pedido).estado,'FALHA');
  }
});
test('relação positiva preserva total e páginas e recusa duplicatas',()=>{
  const parcela={codigo_parcela:'dca4a53a-236c-439e-aaa6-d2bb66a5e179',pagina:1};
  const tela={...negativa,ausenciaExplicita:false,resultados:94,total:94,totalPaginas:10,parcelas:[parcela]};
  assert.equal(interpretarRelacao(tela,pedido).total_registros,94);
  assert.equal(interpretarRelacao({...tela,parcelas:[parcela,parcela]},pedido).estado,'FALHA');
});

test('marcadores do comprovante oficial histórico, com proveniência distinta do robô próprio',async()=>{
  const {readFile}=await import('node:fs/promises');
  const html=await readFile(new URL('../../../../tests/Fixtures/Sigef/negativa-origem-historica.html',import.meta.url),'utf8');
  const tela={...negativa,resultados:Number(html.match(/Resultados:\s*(\d+)/)[1]),
    total:Number(html.match(/Total:\s*(\d+)/)[1]),ausenciaExplicita:/Não foram encontradas parcelas\./.test(html)};
  assert.equal(interpretarRelacao(tela,pedido).estado,'VAZIO');
  assert.equal(interpretarRelacao({...tela,validacaoHttp:null},pedido).estado,'FALHA');
});


test('relação positiva real mantém 94 totais, 10 páginas e 10 parcelas por página',async()=>{
 const {readFile}=await import('node:fs/promises');
 const {interpretarSnapshot}=await import('./relacao.mjs');
 const paginas=[];
 for(const pagina of [1,2]){
  const tela=JSON.parse(await readFile(new URL(`../../../../tests/Fixtures/Sigef/positiva-pagina${pagina}.json`,import.meta.url),'utf8'));
  const r=interpretarSnapshot(tela,{documento:'14972350000124',pagina},200);
  assert.equal(r.estado,'SUCESSO');assert.equal(r.total_registros,94);assert.equal(r.total_paginas,10);
  assert.equal(r.parcelas.length,10);assert.equal(r.pagina_atual,pagina);paginas.push(r.parcelas);
  assert.equal(interpretarSnapshot(tela,{documento:'26427482000154',pagina},200).estado,'FALHA');
  assert.equal(interpretarSnapshot(tela,{documento:'14972350000124',pagina},403).estado,'FALHA');
 }
 assert.equal(paginas[0][0].area_ha,175.6627);
 assert.equal(new Set(paginas.flat().map(p=>p.codigo_parcela)).size,20);
});
test('negativa própria real exige documento correspondente e ausência explícita',async()=>{
 const {readFile}=await import('node:fs/promises');const {interpretarSnapshot}=await import('./relacao.mjs');
 const html=await readFile(new URL('../../../../tests/Fixtures/Sigef/negativa-propria.html',import.meta.url),'utf8');
 const tela={caminho:'/consultar/parcelas',documento:html.match(/value="(\d+)"/)[1],resultados:Number(html.match(/Resultados:\s*(\d+)/)[1]),total:Number(html.match(/Total:\s*(\d+)/)[1]),ausenciaExplicita:html.includes('Não foram encontradas parcelas.'),tabelas:[],paginacao:[]};
 assert.equal(interpretarSnapshot(tela,{documento:'26427482000154',pagina:1},200).estado,'VAZIO');
 assert.equal(interpretarSnapshot({...tela,ausenciaExplicita:false},{documento:'26427482000154',pagina:1},200).estado,'FALHA');
});
