import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import vm from 'node:vm';
const context={window:{},document:{readyState:'loading',addEventListener(){}}};
vm.runInNewContext(fs.readFileSync('public/js/mascaras-formulario.js','utf8'),context);
const masks=context.window.MascarasFormulario;
test('telefone não confunde país com DDD e não corta excesso',()=>{
 for(const [raw,expected,valid] of [
  ['55199980929','(55) 19998-0929',false],
  ['+55 11 912345678','(11) 91234-5678',true],
  ['55912345678','(55) 91234-5678',true],
  ['1132345678','(11) 3234-5678',true],
  ['1191234567','(11) 9123-4567',false],
  ['20912345678','(20) 91234-5678',false],
  ['551191234567899','551191234567899',false],
 ]) {assert.equal(masks.telefone(raw),expected);assert.equal(!masks.erroTelefone(raw),valid);}
});
test('documentos e CEP preservam formato e apontam incompletos',()=>{
 for(const [name,value,expected,valid] of [
 ['cpf','12345678909','123.456.789-09',true],
 ['cnpj','00000000E08G12','00.000.000/E08G-12',true],
 ['cep','79000000','79000-000',true],
 ['cep','79000','79000',false],
 ['oab_numero','12345a','12345A',true],
 ]) {
 const input={tagName:'INPUT',type:'text',dataset:{},name,value,selectionStart:value.length,removeAttribute(){},setSelectionRange(){},setCustomValidity(error){this.error=error;}};
 masks.aplicar(input);assert.equal(input.value,expected);assert.equal(!input.error,valid);
 }
});
