/** Fila REAL do motor, tarefas locais; nenhum Chrome, origem ou documento emitido. */
import test from 'node:test';
import assert from 'node:assert/strict';
import { emFila, filaEstado } from '../src/fila.js';

test('fila entre AP/SP/PE limita uma execução, isola retornos e libera vaga após falha', async () => {
  let ativos = 0, pico = 0;
  const eventos = [];
  const tarefas = ['ap-a', 'sp-a', 'pe-a', 'ap-b', 'sp-b', 'pe-b'];
  const respostas = await Promise.allSettled(tarefas.map(alvo =>
    emFila('teste-sefaz-' + alvo.slice(0, 2), 'teste-local-' + alvo, async () => {
      ativos++;pico = Math.max(pico, ativos);eventos.push('inicio-' + alvo);
      try {
        await new Promise(r => setTimeout(r, 8));
        if (alvo === 'sp-a') throw Error('falha local no segundo pedido');
        return { alvo, bytes: Buffer.from(alvo) };
      } finally { ativos--;eventos.push('fim-' + alvo); }
    })));
  assert.equal(pico, 1);assert.equal(ativos, 0);
  assert.equal(respostas.filter(r => r.status === 'rejected').length, 1);
  respostas.forEach((r, i) => {
    if (r.status === 'fulfilled') assert.equal(r.value.bytes.toString(), tarefas[i]);
  });
  for (let i = 0; i < eventos.length; i += 2) {
    assert.equal(eventos[i].replace('inicio-', ''), eventos[i + 1].replace('fim-', ''));
  }
  assert.equal(filaEstado().vagasLivres, 1);
});
