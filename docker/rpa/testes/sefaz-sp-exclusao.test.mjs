import test from 'node:test';import assert from 'node:assert/strict';import{mkdtemp,rm,readFile,writeFile}from'node:fs/promises';import{join}from'node:path';
import{comExclusaoSp}from'../src/sefaz-sp/exclusao.mjs';
test('SP exclusão entre mantenedor e emissor não expira trava nem apaga ato alheio',async()=>{
 const dir=await mkdtemp('/tmp/sp-exclusao-'),arquivo=join(dir,'operacao.lock');
 try{let liberar;const gate=new Promise(r=>{liberar=r;});let entrou;const dentro=new Promise(r=>{entrou=r;});
 const p=comExclusaoSp(async()=>{entrou();await gate;return{estado:'SUCESSO'};},{arquivo});await dentro;
 assert.equal((await comExclusaoSp(()=>assert.fail('Não entrar'),{arquivo})).codigo,'SESSAO_OCUPADA');liberar();assert.equal((await p).estado,'SUCESSO');
 await writeFile(arquivo,'trava-antiga-sem-identidade');assert.equal((await comExclusaoSp(()=>assert.fail('Não remover por tempo'),{arquivo})).codigo,'SESSAO_OCUPADA');assert.equal(await readFile(arquivo,'utf8'),'trava-antiga-sem-identidade');
 }finally{await rm(dir,{recursive:true,force:true});}
});
