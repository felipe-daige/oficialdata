import test from 'node:test';
import assert from 'node:assert/strict';
import { metadadosCookiesSp, classificarManutencaoSp, executarRodadaSp, manterAplicacaoSp, EMISSOR_SP,
  selarEstadoManterSp, deveRegistrarObservacaoSp } from '../src/sefaz-sp/manter.mjs';

const vivo = { http: 200, mesma_rota: true, formulario: true, sair: true, erro: false };
const estado = ocupado => ({ sp: { estado: 'CONEXAO_EXISTENTE', ocupado } });
function fixture({ leitura = vivo, posNavegacao = vivo, paginaExistente = true } = {}) {
  const chamadas = [], salvos = [];let ouvinte, nav = 0;
  const cookies = [{ name: 'FedAuth', domain: 'www4.fazenda.sp.gov.br', path: '/SIDEB/CertidaoNegativaDebitos', value: 'SEGREDO', expires: -1, session: true }];
  return { chamadas, salvos, evento: e => ouvinte(e), nav: () => nav,
    cdp: { ouvir(f) { ouvinte = f;return () => {}; }, async send(m, p, session) {
      chamadas.push([m, p, session]);
      if (m === 'Storage.getCookies') return { cookies };
      if (m === 'Target.getTargetInfo') return { targetInfo: { type: 'page', targetId: 'proprio', url: paginaExistente || nav ? EMISSOR_SP : 'about:blank' } };
      if (m === 'Target.createTarget') return { targetId: 'proprio' };
      if (m === 'Target.attachToTarget') return { sessionId: 'sessao' };
      if (m === 'Page.navigate') { nav++;return {}; }
      if (m === 'Runtime.evaluate') return { result: { value: JSON.stringify(nav ? posNavegacao : leitura) } };
      return {};
    } }, salvarPagina: async p => salvos.push(p), esperar: async () => {},
  };
}
test('metadados só revelam validade e mudança, sem valor do cookie', () => {
  const r = metadadosCookiesSp([{ name: 'FedAuthC1', value: 'SEGREDO', domain: 'www4.fazenda.sp.gov.br', path: '/SIDEB/CertidaoNegativaDebitos', expires: -1, session: true },
    { name: 'cookie-outro', value: 'SEGREDO', domain: 'sso.acesso.gov.br' }], [{ name: 'FedAuthC1', value: 'ANTERIOR', domain: 'www4.fazenda.sp.gov.br', path: '/SIDEB/CertidaoNegativaDebitos' }]);
  assert.equal(r.length, 1);assert.equal(r[0].expira, null);assert.equal(r[0].alterado, true);
  assert.equal(JSON.stringify(r).includes('SEGREDO'), false);
});
test('manutenção exige HTTP e formulário autenticado; DOM ou erro sozinhos não são vida', () => {
  assert.equal(classificarManutencaoSp(vivo), 'APLICACAO_ATIVA');
  assert.equal(classificarManutencaoSp({ ...vivo, http: 503 }), 'VERIFICACAO_INDETERMINADA');
  assert.equal(classificarManutencaoSp({ ...vivo, erro: true }), 'VERIFICACAO_INDETERMINADA');
  assert.equal(classificarManutencaoSp({ http: 0 }), 'REENTRADA_NECESSARIA');
  assert.equal(classificarManutencaoSp({ http: 200, mesma_rota: true, formulario: false, sair: false }), 'VERIFICACAO_INDETERMINADA');
});
test('GET autenticado reutiliza somente a página própria sem navegar ou emitir', async () => {
  const f = fixture();const r = await manterAplicacaoSp({ ...f, pagina: { target: 'proprio' } });
  assert.equal(r.estado, 'APLICACAO_ATIVA');assert.equal(r.reentrada_regular, false);assert.equal(f.nav(), 0);
  const expr = f.chamadas.find(([m]) => m === 'Runtime.evaluate')[1].expression;
  assert.match(expr, /method:'GET'/);assert.match(expr, /redirect:'manual'/);assert.match(expr, /cache:'no-store'/);
  assert.equal(r.emissao, false);assert.equal(JSON.stringify(r).includes('SEGREDO'), false);
  assert.equal(r.conteudo_autenticado.formulario, true);assert.equal(r.conteudo_autenticado.sair, true);
});
test('sessão que pede reentrada tem uma só navegação; login humano pausa sem loop ou clique', async () => {
  const f = fixture({ leitura: { http: 0 }, posNavegacao: { http: 200, login: true } });
  const r = await manterAplicacaoSp({ ...f, pagina: { target: 'proprio' } });
  assert.equal(r.estado, 'AGUARDANDO_INTERVENCAO_HUMANA');assert.equal(f.nav(), 1);
  assert.equal(f.chamadas.filter(([m]) => m === 'Target.closeTarget').length, 1);
  assert.equal(f.chamadas.some(([m]) => m.startsWith('Input.') || m === 'Runtime.callFunctionOn'), false);
});
test('página de manutenção nova é registrada antes da navegação e não toma aba humana', async () => {
  const f = fixture({ paginaExistente: false });const r = await manterAplicacaoSp({ ...f, pagina: null });
  assert.equal(r.estado, 'APLICACAO_ATIVA');assert.equal(f.nav(), 1);
  assert.deepEqual(f.salvos[0], { target: 'proprio' });
  assert.equal(f.chamadas.some(([m]) => m === 'Page.bringToFront'), false);
});
test('pausa persistida impede toda rede e login em novos ciclos do timer', async () => {
  const r = await executarRodadaSp({ anterior: { pausado: true, estado: 'AGUARDANDO_INTERVENCAO_HUMANA' },
    estadoAtendente: () => assert.fail('Sem contato'), executar: () => assert.fail('Sem navegação') });
  assert.equal(r.requisicoes_nesta_rodada, 0);
});
test('emissor ocupado, ato indeterminado ou troca durante a preparação adiam sem executar', async () => {
  const executar = () => assert.fail('Emissor não foi liberado');
  assert.equal((await executarRodadaSp({ estadoAtendente: async () => estado(true), executar })).estado, 'ADIADO_ATENDENTE');
  assert.equal((await executarRodadaSp({ estadoAtendente: async () => estado(false), verificarProcesso: async () => false, executar })).estado, 'ADIADO_IDENTIDADE_OU_ATO');
  let n = 0;
  assert.equal((await executarRodadaSp({ estadoAtendente: async () => estado(++n > 1), verificarProcesso: async () => true, executar })).estado, 'ADIADO_ATENDENTE');
});
test('erro20 ou verificação sem prova pausa a rotina sem declarar nova autenticação', async () => {
  const r = await executarRodadaSp({ estadoAtendente: async () => estado(false), verificarProcesso: async () => true,
    executar: async () => ({ estado: 'VERIFICACAO_INDETERMINADA', emissao: false }) });
  assert.equal(r.pausado, true);assert.equal(r.emissao, false);
});
test('eco de pausa não finge observação nova: observado_em fica, tentado_em anda', () => {
  const anterior = { estado: 'AGUARDANDO_INTERVENCAO_HUMANA', pausado: true, observado_em: '2026-11-03T23:22:07.260Z',
    verificacao_rede_em: '2026-11-03T23:22:07.260Z', ultimo_sucesso_em: '2026-11-03T23:17:04.799Z', vivo_desde: null };
  const r = selarEstadoManterSp({ r: { ...anterior, requisicoes_nesta_rodada: 0 }, anterior,
    agora: new Date('2026-11-06T20:39:46.070Z') });
  assert.equal(r.observado_em, '2026-11-03T23:22:07.260Z');
  assert.equal(r.tentado_em, '2026-11-06T20:39:46.070Z');
  assert.equal(r.sem_observacao_desde, '2026-11-06T20:39:46.070Z');
  assert.equal(r.verificacao_rede_em, '2026-11-03T23:22:07.260Z');
  assert.equal(r.ultimo_sucesso_em, '2026-11-03T23:17:04.799Z');
  assert.equal(deveRegistrarObservacaoSp(r, anterior), false);
});
test('rodada adiada pelo atendente também não conta como observação', () => {
  const anterior = { estado: 'APLICACAO_ATIVA', observado_em: '2026-11-06T12:00:00.000Z' };
  const r = selarEstadoManterSp({ r: { estado: 'ADIADO_ATENDENTE', emissao: false }, anterior,
    agora: new Date('2026-11-06T12:05:00.000Z') });
  assert.equal(r.observado_em, '2026-11-06T12:00:00.000Z');
  assert.equal(r.sem_observacao_desde, '2026-11-06T12:05:00.000Z');
  assert.equal(deveRegistrarObservacaoSp(r, anterior), true); // transição de estado entra no ledger
});
test('observação real anda o relógio, acende vivo_desde e entra no ledger', () => {
  const primeira = selarEstadoManterSp({ r: { estado: 'APLICACAO_ATIVA', requisicoes_nesta_rodada: 1 },
    anterior: null, agora: new Date('2026-11-06T12:00:00.000Z') });
  assert.equal(primeira.observado_em, '2026-11-06T12:00:00.000Z');
  assert.equal(primeira.vivo_desde, '2026-11-06T12:00:00.000Z');
  assert.equal(primeira.sem_observacao_desde, null);
  assert.equal(deveRegistrarObservacaoSp(primeira, null), true);
  const segunda = selarEstadoManterSp({ r: { estado: 'APLICACAO_ATIVA', requisicoes_nesta_rodada: 1 },
    anterior: primeira, agora: new Date('2026-11-06T12:05:00.000Z') });
  assert.equal(segunda.vivo_desde, '2026-11-06T12:00:00.000Z');
  assert.equal(segunda.ultimo_sucesso_em, '2026-11-06T12:05:00.000Z');
  assert.equal(deveRegistrarObservacaoSp(segunda, primeira), true);
  assert.equal(segunda.gate_aberto, false);
  assert.match(segunda.vigencia_conhecida, /max_age_3600/);
});
test('guarda do mantenedor bloqueia emissão e download antes de transmitir', async () => {
  const f = fixture(), original = f.cdp.send;
  f.cdp.send = async (m, p, session) => {
    if (m === 'Runtime.evaluate') {
      f.evento({ sessionId: 'sessao', method: 'Fetch.requestPaused', params: { requestId: 'emitir', request: { url: EMISSOR_SP, method: 'POST' } } });
      f.evento({ sessionId: 'sessao', method: 'Fetch.requestPaused', params: { requestId: 'pdf', request: { url: EMISSOR_SP + '/BaixarCertidao', method: 'GET' } } });
    }
    return original(m, p, session);
  };
  const r = await manterAplicacaoSp({ ...f, pagina: { target: 'proprio' } });
  assert.equal(r.requisicoes_bloqueadas, 2);
  assert.equal(f.chamadas.filter(([m]) => m === 'Fetch.failRequest').length, 2);
});
