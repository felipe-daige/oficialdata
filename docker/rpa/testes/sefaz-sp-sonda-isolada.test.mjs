import test from 'node:test';
import assert from 'node:assert/strict';
import { sondarIsoladamente } from '../src/sefaz-sp/sonda-isolada.mjs';

const estado = ocupado => ({ sp: { ocupado, estado: 'CONEXAO_EXISTENTE' }, pe: { estado: 'CONEXAO_EXISTENTE' } });
test('sonda isolada recusa ato em voo e identidade divergente antes de conectar', async () => {
  const conectar = () => assert.fail('Não conectar');
  assert.equal((await sondarIsoladamente({ estadoAtendente: async () => estado(true), conectar })).estado, 'ATENDENTE_SP_NAO_OCIOSO');
  assert.equal((await sondarIsoladamente({ estadoAtendente: async () => estado(false), verificarProcesso: async () => false, conectar })).estado, 'IDENTIDADE_SP_DIVERGENTE');
});
test('sonda isolada revalida ociosidade e desconecta só seu cliente sem carregar PE', async () => {
  let consultas = 0, desconexoes = 0, leituras = 0;
  const b = { disconnect: async () => { desconexoes++; } };
  const r = await sondarIsoladamente({ estadoAtendente: async () => { consultas++;return estado(false); },
    verificarProcesso: async () => true, conectar: async () => b,
    executar: async browser => { assert.equal(browser, b);leituras++;return { estado: 'FORMULARIO_AUTENTICADO', emissao: false }; } });
  assert.equal(r.estado, 'FORMULARIO_AUTENTICADO');assert.equal(r.conexao_pe_preservada, true);
  assert.equal(r.reinicio_3018, false);assert.equal(consultas, 3);assert.equal(leituras, 1);assert.equal(desconexoes, 1);
});
test('ato iniciado durante a conexão interrompe antes de qualquer navegação', async () => {
  let leituras = 0, fechou = false;
  const r = await sondarIsoladamente({ estadoAtendente: async () => estado(++leituras > 1), verificarProcesso: async () => true,
    conectar: async () => ({ disconnect: async () => { fechou = true; } }), executar: () => assert.fail('Sem navegação') });
  assert.equal(r.estado, 'ATENDENTE_SP_NAO_OCIOSO');assert.equal(fechou, true);
});
