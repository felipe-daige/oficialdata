import {test} from 'node:test';
import assert from 'node:assert/strict';
import {validar,preencher} from '../ferramentas/eproc-transporte-atendente.mjs';
const pedido={id:'11111111-1111-4111-8111-111111111111',sessao:'Abc1234567',metodo:'GET',url:'https://eproc2g.trf6.jus.br/eproc/externo_controlador.php?acao=processo_consulta_publica'};
test('ponte recusa URL externa, credenciais e ações de escrita',()=>{
 for(const url of ['https://evil.test/eproc/externo_controlador.php?acao=processo_consulta_publica','http://eproc2g.trf6.jus.br/eproc/externo_controlador.php?acao=processo_consulta_publica','https://user:pass@eproc2g.trf6.jus.br/eproc/externo_controlador.php?acao=processo_consulta_publica','https://eproc2g.trf6.jus.br/eproc/externo_controlador.php?acao=processo_excluir','https://eproc1g.tjba.jus.br/eproc/externo_controlador.php?acao=processo_consulta_publica'])assert.throws(()=>validar({...pedido,url}));
 assert.doesNotThrow(()=>validar(pedido));
 assert.throws(()=>validar({...pedido,metodo:'DELETE'}));
 assert.throws(()=>validar({...pedido,sessao:'../../bad'}));
});
test('rádio que apaga o documento vem antes do preenchimento do CNPJ',()=>{
 const doc={name:'txtCpfCnpj',type:'text',value:''};
 const radio={name:'rdoTipo',type:'radio',value:'CNPJ',click(){doc.value='';}};
 let submetido=false;const form={elements:[doc,radio],requestSubmit(){assert.equal(doc.value,'29979036000140');submetido=true;}};
 preencher(form,{txtCpfCnpj:'29979036000140',rdoTipo:'CNPJ'});
 assert.equal(submetido,true);
});

// 02/11/2026: TJAL entrou no allowlist para medição; host fora dele continua recusado (acima).
test('hosts do allowlist passam', () => {
 for (const h of ['eproc2g.trf6.jus.br', 'eproc1g.tjal.jus.br', 'eproc2g.tjal.jus.br'])
  assert.ok(validar({...pedido, url: `https://${h}/eproc/externo_controlador.php?acao=processo_consulta_publica`}));
});
