import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { test } from 'node:test';

test('servidor.js registra POST /cadastro-pf/consultar na fila', () => {
  const src = readFileSync(new URL('../src/servidor.js', import.meta.url), 'utf8');
  assert.match(src, /POST \/cadastro-pf\/consultar/);
  assert.match(src, /consultarCadastroPf/);
  assert.match(src, /emFila\(\s*'cadastro-pf'/);
});
