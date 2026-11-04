import test from 'node:test';import assert from 'node:assert/strict';import{pararAm}from'../src/sefaz-am/parar.mjs';
const arquivo='/estado/sefaz-am-api/releases/1234567890abcdef/src/sefaz-estaduais/servidor.mjs';
function fixture({pid=123,ticks='456',reservado=false,recuperando=false,outroArquivo=arquivo}={}){
 const sinais=[],p={pid,inicio_ticks:'456',arquivo:outroArquivo};
 return{sinais,deps:{ler:async path=>path.endsWith('atendente-processo.json')?JSON.stringify(p):path.endsWith('cmdline')?'/usr/local/bin/node\0'+arquivo+'\0':path.endsWith('/stat')?'123 (node) S '+Array(18).fill('0').join(' ')+' '+ticks+' 0':JSON.stringify({estado:reservado?'RESERVADO':'CONCLUIDO'}),listar:async dir=>dir.endsWith('/pedidos')?['pedido.json']:['a'.repeat(64)],existe:async()=>{if(!recuperando)throw Object.assign(Error('ausente'),{code:'ENOENT'});},sinalizar:(pid,sinal)=>sinais.push([pid,sinal])}};
}
test('AM para somente Node da release e preserva navegador e outros processos',async()=>{
 const f=fixture();assert.equal((await pararAm(f.deps)).atendente_am_encerrando,true);assert.deepEqual(f.sinais,[[123,'SIGTERM']]);
});
test('AM recusa processo reciclado outro servico ato ou recuperacao em andamento',async()=>{
 for(const o of[{ticks:'999'},{outroArquivo:'/estado/sefaz-sp/servidor.mjs'},{reservado:true},{recuperando:true}]){const f=fixture(o);await assert.rejects(pararAm(f.deps));assert.equal(f.sinais.length,0);}
});
