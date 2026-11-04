import test from 'node:test';import assert from 'node:assert/strict';
import { blocosDeltaSc, extrairDownloadSc, conferirDownloadSc, DOWNLOAD_SC } from '../src/sefaz-sc/documento.mjs';
const bloco = (tipo, texto) => `${texto.length}|${tipo}||${texto}|`;
const delta = url => Buffer.from(bloco('#', '4') + bloco('scriptStartupBlock', JSON.stringify({ text: 'Certidão de débitos fiscais criada com sucesso.' })) + bloco('scriptStartupBlock', JSON.stringify({ text: `Sat.OpenBrowserWindow("${url}", null);` })));
test('SC extrai somente GET pareado do delta sem executar scripts e rejeita corrupção/host/ambiguidade', () => {
 const u = DOWNLOAD_SC + '?rq=IDENTIFICADOR_OPACO_LOCAL';assert.equal(extrairDownloadSc(delta(u)), u);
 assert.equal(blocosDeltaSc(delta(u)).length, 3);
 assert.throws(() => extrairDownloadSc(delta(u).subarray(0, -1)));
 assert.throws(() => conferirDownloadSc(u.replace('sat.sef.sc.gov.br', 'outro.example')));
 assert.throws(() => conferirDownloadSc(u + '&rq=OUTRO'));
 assert.throws(() => extrairDownloadSc(Buffer.concat([delta(u), delta(DOWNLOAD_SC + '?rq=OUTRO')])));
 assert.throws(() => extrairDownloadSc(Buffer.from(bloco('scriptStartupBlock', JSON.stringify({ text: `window.open("${u}")` })))));
});
