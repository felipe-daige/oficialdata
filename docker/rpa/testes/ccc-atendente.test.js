import assert from 'node:assert/strict';
import { test } from 'node:test';

// Só a lógica pura: nenhum navegador, nenhuma chamada à origem.
const { validarPedido, interpretar, UFS, sessaoDoMonitor } = await import('../ferramentas/ccc-atendente.mjs');

test('as 27 UFs do seletor do CCC estao mapeadas', () => {
  assert.equal(Object.keys(UFS).length, 27);
  assert.equal(UFS.SP, '35');
});

test('pedido valido vira CNPJ (tipo 1) ou CPF (tipo 2); o resto nunca chega a origem', () => {
  assert.deepEqual(validarPedido({ id: 'abc12345', uf: 'sp', documento: '61.301.776/0001-36' }), { id: 'abc12345', uf: 'SP', documento: '61301776000136', tipo: '1' });
  assert.equal(validarPedido({ id: 'abc12345', uf: 'MG', documento: '442.273.048-73' }).tipo, '2');
  assert.ok(validarPedido({ id: 'abc12345', uf: 'XX', documento: '61301776000136' }).erro);
  assert.ok(validarPedido({ id: 'abc12345', uf: 'SP', documento: '123' }).erro);
  assert.ok(validarPedido({ id: '../../x', uf: 'SP', documento: '61301776000136' }).erro);
});

test('tabela da Relacao de Contribuintes vira registros (medido 2026-09-24, P PLAS/SP)', () => {
  const r = interpretar({
    caminho: '/Nfe/Ccc',
    linhas: [['SP - 35', '61.301.776/0001-36', '105506330112', 'IE Normal', 'Habilitado', 'Sem restrição', 'SP', 'NFe']],
  });
  assert.equal(r.status, 'sucesso');
  assert.deepEqual(r.registros[0], {
    uf: 'SP', documento: '61301776000136', ie: '105506330112', tipo_ie: 'IE Normal', situacao_ie: 'Habilitado',
    situacao_documento: 'Sem restrição', uf_endereco: 'SP', dfe_habilitados: 'NFe',
  });
});

test('nao localizado e desfecho proprio, nao erro', () => {
  const r = interpretar({ caminho: '/Nfe/Ccc', texto: 'Identificação\nContribuinte não localizado no Cadastro Centralizado de Contribuintes.\nVoltar' });
  assert.equal(r.status, 'nao_encontrado');
});

test('fora da tela do CCC e sessao expirada, nunca nada consta', () => {
  assert.equal(interpretar({ caminho: '/Soe/Login' }).status, 'sessao_expirada');
});

test('pagina sem tabela nem mensagem conhecida e erro, nunca nada consta', () => {
  assert.equal(interpretar({ caminho: '/Nfe/Ccc', texto: 'algo novo' }).status, 'erro');
});

test('login humano recupera atendente expirado sem pedido ou nova consulta à origem', () => {
  const agora = Date.parse('2026-10-16T02:08:00Z');
  let sessao = 'EXPIRADA';
  const monitor = { ccc: { estado: 'VIVO', ultimaLeitura: '2026-10-16T02:07:00Z' } };
  sessao = sessaoDoMonitor(monitor, agora) ?? sessao;
  assert.equal(sessao, 'VIVA');
  monitor.ccc = { estado: 'ACESSO_RECUSADO', ultimaLeitura: '2026-10-16T02:08:00Z' };
  assert.equal(sessaoDoMonitor(monitor, agora), 'EXPIRADA');
  monitor.ccc.estado = 'CAIU';
  assert.equal(sessaoDoMonitor(monitor, agora), 'EXPIRADA');
});

test('outra fonte, sinal velho, futuro, ilegível ou técnico não comprova recuperação CCC', () => {
  const agora = Date.parse('2026-10-16T02:08:00Z');
  for (const monitor of [null, {}, { pdpjprocessos: { estado: 'VIVO', ultimaLeitura: '2026-10-16T02:08:00Z' } },
    { ccc: { estado: 'VIVO', ultimaLeitura: '2026-10-16T01:57:59Z' } },
    { ccc: { estado: 'VIVO', ultimaLeitura: '2026-10-16T02:08:01Z' } },
    { ccc: { estado: 'VIVO', ultimaLeitura: 'invalida' } },
    { ccc: { estado: 'INDEFINIDO', ultimaLeitura: '2026-10-16T02:08:00Z' } }]) {
    assert.equal(sessaoDoMonitor(monitor, agora), null);
  }
});

test('monitor anterior não sobrescreve falha ou sucesso de consulta mais recente', () => {
  const agora = Date.parse('2026-10-16T02:08:00Z');
  const monitor = { ccc: { estado: 'VIVO', ultimaLeitura: '2026-10-16T02:07:00Z' } };
  assert.equal(sessaoDoMonitor(monitor, agora, Date.parse('2026-10-16T02:07:00Z')), null);
  assert.equal(sessaoDoMonitor(monitor, agora, Date.parse('2026-10-16T02:07:30Z')), null);
  assert.equal(sessaoDoMonitor(monitor, agora, Date.parse('2026-10-16T02:06:00Z')), 'VIVA');
});
