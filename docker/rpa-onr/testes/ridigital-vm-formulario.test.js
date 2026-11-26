import test from 'node:test';import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
import {validarConfirmacaoVm, urlFormularioVm, cartoriosVm, motivoDaRecusaVm} from '../src/onr/ridigital/vm-formulario.js';
const alvo={uf:'SP',municipio:'Piraju',cartorio:'1',matricula:'8990',finalidade:'2'};
const tela={cidade:'PIRAJU',cartorio:'01º',matricula:'8990',saldo:'47,46',emolumento:'23,08',finalidades:['','1','2','3','4'],botao:'btnConcluir',captcha:'6Lf36p0lAAAAAPMFeQUMdI1OnjvxanEXI_jbD9bN'};
test('confirmação medida valida imóvel, finalidade, emolumento e captcha',()=>{
 assert.equal(urlFormularioVm('SP'),'https://ridigital.org.br/VisualizarMatricula/frmSolicitacaoMatricula.aspx?UF=26');
 assert.deepEqual(validarConfirmacaoVm(tela,alvo),{saldo:47.46,emolumento:23.08,captcha:tela.captcha});
 assert.throws(()=>validarConfirmacaoVm({...tela,matricula:'9999'},alvo));
 assert.throws(()=>validarConfirmacaoVm({...tela,cartorio:'02º'},alvo));
 assert.throws(()=>validarConfirmacaoVm({...tela,botao:'btnSim'},alvo));
 assert.throws(()=>validarConfirmacaoVm(tela,{...alvo,finalidade:'4'}));
});
// Lote #1151 (20/11/2026): CPF no campo da matrícula; a recusa dizia só "imóvel divergente" e não se
// sabia qual dos três campos a confirmação mostrou diferente. O que a TELA mostrou vai no contexto
// (dado do imóvel, nunca o pedido — o pedido pode trazer CPF), e o log da rota não imprime contexto.
test('imóvel divergente nomeia os campos e devolve o que a confirmação mostrou',()=>{
 assert.throws(()=>validarConfirmacaoVm({...tela,matricula:'2733891'},alvo),e=>{
  assert.equal(e.codigo,'FORMA_INESPERADA');
  assert.equal(e.message,'LAYOUT_DESCONHECIDO: imóvel divergente (matrícula)');
  assert.deepEqual(e.contexto,{divergentes:['matrícula'],tela:{cidade:'PIRAJU',cartorio:'01º',matricula:'2733891'}});
  return true;
 });
 assert.throws(()=>validarConfirmacaoVm({...tela,cidade:'AVARE',cartorio:'02º'},alvo),
  e=>e.message==='LAYOUT_DESCONHECIDO: imóvel divergente (município, cartório)' && !JSON.stringify(e.contexto).includes(alvo.matricula+'x'));
});
// Medido em 21/11/2026 (preparo gratuito do #1151): com o CPF como matrícula, o ONR devolve o
// FORMULÁRIO, não a confirmação — os rótulos vêm vazios. O motivo da origem vem na página devolvida;
// a do ASP.NET injeta `alert(...)` solto (startup script). Os alert() fixos moram dentro de funções.
test('motivo da recusa: alerta solto da origem, nunca os fixos das funções',()=>{
 const solto="<script type=\"text/javascript\">\n//<![CDATA[\nalert('Matr\\u00edcula n\\u00e3o encontrada para o cart\\u00f3rio selecionado.');//]]>\n</script>";
 assert.equal(motivoDaRecusaVm(`<html><body>${solto}</body></html>`),'Matrícula não encontrada para o cartório selecionado.');
 assert.equal(motivoDaRecusaVm('<script>function v(){alert(\'Selecione a cidade.\');}</script>'),null);
 assert.equal(motivoDaRecusaVm('<span id="lblMensagem">N&uacute;mero de matr&iacute;cula inv&aacute;lido</span>'),'Número de matrícula inválido');
 assert.equal(motivoDaRecusaVm(''),null);
 const real=readFileSync(new URL('./fixtures/ridigital-vm-formulario-scripts.html',import.meta.url),'utf8');
 assert.equal(motivoDaRecusaVm(real),null,'formulário real não tem motivo — seus 6 alert() são fixos');
});
// A recusa REAL (21/11/2026): o servidor injeta `alert('CNM inválido!')` no MESMO script das funções,
// logo depois de `marcaMenu(...)`. Quem decide é a profundidade de chaves, não a presença de `function`.
test('motivo da recusa: alerta solto no meio do script das funções (página real)',()=>{
 const recusa=readFileSync(new URL('./fixtures/ridigital-vm-recusa-cnm-scripts.html',import.meta.url),'utf8');
 assert.equal(motivoDaRecusaVm(recusa),'CNM inválido!');
 assert.equal(motivoDaRecusaVm("<script>function a(){ if(x){ alert('fixo'); } }\nmarcaMenu('m')\nalert('Solto.');\nfunction b(){ alert(\"outro fixo\") }</script>"),'Solto.');
 assert.equal(motivoDaRecusaVm("<script>var s='}'; function a(){ alert('fixo'); }</script>"),null,'chave dentro de string não fecha função');
 assert.equal(motivoDaRecusaVm("<script>function a(){ var t=`${x}`; alert('fixo'); }</script>"),null);
});
test('confirmação vazia leva o motivo da origem e o arquivo no contexto',()=>{
 assert.throws(()=>validarConfirmacaoVm({...tela,cidade:'',cartorio:'',matricula:'',motivo:'Matrícula não encontrada.',arquivo:'recusa-x.html'},alvo),e=>{
  assert.equal(e.message,'LAYOUT_DESCONHECIDO: imóvel divergente (município, cartório, matrícula)');
  assert.equal(e.contexto.motivo_origem,'Matrícula não encontrada.');
  assert.equal(e.contexto.arquivo,'recusa-x.html');
  return true;
 });
});
test('cascata não avalia código da origem nem aceita cartório em manutenção',()=>{
 assert.deepEqual(cartoriosVm("[['','','False'],['305','01°','False']]"),[['','','False'],['305','01°','False']]);
 assert.throws(()=>cartoriosVm("process.exit()"));assert.throws(()=>urlFormularioVm('XX'));
});

