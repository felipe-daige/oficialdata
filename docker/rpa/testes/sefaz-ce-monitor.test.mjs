import test from 'node:test';import assert from 'node:assert/strict';import { readFile } from 'node:fs/promises';import { createHash } from 'node:crypto';
import { conferirArquivoCe, provaEntregaCeValida, verificarEntregasCe } from '../src/sefaz-ce/monitor.mjs';
const html = await readFile(new URL('../../../tests/Fixtures/SefazCe/negativa-original.html', import.meta.url));
const pdf = await readFile(new URL('../../../tests/Fixtures/SefazCe/impressao-derivada.pdf', import.meta.url));
const hash = b => createHash('sha256').update(b).digest('hex');
const prova = { ambiente: 'HOMOLOGACAO_PRIVADA', operacao: 'NOVA_EMISSAO_API', documento: '63112970000107', responsavel_id: '42',
 pedido_id: '60014fb2-421c-538a-9d82-54e916cc9e19', conferido_em: '2026-11-03T22:00:00Z', certidao_codigo: '202626503910', sha256: hash(pdf), html_sha256: hash(html) };
const envelope = { estado: 'SUCESSO', formato_original: 'HTML', pdf_tipo: 'IMPRESSAO_DERIVADA', html_content_type: 'text/html;charset=UTF-8',
 html_base64: html.toString('base64'), pdf_base64: pdf.toString('base64'), sha256: hash(pdf), html_sha256: hash(html) };
test('CE monitor confere os bytes/identidade e não chama emissão, captcha ou novo login', async () => {
 const chamadas = [];const r = await verificarEntregasCe({ token: 'SEGREDO', provas: [prova], agora: () => Date.parse('2026-11-04T00:00:00Z'),
 fetchImpl: async (url, opts) => { chamadas.push([url, opts]);return { ok: true, json: async () => envelope }; } });
 assert.equal(r.estado, 'ENTREGAS_ARQUIVADAS_CONFERIDAS');assert.equal(r.itens[0].idade_emissao_segundos, 7200);
 assert.equal(r.emissao_atual, 'NAO_TESTADA_SEM_NOVO_ATO');assert.equal(chamadas[0][0], 'http://rpa-cjf:3023/sefaz-ce/recuperar');
 assert.equal(JSON.parse(chamadas[0][1].body).pedido_id, prova.pedido_id);assert.equal(JSON.stringify(r).includes('SEGREDO'), false);
});
test('CE HTTP200/processo vivo não tornam hash errado, documento trocado ou FALHA em entrega válida', async () => {
 for (const e of [{ ...envelope, sha256: '0'.repeat(64) }, { estado: 'FALHA' }, { ...envelope, pdf_base64: Buffer.from('erro').toString('base64') }]) {
  const r = await verificarEntregasCe({ provas: [prova], agora: () => Date.parse('2026-11-04'), fetchImpl: async () => ({ ok: true, json: async () => e }) });
  assert.equal(r.estado, 'ENTREGA_A_CONFERIR');
 }
 assert.equal(conferirArquivoCe(envelope, { ...prova, documento: '44230464000160' }), false);
});
test('CE prova futura/inválida não provoca requisição e falha de transporte não é repetida', async () => {
 let n = 0;const f = async () => { n++;throw Error('NAO_EXPORTAR'); };
 assert.equal(provaEntregaCeValida({ ...prova, conferido_em: '2099-01-01' }, Date.now()), false);
 assert.equal((await verificarEntregasCe({ provas: [{ ...prova, pedido_id: 'url-arbitraria' }], fetchImpl: f })).estado, 'ENTREGA_A_CONFERIR');assert.equal(n, 0);
 const r = await verificarEntregasCe({ provas: [prova], fetchImpl: f });assert.equal(n, 1);assert.equal(r.itens[0].estado, 'FALHA_CONFERENCIA_ENTREGA');
 assert.equal(JSON.stringify(r).includes('NAO_EXPORTAR'), false);
});
