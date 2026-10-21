import test from 'node:test';
import assert from 'node:assert/strict';
import { criarPonteManutencao } from '../infra/manutencao.mjs';
test('ponte reutiliza consumidor por aplicação e preserva aba no fechamento legado', async () => {
  let criados = 0, leases = 0, encerrados = 0;
  const ponte = criarPonteManutencao({ catalogo: 'local', instancia: 'instancia', criar: async () => {
    criados++; return { comLease: async (id, fn) => {
      assert.equal(id, 'instancia'); leases++; return fn({ content: async () => 'formulario' });
    }, encerrar: async () => { encerrados++; } };
  } });
  const visitar = async p => { assert.equal(await p.content(), 'formulario'); await p.close(); };
  await ponte.comPagina({ host: 'origem.test' }, 'https://origem.test/form', visitar);
  await ponte.disconnect();
  await ponte.comPagina({ host: 'origem.test' }, 'https://origem.test/form', visitar);
  await ponte.comPagina({ host: 'origem.test' }, 'https://origem.test/outro', visitar);
  assert.equal(criados, 2); assert.equal(leases, 3);
  await ponte.encerrar(); assert.equal(encerrados, 2);
});
test('ponte recusa origem divergente antes de adquirir lease', async () => {
  const ponte = criarPonteManutencao({ criar: () => assert.fail('não criar') });
  await assert.rejects(ponte.comPagina({ host: 'origem.test' }, 'https://outro.test/', () => {}), /Origem/);
});
