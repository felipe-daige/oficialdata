import test from 'node:test';import assert from 'node:assert/strict';
import { diagnosticarDedicadoSp } from '../src/sefaz-sp/diagnostico-dedicado.mjs';
const base='/estado/sefaz-sp/autonomia-20261105';
test('SP fora da janela não inicia Chrome nem reserva uma operação', async()=>{
 const r=await diagnosticarDedicadoSp({base,agora:()=>new Date('2026-11-05T03:00:00Z'),consultarAnterior:async()=>null,
  executor:async()=>assert.fail(),reservar:async()=>assert.fail()});
 assert.equal(r.estado,'AGUARDANDO_JANELA_BRT');assert.equal(r.rede,false);
});
test('SP reserva antes da navegação e mantém login200 como sessão inválida',async()=>{
 const passos=[];
 const r=await diagnosticarDedicadoSp({base,agora:()=>new Date('2026-11-05T10:00:00Z'),consultarAnterior:async()=>null,
  reservar:async()=>passos.push('reserva'),executor:async({executar})=>{passos.push('chrome');return executar({});},
  sondar:async()=>{passos.push('sonda');return{estado:'AGUARDANDO_HUMANO',http_entrada:200,autenticado:false,formulario:false,login:true};},
  salvar:async()=>passos.push('resultado')});
 assert.deepEqual(passos,['reserva','chrome','sonda','resultado']);assert.equal(r.estado,'AGUARDANDO_HUMANO');assert.equal(r.emissao,false);
});
test('SP reserva sem conclusão ou corrida nunca produz outra entrada regular',async()=>{
 const opcoes={base,agora:()=>new Date('2026-11-05T10:00:00Z'),executor:async()=>assert.fail()};
 const r=await diagnosticarDedicadoSp({...opcoes,consultarAnterior:async()=>({estado:'EXPERIMENTO_INDETERMINADO_SEM_REPETICAO'})});
 assert.match(r.estado,/SEM_REPETICAO/);
 const corrida=await diagnosticarDedicadoSp({...opcoes,consultarAnterior:async()=>null,reservar:async()=>{throw Object.assign(Error(),{code:'EEXIST'});}});
 assert.equal(corrida.estado,'EXPERIMENTO_JA_RESERVADO_SEM_REPETICAO');
});
test('SP queda do executor é persistida e recuperação posterior não toca a origem',async()=>{
 let gravado;
 const opcoes={base,agora:()=>new Date('2026-11-05T10:00:00Z'),consultarAnterior:async()=>null,reservar:async()=>{},
  executor:async()=>{throw Error('CDP');},salvar:async(_,r)=>{gravado=r;}};
 assert.equal((await diagnosticarDedicadoSp(opcoes)).estado,'EXPERIMENTO_INDETERMINADO_SEM_REPETICAO');
 const r=await diagnosticarDedicadoSp({...opcoes,consultarAnterior:async()=>({...gravado,recuperacao_local:true}),executor:async()=>assert.fail()});
 assert.equal(r.recuperacao_local,true);assert.equal(r.emissao,false);
});
