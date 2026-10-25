import { readFileSync } from 'node:fs';
import vm from 'node:vm';
import assert from 'node:assert/strict';
import { test } from 'node:test';

const context = { window: { addEventListener() {} }, document: { readyState: 'loading', addEventListener() {} }, Set, URL };
vm.runInNewContext(readFileSync(new URL('../../public/js/processos-acompanhamento.js', import.meta.url), 'utf8'), context);
const api = context.window.ProcessosAcompanhamento;

test('fontes sem resposta e parciais nunca aparecem como sucesso', () => {
    const ns = api.normalizar(['concluida', 'vazio', 'parcial', 'erro', 'indisponivel', 'sem_atualizacao'].map((estado, i) => ({ chave: i, nome: 'Fonte', estado })));
    assert.deepEqual(Array.from(ns, n => n.sucesso), [true, true, false, false, false, false]);
    assert.deepEqual(Array.from(ns, n => n.atencao), [false, false, true, true, true, true]);
});
test('carteira OAB encerrada sem desfecho individual permanece neutra', () => {
    const ns = api.normalizar([{ sigla: 'TJSP' }, { sigla: 'TJMG' }, { sigla: 'TRF3' }], { feitos: 1, total: 3 });
    assert.deepEqual(Array.from(ns, n => n.estado), ['encerrada', 'consultando', 'aguardando']);
    assert.equal(ns[0].sucesso, false);
});
test('chaves de graus diferentes permanecem distintas mesmo com a mesma sigla', () => {
    const ns = api.normalizar([{ chave: 'tjsp_1', curto: 'TJSP', estado: 'consultando' }, { chave: 'tjsp_2', curto: 'TJSP', estado: 'aguardando' }]);
    assert.notEqual(ns[0].chave, ns[1].chave);
});
test('zero processos com resposta explícita não vira fonte sem resposta', () => {
    const n = api.normalizar([{ chave: 'tjsp_1', estado: 'vazio', quantidade: 0 }])[0];
    assert.equal(n.sucesso, true);
    assert.ok(n.detalhe.includes('0 processos'));
});
test('paginação mantém seis fontes por página e restringe o índice', () => {
    const fontes = Array.from({ length: 17 }, (_, i) => ({ chave: String(i) }));
    assert.equal(api.pagina(fontes, 0).visiveis.length, 6);
    assert.equal(api.pagina(fontes, 100).visiveis.length, 5);
    assert.equal(api.pagina(fontes, -3).pagina, 0);
});
test('tempo usa a medida recebida, inclusive consultas acima de uma hora', () => {
    assert.equal(api.tempo(42), '00:42');
    assert.equal(api.tempo(3671), '1:01:11');
    assert.equal(api.tempo(-9), '00:00');
});
