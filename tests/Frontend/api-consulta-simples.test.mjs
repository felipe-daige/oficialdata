import assert from 'node:assert/strict';
import {execFileSync} from 'node:child_process';

const exemplos = JSON.parse(execFileSync('docker', ['exec', 'oficialdata-app-test-1', 'php', 'tests/Frontend/fixtures/api-consulta-simples.php'], {encoding:'utf8'}));
assert.doesNotMatch(exemplos.node.codigo, /Idempotency-Key|randomUUID|pedidoId/);
assert.doesNotMatch(exemplos.php.codigo, /Idempotency-Key|Str::uuid|pedidoId/);
assert.doesNotMatch(exemplos.postman_html, /Pre-request|pm\.request|oficialdata_pedido|Idempotency-Key/);
assert.match(exemplos.postman_html, /Bearer Token/);
assert.match(exemplos.postman_html, /Cada POST inicia uma nova consulta/);
assert.doesNotMatch(exemplos.postman_html, /reaproveita|24 horas/);

const chamadas = [];
const anterior = globalThis.fetch;
globalThis.fetch = async (url, opcoes) => {
    chamadas.push({url, ...opcoes});
    assert.equal(opcoes.headers.Authorization, 'Bearer token-ficticio');
    assert.equal(opcoes.headers['Idempotency-Key'], undefined);
    if (chamadas.length === 1) throw new Error('Timeout simulado');
    return Response.json({code:opcoes.method === 'POST' ? 202 : 200, data:[{protocolo:'123'}]}, {status:opcoes.method === 'POST' ? 202 : 200});
};
try {
    const {consultarOficialData, acompanharOficialData} = await import('data:text/javascript;base64,' + Buffer.from(exemplos.node.codigo).toString('base64'));
    await assert.rejects(consultarOficialData('token-ficticio'), /Timeout/);
    assert.equal(chamadas.length, 1, 'timeout não deve provocar retry automático');
    const pedido = await consultarOficialData('token-ficticio');
    assert.equal(pedido.protocolo, '123');
    assert.equal(chamadas[0].body, chamadas[1].body);
    assert.equal((await acompanharOficialData('token-ficticio', pedido.protocolo)).resposta.code, 200);
    assert.equal(chamadas[2].method, 'GET');
    assert.equal(chamadas[2].url, 'https://api.exemplo.test/v1/consultas/123');
    assert.equal(chamadas[2].body, undefined);
    await assert.rejects(acompanharOficialData('token-ficticio', '../outro'), /protocolo/);
    assert.equal(chamadas.length, 3);
    console.log('Node.js e Postman: só token e dados, POST sem retry automático e GET por protocolo; zero rede real.');
} finally {
    globalThis.fetch = anterior;
}
