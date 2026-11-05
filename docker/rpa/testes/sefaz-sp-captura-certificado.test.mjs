import test from 'node:test';import assert from 'node:assert/strict';
import { criarCapturaCertificadoSp, conferirHistoricoCapturaSp, dominioCapturaSp, preflightCaptchaCertificadoSp } from '../src/sefaz-sp/captura-certificado.mjs';
test('preflight SP só permite o OPTIONS nativo capturado do widget, sem liberar emissão ou outro host', () => {
  const p = { url: 'https://api.hcaptcha.com/getcaptcha/12345678-1234-1234-1234-123456789abc', metodo: 'OPTIONS',
    headers: { origin: 'https://newassets.hcaptcha.com', 'access-control-request-method': 'POST', 'access-control-request-headers': 'content-type' } };
  assert(preflightCaptchaCertificadoSp(p));
  const check = { ...p, url: p.url.replace('/getcaptcha/', '/checkcaptcha/') + '/identificador-nativo-sintetico' };
  assert(preflightCaptchaCertificadoSp(check));
  assert(preflightCaptchaCertificadoSp({ ...check, url: check.url.replace('api.hcaptcha.com', 'hcaptcha.com') }));
  assert(!preflightCaptchaCertificadoSp({ ...check, url: check.url.replace('api.hcaptcha.com', 'nao-medido.hcaptcha.com') }));
  for (const q of [{ ...p, metodo: 'POST' }, { ...p, url: p.url.replace('api.hcaptcha.com', 'externo.example') },
    { ...p, url: 'https://www4.fazenda.sp.gov.br/SIDEB/Emitir' }, { ...p, headers: { ...p.headers, origin: 'https://externo.example' } }])
    assert(!preflightCaptchaCertificadoSp(q));
});
test('captura SP distingue aborto próprio de falha de rede e preserva correlação cifrada', async () => {
  const privados = [], c = criarCapturaCertificadoSp({ registrar: async (t, d) => privados.push([t, d]) });
  const pedido = () => ({ url: () => 'https://api.hcaptcha.com/check?segredo=token', method: () => 'POST',
    postData: () => 'csrf=segredo', headers: () => ({ cookie: 'sigilo' }), failure: () => ({ errorText: 'net::ERR_FAILED' }) });
  const local = pedido(), remoto = pedido();
  await c.pedido(local);await c.bloqueio(local);await c.falha(local);await c.falha(remoto);
  await c.resposta({ url: remoto.url, status: () => 403, headers: () => ({ 'set-cookie': 'sigilo' }) });
  await c.cdp('loadingFailed', { requestId: 'correlacao', errorText: 'mensagem privada' });
  const resumo = JSON.stringify(c.resumo());
  assert.match(resumo, /FALHA_APOS_ABORTO_LOCAL/);assert.match(resumo, /FALHA_SEM_ABORTO_LOCAL/);
  assert.match(resumo, /403/);assert.doesNotMatch(resumo, /segredo|sigilo|correlacao|mensagem privada/);
  assert.equal(privados[0][1].headers.cookie, 'sigilo');assert.equal(privados.at(-1)[1].requestId, 'correlacao');
});
test('captura limita gravações e não divulga domínio arbitrário nem subdomínio falso', async () => {
  let gravados = 0;const c = criarCapturaCertificadoSp({ limite: 1, registrar: async () => gravados++ });
  await c.cdp('a', {});await c.cdp('b', {});assert.equal(gravados, 1);assert.equal(c.resumo().eventos_omitidos, 1);
  assert.equal(dominioCapturaSp('https://segredo.hcaptcha.com.evil.test/a'), 'TERCEIRO_OMITIDO');
  assert.equal(dominioCapturaSp('https://api2.hcaptcha.com/a'), 'api2.hcaptcha.com');
});
test('nova reserva SP exige as três provas sem POST e recusa marcador ou resultado indeterminado novo', () => {
  const rs = ['INDETERMINADO_SEM_REPETICAO', 'DESAFIO_VISUAL_IDENTIFICADO_SEM_RESOLVER', 'DESAFIO_VISUAL_IDENTIFICADO_SEM_RESOLVER']
    .map(estado => ({ estado, post_certificado: 0, emissao: false, gasto_externo_reais: 0 }));
  assert(conferirHistoricoCapturaSp(rs, []));
  assert(!conferirHistoricoCapturaSp(rs, ['certificado-post-unico-reserva.json']));
  assert(!conferirHistoricoCapturaSp(rs, ['certificado-1-CERTIFICADO_POST_RESERVADO.enc']));
  assert(!conferirHistoricoCapturaSp(rs.slice(1), []));
  assert(!conferirHistoricoCapturaSp(rs.map(r => ({ ...r, post_certificado: 1 })), []));
  assert(!conferirHistoricoCapturaSp(rs.map(r => ({ ...r, estado: 'DESCONHECIDO' })), []));
});
