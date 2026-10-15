import test from 'node:test';import assert from 'node:assert/strict';
import {validarConfirmacaoVm, urlFormularioVm, cartoriosVm} from '../src/onr/ridigital/vm-formulario.js';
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
