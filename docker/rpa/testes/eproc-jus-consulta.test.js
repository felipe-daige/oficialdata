import { test } from 'node:test';
import assert from 'node:assert/strict';
import { validarConsulta, consultarJus } from '../src/tjsp-eproc/consulta-jus.mjs';
const pedido = { documento: '11.222.333/0001-81', incluirBaixados: true, limitePaginas: 3 };
const registro = { numero: '4001290-61.2026.8.26.0457', token: 'privado' };
const pagina = { estado: 'RESULTADOS', paginaId: '1', total: 1, temProxima: false, registros: [registro] };
const porta = respostas => ({ exclusivo: fn => fn(), lerSessao: async () => ({ url: 'https://eproc1g.tjsp.jus.br/eproc/', html: 'Painel Jus Postulandi' }),
  pesquisar: async () => respostas.shift(), proximaPagina: async () => respostas.shift() });
test('desativado por padrão não toca origem; valida documento e base antes de conectar', async () => {
  assert.equal((await consultarJus({}, { porta: {} })).status, 'DESATIVADA');
  assert.equal(validarConsulta(pedido).documento, '11222333000181');
  assert.equal(validarConsulta({ documento: '529.982.247-25' }).documento.length, 11);
  for (const patch of [{ documento: '11111111111' }, { documento: '52998224724' }, { base: 'TJSP' }, { limitePaginas: 0 }]) assert.throws(() => validarConsulta({ ...pedido, ...patch }));
});
test('resultado explícito, sem exportar links ou metadados sensíveis', async () => {
  const r = await consultarJus(pedido, { habilitado: true, porta: porta([pagina]) });
  assert.equal(r.status, 'ENCONTRADOS'); assert.equal(r.completa, true);
  assert.ok(!JSON.stringify(r).includes('privado'));
});
test('vazio só é resultado quando marcador e total explícitos concordam', async () => {
  for (const [vazioExplicito, esperado] of [[true, 'SEM_RESULTADOS_NO_ESCOPO'], [false, 'INDETERMINADA']]) {
    const r = await consultarJus(pedido, { habilitado: true, porta: porta([{ ...pagina, total: 0, registros: [], vazioExplicito }]) });
    assert.equal(r.status, esperado);
  }
});
test('paginação limitada é parcial, páginas repetidas e mudança de total são indeterminadas', async () => {
  const primeira = { ...pagina, temProxima: true, total: 2 };
  const r = await consultarJus({ ...pedido, limitePaginas: 1 }, { habilitado: true, porta: porta([primeira]) });
  assert.equal(r.status, 'PARCIAL'); assert.equal(r.completa, false);
  for (const segunda of [{ ...pagina, total: 2 }, { ...pagina, paginaId: '2', total: 3 }]) {
    assert.equal((await consultarJus(pedido, { habilitado: true, porta: porta([primeira, segunda]) })).status, 'INDETERMINADA');
  }
});
test('sessão expirada ou desafio nunca é negativa documental', async () => {
  const p = porta([]); p.lerSessao = async () => ({ url: 'https://sso.tjsp.jus.br/login', html: '' });
  assert.equal((await consultarJus(pedido, { habilitado: true, porta: p })).status, 'AGUARDANDO_INTERVENCAO_HUMANA');
  assert.equal((await consultarJus(pedido, { habilitado: true, porta: porta([{ ...pagina, estado: 'CAPTCHA' }]) })).status, 'INDETERMINADA');
});
