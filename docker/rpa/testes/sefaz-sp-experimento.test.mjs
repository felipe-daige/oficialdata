import test from 'node:test';import assert from 'node:assert/strict';
import { executarExperimentoSp, janelaExperimentoSp, planoExperimentoSp } from '../src/sefaz-sp/experimento.mjs';
test('SP janela operacional usa Brasília e não interpreta teste fora dela como recusa de autenticação', async () => {
 assert.equal(janelaExperimentoSp(new Date('2026-11-04T08:59:00Z')), false);assert.equal(janelaExperimentoSp(new Date('2026-11-04T09:05:00Z')), true);
 assert.equal(janelaExperimentoSp(new Date('2026-11-05T00:00:00Z')), false);assert.equal(janelaExperimentoSp(new Date('2026-11-07T12:00:00Z')), false);
 const r = await executarExperimentoSp({ agora: () => new Date('2026-11-04T02:00:00Z'), conferir: () => assert.fail('Sem CDP'), executar: () => assert.fail('Sem rede') });assert.equal(r.estado, 'AGUARDANDO_JANELA_BRT');
});
test('SP recusa ato ou identidade divergente, e um experimento não retoma a pausa', async () => {
 const agora = () => new Date('2026-11-04T12:00:00Z');let n = 0;
 assert.equal((await executarExperimentoSp({ agora, conferir: async () => false, executar: () => assert.fail() })).rede, false);
 const r = await executarExperimentoSp({ agora, conferir: async () => true, executar: async () => { n++;return { estado: 'AGUARDANDO_INTERVENCAO_HUMANA' }; } });
 assert.equal(n, 1);assert.equal(r.pausa_mantenedor_preservada, true);assert.equal(r.emissao, false);assert.equal(planoExperimentoSp().maximo_emissoes, 0);
});
