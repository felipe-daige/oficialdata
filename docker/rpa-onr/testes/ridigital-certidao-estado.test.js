import assert from 'node:assert/strict';
import { createHash, randomUUID } from 'node:crypto';
import { mkdtemp, rm } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import test from 'node:test';
import { estadoCertidao, estadoPedidosCertidao } from '../src/onr/ridigital/certidao-estado.js';

const sha = s => createHash('sha256').update(s).digest('hex');
const intento = (chave, { imovel = 'a', dia = '20261017' } = {}) => ({ identidade: sha(imovel), imovel: sha(imovel),
  chave_idempotencia: chave, cns: '062661', dia, estado: 'AMBIGUO', finalidade: '2',
  alvo: { uf: 'MS', municipio: 'DOURADOS', cartorio: 1, matricula: '19097' }, emolumento_cotado: 57.57 });

test('estado lê só a própria chave, preserva ambiguidade e devolve identidade completa', async () => {
  const raiz = await mkdtemp(join(tmpdir(), 'certidao-estado-'));
  try {
    const k = randomUUID(); const disco = estadoPedidosCertidao(raiz); const v = intento(k);
    assert.equal((await estadoCertidao(k, raiz)).estado, 'AUSENTE');
    assert.equal(await disco.reservar(k, v), true);
    assert.deepEqual((await estadoCertidao(k, raiz)).alvo, v.alvo);
    assert.equal((await estadoCertidao(k, raiz)).estado, 'AMBIGUO');
    await disco.gravar(k, { ...v, protocolo: 'P26101712345D', segredo: 'não publicar' });
    const r = await estadoCertidao(k, raiz);
    assert.equal(r.estado, 'PROTOCOLADO'); assert.equal(r.chave_idempotencia, k);
    assert.equal(r.segredo, undefined);
    await assert.rejects(() => estadoCertidao('../qualquer', raiz));
  } finally { await rm(raiz, { recursive: true, force: true }); }
});

test('reserva sobrevive à meia-noite sem bloquear outro imóvel no mesmo CNS/dia', async () => {
  const raiz = await mkdtemp(join(tmpdir(), 'certidao-reserva-'));
  try {
    const disco = estadoPedidosCertidao(raiz); const a = randomUUID(); const b = randomUUID(); const c = randomUUID();
    assert.equal(await disco.reservar(a, intento(a)), true);
    assert.equal(await disco.reservar(b, intento(b, { imovel: 'b' })), true);
    assert.equal(await disco.reservar(c, intento(c, { dia: '20261018' })), false);
    assert.ok(await disco.ler(b)); assert.equal(await disco.ler(c), null);
  } finally { await rm(raiz, { recursive: true, force: true }); }
});
