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
