import test from 'node:test';
import assert from 'node:assert/strict';
import {mkdtemp,writeFile,readFile,rm,access} from 'node:fs/promises';
import {tmpdir} from 'node:os';
import {join} from 'node:path';
import {validarEnvelope,executarAtendente} from './atendente.mjs';
const id='1fb51003-7d18-4be4-8cb5-36a653af3f70';
test('envelope recusa adulteração, path traversal e prazo expirado ou excessivo',()=>{
 const p={id,documento:'52998224725',pagina:1,prazo:10000};
 assert.equal(validarEnvelope(p,id,100),true);
 for(const alteracao of [{id:'../segredo'},{documento:52998224725},{pagina:0},{prazo:100},{prazo:999999}])assert.equal(validarEnvelope({...p,...alteracao},id,100),false);
});
test('pedido cancelado nunca alcança navegador e resultado válido é escrito atomicamente',async()=>{
 const pasta=await mkdtemp(join(tmpdir(),'sigef-atendente-'));const controller=new AbortController();let chamadas=0;
 const run=executarAtendente({pasta,signal:controller.signal,consultar:async()=>{chamadas++;return {estado:'FALHA',codigo:'F5_REJEITOU'};}});
 const esperar=async f=>{for(let i=0;i<100;i++){try{if(await f())return;}catch{}await new Promise(r=>setTimeout(r,20));}throw Error('timeout teste');};
 try{
  await esperar(async()=>{await access(join(pasta,'status.json'));return true;});
  await writeFile(join(pasta,'cancelados',id+'.json'),'{}');
  await writeFile(join(pasta,'pedidos',id+'.json'),JSON.stringify({id,documento:'52998224725',pagina:1,prazo:Date.now()+10000}));
  await esperar(async()=>JSON.parse(await readFile(join(pasta,'status.json'),'utf8')).atendidos===1);
  assert.equal(chamadas,0);
  await rm(join(pasta,'cancelados',id+'.json'));
  await writeFile(join(pasta,'pedidos',id+'.json'),JSON.stringify({id,documento:'52998224725',pagina:1,prazo:Date.now()+10000}));
  await esperar(async()=>{await access(join(pasta,'respostas',id+'.json'));return true;});
  assert.equal(chamadas,1);
  assert.deepEqual(JSON.parse(await readFile(join(pasta,'respostas',id+'.json'),'utf8')),{id,estado:'FALHA',codigo:'F5_REJEITOU'});
 }finally{controller.abort();await run;await rm(pasta,{recursive:true,force:true});}
});
