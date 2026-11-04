import test from 'node:test';import assert from 'node:assert/strict';
import { metadadosCamadasSp } from '../src/sefaz-sp/camadas.mjs';
test('SP separa cookies SIDEB/SSO sem valores ou caminhos identificadores', () => {
  const r = metadadosCamadasSp([
    { name: 'FedAuth', domain: 'www4.fazenda.sp.gov.br', path: '/SIDEB/CertidaoNegativaDebitos', value: 'SEGREDO', expires: -1, session: true },
    { name: 'KEYCLOAK_SESSION', domain: 'idp.sp.gov.br', path: '/id-PRIVADO', value: 'SEGREDO', expires: 1700000000, session: false },
    { name: 'PRIVADO', domain: '.acesso.gov.br', path: '/', value: 'SEGREDO' },
  ], [], 1800000000000);
  assert.equal(r[0].cookies[0].sessao_cliente, true);assert.equal(r[0].cookies[0].expirado_no_cliente, null);
  assert.equal(r[2].cookies[0].expirado_no_cliente, true);assert.equal(r[4].cookies_omitidos, 1);
  assert.equal(JSON.stringify(r).includes('SEGREDO'), false);assert.equal(JSON.stringify(r).includes('PRIVADO'), false);
  assert.ok(r.every(x => x.autentica_servidor === 'NAO_DETERMINADO_POR_COOKIE'));
});
test('SP mudança é booleana por mesma camada/nome/caminho, sem presumir renovação', () => {
  const c = { name: 'FedAuth', domain: 'www4.fazenda.sp.gov.br', path: '/', expires: -1, value: 'NOVO' };
  assert.equal(metadadosCamadasSp([c], [{ ...c, value: 'ANTIGO' }])[0].cookies[0].alterado_nesta_rodada, true);
  assert.equal(metadadosCamadasSp([c], [c])[0].cookies[0].alterado_nesta_rodada, false);
});
