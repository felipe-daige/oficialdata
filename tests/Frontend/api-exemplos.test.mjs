import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { mkdtemp, writeFile, readFile, readdir, rm } from 'node:fs/promises';
import { readFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { pathToFileURL } from 'node:url';
import { runInNewContext } from 'node:vm';

// Executa o código que a página realmente publica. Nenhuma chamada sai pela rede.
const exemplos = JSON.parse(execFileSync('docker', ['exec', '-i', 'oficialdata-app-test-1', 'php', '/dev/stdin'], {
    input: readFileSync(new URL('./fixtures/api-exemplos.php', import.meta.url)),
}));
const anterior = process.cwd();
const pasta = await mkdtemp(join(tmpdir(), 'oficialdata-exemplos-'));
const fetchAnterior = globalThis.fetch;
try {
    process.chdir(pasta);
    await writeFile('oficialdata.mjs', exemplos.node.codigo);
    let { consultarOficialData: consultar } = await import(pathToFileURL(join(pasta, 'oficialdata.mjs')));
    const chamadas = [];
    globalThis.fetch = async (url, opcoes) => {
        chamadas.push({ url, ...opcoes });
        if (chamadas.length === 1) throw new Error('Timeout depois do aceite');
        return Response.json({ code: chamadas.length === 2 ? 202 : 200, data: [{ protocolo: '123' }] }, { status: chamadas.length === 2 ? 202 : 200 });
    };
    await assert.rejects(consultar('pedido-1', 'token-ficticio'), /Timeout/);
    const arquivos = await readdir('.oficialdata-pedidos');
    const arquivo = join('.oficialdata-pedidos', arquivos.find(f => f.endsWith('.json')));
    const pedido = JSON.parse(await readFile(arquivo, 'utf8'));
    assert.match(pedido.chave, /^[\da-f]{8}-(?:[\da-f]{4}-){3}[\da-f]{12}$/);
    assert.equal(JSON.stringify(pedido).includes('token-ficticio'), false);
    // Novo módulo simula perda de todo estado em memória entre as tentativas.
    ({ consultarOficialData: consultar } = await import(pathToFileURL(join(pasta, 'oficialdata.mjs')) + '?reinicio=1'));
    assert.equal((await consultar('pedido-1', 'token-ficticio')).protocolo, '123');
    assert.equal(chamadas[0].headers['Idempotency-Key'], chamadas[1].headers['Idempotency-Key']);
    assert.equal(chamadas[0].body, chamadas[1].body);
    await consultar('pedido-1', 'token-ficticio');
    assert.equal(chamadas[2].method, 'GET');
    assert.equal(chamadas[2].headers['Idempotency-Key'], undefined);
    assert.equal(chamadas[2].url, 'https://api.exemplo.test/v1/consultas/123');
    globalThis.fetch = async (url, opcoes) => {
        chamadas.push({ url, ...opcoes });
        return Response.json({ code: 202, data: [{ protocolo: '124' }] }, { status: 202 });
    };
    await consultar('pedido-2', 'token-ficticio');
    assert.notEqual(chamadas[3].headers['Idempotency-Key'], pedido.chave);
    const total = chamadas.length;
    await writeFile(arquivo, JSON.stringify({ ...pedido, criadoEm: Date.now() - 25 * 3600000 }));
    await assert.rejects(consultar('pedido-1', 'token-ficticio'), /Prazo de repetição vencido/);
    await writeFile(arquivo, JSON.stringify({ ...pedido, dados: { cpf_cnpj: 'outro' } }));
    await assert.rejects(consultar('pedido-1', 'token-ficticio'), /outros dados/);
    await writeFile(arquivo + '.lock', '');
    await assert.rejects(consultar('pedido-1', 'token-ficticio'), /EEXIST/);
    assert.equal(chamadas.length, total);
    const variaveis = new Map();
    let geradas = 0, puladas = 0;
    const headers = [];
    const pm = {
        request: { body: { raw: '{"cpf_cnpj":"19131243000197"}' }, url: { toString: () => 'https://api.exemplo.test/v1/consultas/pesquisa-previa-bens' }, headers: { upsert: h => headers.push(h) } },
        variables: { replaceIn: valor => valor === '{{$guid}}' ? 'uuid-automatico-' + (++geradas) : valor },
        collectionVariables: { get: k => variaveis.get(k), set: (k,v) => variaveis.set(k,v) },
        execution: { skipRequest: () => puladas++ },
    };
    const executarPostman = () => runInNewContext(exemplos.postman, { pm, console: { error() {} } });
    executarPostman(); executarPostman();
    assert.equal(geradas, 1);
    assert.equal(JSON.stringify(headers[0]), JSON.stringify(headers[1]));
    pm.request.body.raw = '{"cpf_cnpj":"outro"}';
    executarPostman();
    assert.equal(puladas, 1); assert.equal(headers.length, 2);
    pm.request.body.raw = '{"cpf_cnpj":"19131243000197"}';
    const postmanPedido = JSON.parse(variaveis.get('oficialdata_pedido'));
    postmanPedido.criadoEm = Date.now() - 25 * 3600000;
    variaveis.set('oficialdata_pedido', JSON.stringify(postmanPedido));
    executarPostman();
    assert.equal(puladas, 2); assert.equal(headers.length, 2);
    console.log('Postman: chave automática preservada; mudança de dados e prazo vencido impedem o envio.');
    console.log('Node.js: timeout, persistência, replay, GET, novo pedido, prazo, dados e concorrência aprovados; sem rede.');
} finally {
    globalThis.fetch = fetchAnterior;
    process.chdir(anterior);
    await rm(pasta, { recursive: true, force: true });
}
