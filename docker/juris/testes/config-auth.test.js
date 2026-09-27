import assert from 'node:assert/strict';
import { test } from 'node:test';

import { lerConfig } from '../src/config.js';
import { tokenValido } from '../src/auth.js';

const TOKEN = 'a'.repeat(64);
const base = { JURIS_DB_URL: 'postgres://u:s@h:5432/juris', JURIS_API_TOKEN: TOKEN };

test('lerConfig lê as variáveis e aplica os padrões', () => {
  assert.deepEqual(lerConfig(base), {
    dbUrl: 'postgres://u:s@h:5432/juris',
    token: TOKEN,
    porta: 8080,
    brutoDir: '/dados/bruto',
  });
});

test('lerConfig recusa variável obrigatória ausente, dizendo qual', () => {
  assert.throws(() => lerConfig({ JURIS_API_TOKEN: TOKEN }), /JURIS_DB_URL/);
  assert.throws(() => lerConfig({ JURIS_DB_URL: base.JURIS_DB_URL, JURIS_API_TOKEN: '   ' }), /JURIS_API_TOKEN/);
});

test('lerConfig recusa token curto: token fraco não pode subir', () => {
  assert.throws(() => lerConfig({ ...base, JURIS_API_TOKEN: 'curto' }), /32/);
});

test('tokenValido aceita só o Bearer exato', () => {
  assert.equal(tokenValido(`Bearer ${TOKEN}`, TOKEN), true);
  assert.equal(tokenValido(`Bearer ${TOKEN}x`, TOKEN), false);
  assert.equal(tokenValido(TOKEN, TOKEN), false);
  assert.equal(tokenValido(undefined, TOKEN), false);
});

test('tokenValido com token configurado vazio recusa tudo, inclusive Bearer vazio', () => {
  assert.equal(tokenValido('Bearer ', ''), false);
  assert.equal(tokenValido('Bearer x', ''), false);
});
