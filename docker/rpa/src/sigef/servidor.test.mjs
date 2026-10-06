import test from 'node:test';
import assert from 'node:assert/strict';
import {mkdtemp,writeFile,readFile,readdir,rm} from 'node:fs/promises';
import {join} from 'node:path';
import {tmpdir} from 'node:os';
import {criarServidor,validarPedido} from './servidor.mjs';
test('entrada restrita a documento completo e páginas suportadas',()=>{
 assert.deepEqual(validarPedido({documento:'52998224725',pagina:1}),{documento:'52998224725',pagina:1});
 for(const p of [{documento:'529.982.247-25',pagina:1},{documento:'52998224725',pagina:6},{documento:'52998224725',pagina:'1'}])assert.equal(validarPedido(p),null);
});
test('broker autentica, exige atendente vivo e cancela pedido vencido',async()=>{
 const pasta=await mkdtemp(join(tmpdir(),'sigef-broker-'));
 const server=await criarServidor({pasta,token:'teste',timeout:300});
 await new Promise(r=>server.listen(0,'127.0.0.1',r));
 const url=`http://127.0.0.1:${server.address().port}/sigef/parcelas/consultar`;
 const send=token=>fetch(url,{method:'POST',headers:{authorization:`Bearer ${token}`},body:JSON.stringify({documento:'52998224725',pagina:1})});
 try{
  assert.equal((await send('incorreto')).status,401);
  const semAtendente=await send('teste');assert.equal(semAtendente.status,503);assert.equal((await semAtendente.json()).codigo,'ATENDENTE_INDISPONIVEL');
  assert.deepEqual(await readdir(join(pasta,'pedidos')),[]);
  await writeFile(join(pasta,'status.json'),JSON.stringify({ts:Date.now()}));
  const vencido=await send('teste');assert.equal(vencido.status,504);
  assert.deepEqual(await readdir(join(pasta,'pedidos')),[]);
  const cancelados=await readdir(join(pasta,'cancelados'));assert.equal(cancelados.length,1);
  assert.ok(JSON.parse(await readFile(join(pasta,'cancelados',cancelados[0]),'utf8')).id);
 }finally{await new Promise(r=>server.close(r));await rm(pasta,{recursive:true,force:true});}
});
