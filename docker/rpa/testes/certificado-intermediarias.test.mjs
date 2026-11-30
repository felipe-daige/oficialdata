import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { mkdtempSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import test from 'node:test';

/*
 * Nó sem certificado A1 (ex.: `rpa-sp-iptu`, 29/11/2026) ainda precisa das intermediárias no banco
 * NSS: o DUC da Prefeitura de SP não manda a Sectigo OV R36 e o Chrome do Linux não a busca.
 */
test('sem A1, prepararCertificado devolve false e mesmo assim importa as intermediárias', async () => {
  const nssdb = mkdtempSync(join(tmpdir(), 'nss-'));
  process.env.RPA_NSSDB = nssdb;
  process.env.RPA_A1_PFX = '';
  const { prepararCertificado } = await import('../src/certificado.js');

  assert.equal(await prepararCertificado(), false);

  const lista = execFileSync('certutil', ['-d', `sql:${nssdb}`, '-L'], { encoding: 'utf8' });
  assert.match(lista, /intermediaria-sectigo-public-server-authentication-ca-ov-r36/);
});
