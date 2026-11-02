import test from 'node:test';
import assert from 'node:assert/strict';
import { FORMULARIO_PB, conferirContratoPb } from '../src/sefaz-pb/formulario.mjs';

const contrato = () => ({ url: FORMULARIO_PB, action: FORMULARIO_PB, method: 'post', target: '',
  visitante: true, recaptcha: true, callback: true, callbackSubmete: true,
  campos: [...['hidAcao', 'hidHistorico', 'hidLimpar', 'hidMostrarCamposCPF', 'edtNrDocumento',
    'g-recaptcha-response'].map(nome => ({ nome })),
  ...['1', '2', '3'].map(opcao => ({ nome: 'rdbTpDocumento', opcao }))] });

test('contrato PB distingue visitante/reCAPTCHA e não homologa documento', () => {
  assert.deepEqual(conferirContratoPb(contrato()), { contrato: 'DIA_060_VISITANTE_RECAPTCHA',
    emissao: false, documento_medido: false, solver: false, gate_aberto: false });
});
test('semântica AP, login, callback diverso ou campo faltante não herdam contrato PB', () => {
  for (const alteracao of [{ target: 'blank' }, { visitante: false }, { recaptcha: false },
    { callback: false }, { action: FORMULARIO_PB.replace('pb.gov', 'ap.gov') },
    { campos: contrato().campos.filter(e => e.nome !== 'hidMostrarCamposCPF') }]) {
    assert.throws(() => conferirContratoPb({ ...contrato(), ...alteracao }), /CONTRATO_PB/);
  }
});
