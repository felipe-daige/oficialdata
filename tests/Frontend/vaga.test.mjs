import assert from 'node:assert/strict';
import { spawn } from 'node:child_process';
import { once } from 'node:events';
import { mkdtempSync, rmSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import test from 'node:test';

const modulo = new URL('./support/vaga.mjs', import.meta.url).href;

test('a vaga vale para todos os processos e cai junto com quem a segurava', async t => {
    const pasta = mkdtempSync(join(tmpdir(), 'vagas-'));
    const filhos = [];
    t.after(() => { filhos.forEach(f => f.kill('SIGKILL')); rmSync(pasta, { recursive: true, force: true }); });
    const abrir = () => {
        const f = spawn(process.execPath, ['--input-type=module', '-e',
            `const { vagaDeNavegador } = await import(${JSON.stringify(modulo)}); await vagaDeNavegador(); await vagaDeNavegador(); console.log('dentro'); setInterval(() => {}, 1000);`],
        { env: { ...process.env, VAGAS_NAVEGADOR: '1', VAGAS_NAVEGADOR_DIR: pasta }, stdio: ['ignore', 'pipe', 'pipe'] });
        filhos.push(f);
        return f;
    };
    const primeiro = abrir();
    await once(primeiro.stdout, 'data');
    const segundo = abrir();
    let entrou = false;
    const entrada = once(segundo.stdout, 'data').then(() => { entrou = true; });
    assert.match(String((await once(segundo.stderr, 'data'))[0]), /Esperando vaga/);
    assert.equal(entrou, false);
    primeiro.kill('SIGKILL');
    await entrada;
});

test('quem chega primeiro entra primeiro', async t => {
    const pasta = mkdtempSync(join(tmpdir(), 'vagas-'));
    const filhos = [], ordem = [];
    t.after(() => { filhos.forEach(f => f.kill('SIGKILL')); rmSync(pasta, { recursive: true, force: true }); });
    const abrir = async nome => {
        const f = spawn(process.execPath, ['--input-type=module', '-e',
            `const { vagaDeNavegador } = await import(${JSON.stringify(modulo)}); await vagaDeNavegador(); console.log('dentro'); setInterval(() => {}, 1000);`],
        { env: { ...process.env, VAGAS_NAVEGADOR: '1', VAGAS_NAVEGADOR_DIR: pasta }, stdio: ['ignore', 'pipe', 'pipe'] });
        filhos.push(f);
        const entrou = once(f.stdout, 'data').then(() => { ordem.push(nome); f.kill('SIGKILL'); });
        // O aviso prova que ele já está na fila antes de o próximo chegar.
        return { entrou, naFila: once(f.stderr, 'data') };
    };
    const trava = spawn('flock', [join(pasta, '1'), 'sh', '-c', 'echo ok; exec cat >/dev/null'], { stdio: ['pipe', 'pipe', 'ignore'] });
    filhos.push(trava);
    await once(trava.stdout, 'data');
    const entradas = [];
    for (const nome of ['a', 'b', 'c']) {
        const f = await abrir(nome);
        await f.naFila;
        entradas.push(f.entrou);
    }
    trava.stdin.end();
    await Promise.all(entradas);
    assert.deepEqual(ordem, ['a', 'b', 'c']);
});

test('segurar a vaga não impede o processo de terminar', async t => {
    const pasta = mkdtempSync(join(tmpdir(), 'vagas-'));
    t.after(() => rmSync(pasta, { recursive: true, force: true }));
    const f = spawn(process.execPath, ['--input-type=module', '-e',
        `const { vagaDeNavegador } = await import(${JSON.stringify(modulo)}); await vagaDeNavegador();`],
    { env: { ...process.env, VAGAS_NAVEGADOR_DIR: pasta }, stdio: 'ignore' });
    assert.deepEqual(await once(f, 'exit'), [0, null]);
});
