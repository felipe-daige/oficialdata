import test from'node:test';import assert from'node:assert/strict';
import{conferirAlvoFormularioSe,prepararFormularioSe}from'../src/sefaz-se/navegacao.mjs';
test('SE formulário exige alvo completo e seleção ativa antes do único clique emissor',()=>{
 assert(conferirAlvoFormularioSe('63.112.970/0001-07',true));
 assert(!conferirAlvoFormularioSe('631129700001',true));assert(!conferirAlvoFormularioSe('63112970000107',false));
});
test('SE navegação sem autenticador explícito não inicia rede nem usa sessão humana',async()=>{
 await assert.rejects(()=>prepararFormularioSe({goto:()=>assert.fail()},{documento:'63112970000107'}),/SEM_AUTENTICADOR/);
});
