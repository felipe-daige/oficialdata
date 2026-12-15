import test from 'node:test';
import assert from 'node:assert/strict';
import {classificar, validarSolucao} from './classificador.mjs';

test('índices da grade são 1-based e limitados; duplicatas não geram cliques extras', () => {
  const task={type:'GridTask',rows:3,columns:3};
  assert.deepEqual(validarSolucao(task,{click:[1,9,1]}),{click:[1,9]});
  for(const click of [[0],[10],[1.5],['1']]) assert.throws(()=>validarSolucao(task,{click}));
});
test('coordenadas inválidas não chegam ao navegador',()=>{
  for(const coordinates of [[],[{x:-1,y:0}],[{x:NaN,y:1}]]) {
    assert.throws(()=>validarSolucao({type:'CoordinatesTask'},{coordinates}));
  }
});
test('deadline vencido ou ledger ausente nunca cria tarefa paga',async()=>{
  let chamadas=0;
  const fetchApi=async()=>{chamadas++;};
  await assert.rejects(classificar({type:'GridTask'},{chave:'teste',prazo:0,fetchApi,registrar:()=>{}}),/TIMEOUT/);
  await assert.rejects(classificar({type:'GridTask'},{chave:'teste',fetchApi}),/LEDGER_AUSENTE/);
  assert.equal(chamadas,0);
});
test('criação ambígua por timeout nunca é repetida',async()=>{
  let chamadas=0;const eventos=[];
  await assert.rejects(classificar({type:'GridTask'}, {
    chave:'teste',registrar:e=>eventos.push(e),
    fetchApi:async()=>{chamadas++;throw Error('rede indisponível');},
  }),/rede indisponível/);
  assert.equal(chamadas,1);assert.equal(eventos[0].evento,'solicitada');
});
test('resultado registra custo real e consulta a mesma tarefa',async()=>{
  const eventos=[],rotas=[];
  const respostas=[{taskId:123,errorId:0},{status:'processing',errorId:0},
    {status:'ready',errorId:0,cost:'0.006',solution:{click:[2]}}];
  const result=await classificar({type:'GridTask',rows:3,columns:3}, {
    chave:'teste',registrar:e=>eventos.push(e),dormir:async()=>{},
    fetchApi:async(url,op)=>{const body=JSON.parse(op.body);rotas.push([url.split('/').pop(),body.taskId]);return {ok:true,json:async()=>respostas.shift()};},
  });
  assert.deepEqual(result,{click:[2]});
  assert.deepEqual(rotas,[['createTask',undefined],['getTaskResult',123],['getTaskResult',123]]);
  assert.equal(eventos.at(-1).custo_usd,'0.006');
});
test('sem solução do classificador é código próprio; outro erro segue recusa',async()=>{
  // 15/12/2026: ERROR_CAPTCHA_UNSOLVABLE na 1ª rodada encerrava a consulta, com 3 rodadas sobrando.
  const rodar=async errorCode=>{const respostas=[{taskId:9,errorId:0},{errorId:12,errorCode}];
    return classificar({type:'GridTask',rows:3,columns:3},{chave:'teste',registrar:()=>{},dormir:async()=>{},
      fetchApi:async()=>({ok:true,json:async()=>respostas.shift()})});};
  await assert.rejects(rodar('ERROR_CAPTCHA_UNSOLVABLE'),/CLASSIFICADOR_SEM_SOLUCAO/);
  await assert.rejects(rodar('ERROR_ZERO_BALANCE'),/CLASSIFICADOR_RECUSOU/);
});