import { lerRespostaVm } from '../src/onr/ridigital/vm-formulario.js';
test('resposta do pedido: protocolo, formulário de volta e aviso', () => {
  assert.deepEqual(lerRespostaVm('<span id="lblProtocolo2">VM031313300</span>'), { protocolo: 'VM031313300', formularioDeVolta: false, aviso: null });
  // alert fixo do JavaScript da página não é aviso (2026-10-15): eram dezenas, e viravam motivo falso.
  const volta = '<form><input type="submit" id="btnConcluir"></form><script>function v(){alert(\'Para continuar, selecione a opção: Não sou robô.\');}</script>';
  assert.deepEqual(lerRespostaVm(volta), { protocolo: null, formularioDeVolta: true, aviso: null });
  const label = '<input id="btnConcluir"><span id="lblMensagem" class="erro"> Matrícula <b>não</b> disponível. </span>';
  assert.equal(lerRespostaVm(label).aviso, 'Matrícula não disponível.');
  assert.deepEqual(lerRespostaVm('<input id="btnConcluir">'), { protocolo: null, formularioDeVolta: true, aviso: null });
});

// 25/11/2026: o portal numera 3 = Amazonas e 4 = Amapá; a VM usava a ordem das siglas e abria trocado.
test('URL da VM numera AM 3 e AP 4, igual ao assistente da certidão', () => {
 assert.match(urlFormularioVm('AM'), /UF=3$/);
 assert.match(urlFormularioVm('AP'), /UF=4$/);
 assert.match(urlFormularioVm('AL'), /UF=2$/);
 assert.match(urlFormularioVm('BA'), /UF=5$/);
 assert.match(urlFormularioVm('TO'), /UF=27$/);
});

// Lote #1176 (25/11/2026): o formulário chama a capital de "SÃO PAULO - CAPITAL"; o sufixo não muda o imóvel.
test('confirmação da VM aceita a capital com ou sem o sufixo, e segue recusando outra cidade', () => {
 const sp={uf:'SP',municipio:'São Paulo',cartorio:'18',matricula:'100040',finalidade:'2'};
 const telaSp={...tela,cidade:'SÃO PAULO - CAPITAL',cartorio:'18º',matricula:'100040'};
 assert.equal(validarConfirmacaoVm(telaSp,sp).emolumento,23.08);
 assert.equal(validarConfirmacaoVm({...telaSp,cidade:'SÃO PAULO'},{...sp,municipio:'SÃO PAULO - CAPITAL'}).emolumento,23.08);
 assert.throws(()=>validarConfirmacaoVm({...telaSp,cidade:'SÃO PAULO DO POTENGI'},sp),/município/);
});
