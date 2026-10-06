import test from 'node:test';
import assert from 'node:assert/strict';
import {interpretarRelacao} from './relacao.mjs';
const pedido={documento:'52998224725',pagina:1};
const negativa={caminho:'/consultar/parcelas/',validacaoHttp:200,documento:pedido.documento,pagina:1,
  resultados:0,total:0,ausenciaExplicita:true,parcelas:[]};
test('ausência exige marcadores, validação e alvo juntos',()=>{
  assert.equal(interpretarRelacao(negativa,pedido).estado,'VAZIO');
  for(const alteracao of [{texto:'The requested URL was rejected'},{documento:'outro'},
    {validacaoHttp:403},{ausenciaExplicita:false},{total:undefined},{caminho:'/'}]) {
    assert.equal(interpretarRelacao({...negativa,...alteracao},pedido).estado,'FALHA');
  }
});
test('relação positiva preserva total e páginas e recusa duplicatas',()=>{
  const parcela={codigo_parcela:'dca4a53a-236c-439e-aaa6-d2bb66a5e179',pagina:1};
  const tela={...negativa,ausenciaExplicita:false,resultados:1,total:94,totalPaginas:10,parcelas:[parcela]};
  assert.equal(interpretarRelacao(tela,pedido).total_registros,94);
  assert.equal(interpretarRelacao({...tela,resultados:2,parcelas:[parcela,parcela]},pedido).estado,'FALHA');
});

test('marcadores do comprovante oficial histórico, com proveniência distinta do robô próprio',async()=>{
  const {readFile}=await import('node:fs/promises');
  const html=await readFile(new URL('../../../../tests/Fixtures/Sigef/negativa-origem-historica.html',import.meta.url),'utf8');
  const tela={...negativa,resultados:Number(html.match(/Resultados:\s*(\d+)/)[1]),
    total:Number(html.match(/Total:\s*(\d+)/)[1]),ausenciaExplicita:/Não foram encontradas parcelas\./.test(html)};
  assert.equal(interpretarRelacao(tela,pedido).estado,'VAZIO');
  assert.equal(interpretarRelacao({...tela,validacaoHttp:null},pedido).estado,'FALHA');
});
