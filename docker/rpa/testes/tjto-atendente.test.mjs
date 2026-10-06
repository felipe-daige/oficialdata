import {test} from 'node:test';import assert from 'node:assert/strict';import{validar}from'../ferramentas/tjto-atendente.mjs';
const base={id:'01234567-89ab-cdef-0123-456789abcdef',grau:1,acao:'BUSCAR',documento:'29979036000140',pagina:1};
test('recusa graus ações documentos e páginas fora do contrato',()=>{for(const p of[{grau:3},{acao:'URL'},{documento:'http://localhost'},{pagina:0},{pagina:10001}])assert.throws(()=>validar({...base,...p}));assert.equal(validar(base).grau,1);});
const {ALVOS,classificar,linkBroker}=await import('../ferramentas/govbr-encadear.mjs');
test('TJTO reconhece sessão e broker medidos sem reconhecer login como autenticado',()=>{
 const url='https://eproc1.tjto.jus.br/eprocV2_prod_1grau/externo_controlador.php';
 assert.equal(classificar(ALVOS.tjto1,{url,html:'<input id="cpf"><p>Responsável Pela Consulta</p>'}),'AUTENTICADO');
 const html='<a href="https://idp.tjto.jus.br/connect/authorize?client_id=22766">ENTRAR</a>';
 assert.equal(classificar(ALVOS.tjto1,{url,html}),'BROKER');
 assert.equal(linkBroker(html,url),'https://idp.tjto.jus.br/connect/authorize?client_id=22766');
 assert.equal(linkBroker(html,'https://exemplo.invalid/'),null);
});
