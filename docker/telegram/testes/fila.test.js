import assert from 'node:assert/strict';
import { test } from 'node:test';

process.env.PONTE_ESTADO_ARQUIVO = '/tmp/estado-teste.json';
process.env.PONTE_TETO_MINUTO = '3';
process.env.PONTE_INTERVALO_MS = '10';
process.env.PONTE_JITTER_MS = '5';
process.env.PONTE_PEERS = '@alvo';

const { congelar, descongelar, gravar, pausar, pausaRestante } = await import('../src/estado.js');
const { conferirPortoes, naFila } = await import('../src/fila.js');
const { peerPermitido } = await import('../src/cliente.js');

test('a fila é serial: nada roda em paralelo', async () => {
  descongelar();
  gravar({ envios: [] });

  let vivos = 0;
  let pico = 0;

  await Promise.all(
    [1, 2, 3].map(() =>
      naFila('t', async () => {
        pico = Math.max(pico, ++vivos);
        await new Promise((r) => setTimeout(r, 20));
        vivos -= 1;
      }),
    ),
  );

  assert.equal(pico, 1);
});

// Reiniciar o container para escapar da punição é o jeito mais rápido de perder a conta:
// o servidor do Telegram lembra do prazo, o processo não. Por isso o prazo mora em disco.
test('a pausa do FLOOD_WAIT sobrevive a reler o estado', async () => {
  descongelar();
  pausar(120, 'FLOOD_WAIT_120');

  const { ler } = await import('../src/estado.js');
  assert.ok(pausaRestante() > 100);
  assert.match(ler().pausa_motivo, /FLOOD_WAIT/);

  assert.throws(() => conferirPortoes(), (e) => e.codigo === 'EM_PAUSA');
  descongelar();
});

test('congelada não deixa nada passar, e não sai sozinha', () => {
  congelar('PEER_FLOOD');

  assert.throws(() => conferirPortoes(), (e) => e.codigo === 'CONGELADA' && e.status === 423);

  descongelar();
  assert.doesNotThrow(() => conferirPortoes());
});

test('o teto por janela barra antes de tocar a rede', () => {
  descongelar();
  gravar({ envios: [Date.now(), Date.now(), Date.now()] });

  assert.throws(() => conferirPortoes(), (e) => e.codigo === 'TETO_ATINGIDO' && e.janela === 'minuto');

  gravar({ envios: [] });
});

// Lista vazia = ninguém. O default aberto seria "qualquer destino", que é justamente o padrão
// que faz uma conta ser limitada.
test('só peer da lista branca passa', () => {
  assert.ok(peerPermitido('@alvo'));
  assert.ok(peerPermitido('alvo'));
  assert.ok(!peerPermitido('@outro'));
});

test('uma falha não deixa a corrente da fila rejeitada para sempre', async () => {
  descongelar();
  gravar({ envios: [] });

  await assert.rejects(naFila('ruim', async () => { throw new Error('falhou'); }));

  assert.equal(await naFila('boa', async () => 'ok'), 'ok');
});
