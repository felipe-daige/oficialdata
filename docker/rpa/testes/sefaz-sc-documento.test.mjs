import test from 'node:test';import assert from 'node:assert/strict';
import { blocosDeltaSc, extrairDownloadSc, conferirDownloadSc, DOWNLOAD_SC, listaExistenteSc } from '../src/sefaz-sc/documento.mjs';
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
test('SC lista existente exige o mesmo CNPJ e o evento nativo, sem fingir criação', () => {
 const html = 'Lista de CNDs já emitidas para o contribuinte 63.112.970/0001-07 <a id="Body_Main_Main_ctnResultado_btnGerarCnd" href="ctl00$ctl00$ctl00$Body$Main$Main$ctnResultado$btnGerarCnd">Solicitar nova CND</a>';
 const b = Buffer.from(bloco('updatePanel', html));
 assert.equal(listaExistenteSc(b, '63112970000107'), true);assert.equal(listaExistenteSc(b, '44230464000160'), false);
 assert.throws(() => extrairDownloadSc(b));
 assert.equal(listaExistenteSc(Buffer.from(bloco('updatePanel', html.replace('btnGerarCnd', 'OUTRO'))), '63112970000107'), false);
});
