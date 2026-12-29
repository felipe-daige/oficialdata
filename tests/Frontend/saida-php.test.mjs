import assert from 'node:assert/strict';
import { rmSync, writeFileSync } from 'node:fs';
import { join } from 'node:path';
import test from 'node:test';
import { raiz } from './support/caminhos.mjs';
import { saidaPhp } from './support/saida-php.mjs';

test('a saída do PHP é reaproveitada e refeita quando o código muda', t => {
    const novo = join(raiz, 'app', `zz-cache-${process.pid}.txt`);
    t.after(() => rmSync(novo, { force: true }));
    const gerar = () => saidaPhp(['sh', '-c', `echo ${process.pid}; date +%s%N`], s => s.trim().split('\n').at(-1));
    const primeira = gerar();
    assert.equal(gerar(), primeira);
    writeFileSync(novo, 'mudou');
    assert.notEqual(gerar(), primeira);
    assert.throws(() => saidaPhp(['echo', 'sem marca'], s => s.match(/^X (.*)$/m)[1]));
});
