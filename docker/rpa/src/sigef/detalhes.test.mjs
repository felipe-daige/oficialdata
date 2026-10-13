import test from 'node:test';import assert from 'node:assert/strict';import {readFile} from 'node:fs/promises';
import {interpretarDetalhes,interpretarPesquisaDetalhes} from './detalhes.mjs';
import {validarEnvelope} from './atendente.mjs';import {validarPedido} from './servidor.mjs';
import {campoPorRotulo} from './navegador.mjs';
const uuid='dca4a53a-236c-439e-aaa6-d2bb66a5e179',pedido={operacao:'detalhes',codigo_parcela:uuid};
const fixture=JSON.parse(await readFile(new URL('../../../../tests/Fixtures/Sigef/detalhes-proprios.json',import.meta.url)));
test('ficha real fornece registro limpo, SNCR com zeros e detentor mascarado sem coordenadas',()=>{
 const r=interpretarDetalhes(fixture,pedido);assert.equal(r.estado,'SUCESSO');
 assert.equal(r.registro.matricula,'4528');assert.equal(r.registro.cns,'06.354-5');assert.equal(r.registro.situacao,'Não confirmado');
 assert.equal(r.area_georreferenciada.codigo_imovel,'0000357789400');assert.equal(r.identificacao_detentor[0].cpf_cnpj,'**.*72.350/0001**');
 assert.equal(r.informacoes_parcela.area,'175,6627');assert.equal(r.informacoes_parcela.situacao,'Certificada - Sem Confirmação de Registro em Cartório');
 assert.equal(r.vertices,undefined);assert.equal(r.limites,undefined);
});
test('UUID inválido, divergente, login, F5 e bloco ausente não são negativas',()=>{
 assert.equal(interpretarDetalhes(fixture,{codigo_parcela:'../x'}).estado,'FALHA');
 for(const alteracao of [{caminho:'/login'},{texto:'Request Rejected'}, {secoes:fixture.secoes.slice(1)}, {secoes:[]}]){
  assert.equal(interpretarDetalhes({...fixture,...alteracao},pedido).estado,'FALHA');
 }
 const clone=structuredClone(fixture);clone.secoes[0].tabelas[0].linhas[0][1]='11111111-2222-3333-4444-555555555555';
 assert.equal(interpretarDetalhes(clone,pedido).codigo,'UUID_DIVERGENTE');
});
test('campo opcional ausente permanece null; página vazia ou matrícula suja são recusadas',()=>{
 const clone=structuredClone(fixture),registro=clone.secoes.find(s=>s.titulo==='Informações de Registro').tabelas[0];
 registro.linhas=registro.linhas.filter(l=>l[0]!=='Situação do Registro');
 assert.equal(interpretarDetalhes(clone,pedido).registro.situacao,null);
 registro.linhas.find(l=>l[0]==='Matrícula')[1]='4528 (1 de 12)';assert.equal(interpretarDetalhes(clone,pedido).estado,'FALHA');
 registro.linhas=[];assert.equal(interpretarDetalhes(clone,pedido).estado,'FALHA');
});
test('pesquisa exige UUID exato e mensagem explícita antes de aceitar ausência',()=>{
 const t={caminho:'/consultar/parcelas',codigoParcela:uuid,resultados:0,total:0,ausenciaExplicita:true};
 assert.equal(interpretarPesquisaDetalhes(t,pedido,200).estado,'VAZIO');
 for(const m of [{codigoParcela:'outro'},{ausenciaExplicita:false},{resultados:1}])assert.equal(interpretarPesquisaDetalhes({...t,...m},pedido,200).estado,'FALHA');
 assert.equal(interpretarPesquisaDetalhes(t,pedido,400).estado,'FALHA');
 const link={path:`/geo/parcela/detalhe/${uuid}/`};const positivo={...t,resultados:1,total:1,ausenciaExplicita:false,tabelas:[{linhas:[{links:[link]}]}]};
 assert.equal(interpretarPesquisaDetalhes(positivo,pedido,200).estado,'ABRIR');
 positivo.tabelas[0].linhas[0].links[0].path='/geo/parcela/detalhe/outro/';assert.equal(interpretarPesquisaDetalhes(positivo,pedido,200).estado,'FALHA');
});
test('operação tem envelope independente, UUID validado e mesma trava/deadline',()=>{
 assert.deepEqual(validarPedido({codigo_parcela:uuid},'detalhes'),pedido);
 const id='11111111-2222-3333-4444-555555555555';assert.equal(validarEnvelope({id,...pedido,prazo:10000},id,100),true);
 for(const p of [{...pedido,codigo_parcela:'x'},{...pedido,documento:'52998224725'}, {...pedido,pagina:1}, {...pedido,operacao:'outra'}])assert.equal(validarPedido(p,'detalhes'),null);
 assert.equal(validarEnvelope({id,...pedido,prazo:100},id,100),false);
 assert.equal(validarEnvelope({id,...pedido,prazo:999999},id,100),false);
 assert.equal(validarPedido(pedido),null);
 assert.match(campoPorRotulo('Código da Parcela'),/l.htmlFor/);assert.doesNotMatch(campoPorRotulo('Código da Parcela'),/name=/);
});
