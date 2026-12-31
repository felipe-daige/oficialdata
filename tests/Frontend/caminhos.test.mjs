import assert from 'node:assert/strict';
import { existsSync, mkdirSync, mkdtempSync, readdirSync, readFileSync, rmSync, symlinkSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join, relative } from 'node:path';
import test from 'node:test';
import { fileURLToPath } from 'node:url';
import { caminhoPublico, evidencias, publico, raiz } from './support/caminhos.mjs';

test('nenhum teste fixa a pasta pública ou as saídas da produção', () => {
    const producao = /\/var\/www\/html\/oficialdata\/(?:assets-privados|storage|public)/;
    // Mesmo relativo, esse link da worktree aponta para os arquivos privados da produção.
    const linkPrivado = /assets-privados\//;
    const infracoes = [];
    for (const entrada of readdirSync(join(raiz, 'tests'), { recursive: true, withFileTypes: true })) {
        if (!entrada.isFile()) continue;
        const arquivo = join(entrada.parentPath, entrada.name);
        const texto = readFileSync(arquivo, 'utf8');
        if (producao.test(texto) || (/\.(mjs|sh)$/.test(arquivo) && linkPrivado.test(texto))) {
            infracoes.push(relative(raiz, arquivo));
        }
    }
    assert.deepEqual(infracoes, [], 'Use o helper de caminhos em ' + infracoes.join(', '));
});

test('publico lê o checkout do teste com ou sem a barra inicial', () => {
    const url = new URL('../../public/js/estudio.js', import.meta.url);
    const local = readFileSync(url);
    assert.equal(caminhoPublico('/js/estudio.js'), fileURLToPath(url));
    assert.deepEqual(publico('/js/estudio.js'), local);
    assert.equal(publico('js/estudio.js', 'utf8'), local.toString());
    assert.throws(() => publico('../package.json'), /fora do public/);
});

test('evidências ficam isoladas por padrão e respeitam o diretório da rodada', t => {
    const base = mkdtempSync(join(tmpdir(), 'caminhos-'));
    t.after(() => rmSync(base, { recursive: true, force: true }));
    for (const [chave, valor] of Object.entries({ TMPDIR: base, EVIDENCIAS_DIR: '' })) {
        const anterior = process.env[chave];
        process.env[chave] = valor;
        t.after(() => {
            if (anterior === undefined) delete process.env[chave];
            else process.env[chave] = anterior;
        });
    }

    const a = evidencias('tela');
    const b = evidencias('tela');
    assert.notEqual(a, b);
    assert.ok(a.startsWith(base + '/') && existsSync(a) && existsSync(b));

    const legado = join(base, 'personalizada');
    assert.equal(evidencias('tela', legado), legado);
    process.env.EVIDENCIAS_DIR = join(base, 'rodada');
    assert.equal(evidencias('tela'), join(base, 'rodada', 'tela'));
    assert.equal(evidencias('tela', legado), join(base, 'rodada', 'tela'));
    assert.throws(() => evidencias('../outra'), /inválido/);
    for (const pasta of ['assets-privados', 'storage']) {
        const protegida = join(base, 'oficialdata', pasta);
        mkdirSync(protegida, { recursive: true });
        const link = join(base, 'link-' + pasta);
        symlinkSync(protegida, link, 'dir');
        process.env.EVIDENCIAS_DIR = join(link, 'nova');
        assert.throws(() => evidencias('tela'), /protegida/);
        assert.deepEqual(readdirSync(protegida), []);
    }
});
