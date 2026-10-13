import test from 'node:test';
import assert from 'node:assert/strict';
import {tipoDesafio, capturarZona, clicarNoQuadro, capturarReferencia} from './desafio.mjs';
const rect = {x:10,y:10,width:500,height:470};
const canvas = {instrucao:'Selecione o veículo que poderia ser rebocado por este',grade:rect,submit:rect,tiles:[]};
test('referência invisível de etapa anterior não gera screenshot com tamanho zero', async () => {
  for(const referencia of [null,{...rect,width:0},{...rect,height:0}]) {
    assert.equal(await capturarReferencia(referencia,async()=>assert.fail('não capturar')),null);
  }
  assert.equal(await capturarReferencia(rect,async r=>{assert.deepEqual(r,rect);return 'imagem';}),'imagem');
});
test('canvas real SIGEF com instrução Selecione é tarefa de coordenadas', () => {
  assert.equal(tipoDesafio(canvas),'CoordinatesTask');
  for(const instrucao of ['Clique no objeto','Select the object','Toque no objeto','Encontre o veículo que este poderia mover','Find the object']) {
    assert.equal(tipoDesafio({...canvas,instrucao}),'CoordinatesTask');
  }
});
test('grade preservada; arraste, desenho, formato desconhecido e DOM incompleto não gastam', () => {
  assert.equal(tipoDesafio({...canvas,tiles:Array(9).fill(rect)}),'GridTask');
  for(const alteracao of [{instrucao:'Selecione e arraste o objeto'},{instrucao:'Click and drag'},
    {instrucao:'Desenhe um círculo'},{instrucao:'Rotate the object'},{instrucao:'Resolva'},
    {grade:{...rect,width:0}},{submit:null},{tiles:Array(4).fill(rect)},{instrucao:''}]) {
    assert.equal(tipoDesafio({...canvas,...alteracao}),null);
  }
});

import {abrirFormularioComRecuperacao} from './navegador.mjs';
test('F5 antes do formulário reabre uma vez; falhas de captcha e sessão não repetem', async () => {
  let chamadas=0;const eventos=[];
  assert.equal(await abrirFormularioComRecuperacao(async()=>{if(++chamadas===1)throw Error('F5_REJEITOU');return 'pronto';},e=>eventos.push(e)),'pronto');
  assert.equal(chamadas,2);assert.equal(eventos.length,1);
  for(const codigo of ['F5_REJEITOU','SESSAO_EXPIRADA','CLASSIFICADOR_RECUSOU']) {
    chamadas=0;
    await assert.rejects(abrirFormularioComRecuperacao(async()=>{chamadas++;throw Error(codigo);},async()=>{}),new RegExp(codigo));
    assert.equal(chamadas,codigo==='F5_REJEITOU'?2:1);
  }
});

test('captura não expande viewport e refaz imagem se popup mudou durante screenshot', async () => {
  const quadros=[{x:107,y:16,sx:0,sy:425,largura:800,altura:600},{x:107,y:-8,sx:0,sy:425,largura:800,altura:600}];
  let leituras=0;const parametros=[];
  const data=await capturarZona(rect,{lerQuadro:async()=>quadros[Math.min(leituras++,1)],cmd:async(m,p)=>{parametros.push(p);return {data:'imagem'+parametros.length};}});
  assert.equal(data,'imagem2');assert.equal(parametros.length,2);
  assert.equal(parametros[0].captureBeyondViewport,false);
  assert.equal(parametros[1].clip.y,427);
});
test('cliques usam posição atual e recusam desafio oculto ou fora da tela', async () => {
  const clicados=[];const quadro={x:107,y:-8,sx:0,sy:425,largura:800,altura:600};
  await clicarNoQuadro({x:100,y:100},{lerQuadro:async()=>quadro,clicar:async(x,y)=>clicados.push([x,y])});
  assert.deepEqual(clicados,[[207,92]]);
  await assert.rejects(clicarNoQuadro({x:100,y:700},{lerQuadro:async()=>quadro,clicar:async()=>assert.fail('não clicar')}),/DESAFIO_FORA_DA_TELA/);
  await assert.rejects(capturarZona(rect,{lerQuadro:async()=>({...quadro,y:-10000}),cmd:async()=>assert.fail('não capturar')}),/DESAFIO_FORA_DA_TELA/);
});
