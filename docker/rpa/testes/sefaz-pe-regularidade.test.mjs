import test from 'node:test';
import assert from 'node:assert/strict';
import { randomUUID, createHash } from 'node:crypto';
import { mkdtemp, rm } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { runInNewContext } from 'node:vm';
import { abrirFormularioPe, criarRegularidadePe, emitirPe, interpretarCertidaoPe, lerEntradaPe, observarCertidaoPe, situacaoPe } from '../src/sefaz-pe/regularidade.mjs';
import { ServicoSp } from '../src/sefaz-sp/servico.mjs';
import { comExclusaoSp } from '../src/sefaz-sp/exclusao.mjs';
import { criarRegistroPedidos } from '../src/sefaz-estaduais/pedidos.mjs';
import { criarFilaSpPe, criarServidorEstadual } from '../src/sefaz-estaduais/servidor.mjs';

test('a situação vem do texto e o PDF original retorna com protocolo e hash', async () => {
  const pdf = Buffer.from('%PDF-fixture');
  const envelope = { http: 200, status: 200, dados: { base64PDF: pdf.toString('base64'),
    listIrregularidades: [], protocolo: 'PE-TESTE-123' } };
  const lida = await interpretarCertidaoPe(envelope, async bytes => {
    assert.deepEqual(bytes, pdf);
    return 'CERTIDÃO DE REGULARIDADE FISCAL\nSituação Fiscal: POSITIVA';
  });
  assert.deepEqual(lida, { estado: 'SUCESSO', situacao: 'POSITIVA', formato_original: 'PDF',
    pdf_tipo: 'ORIGINAL', pdf_base64: pdf.toString('base64'), protocolo: 'PE-TESTE-123',
    irregularidades: [], sha256: createHash('sha256').update(pdf).digest('hex') });
  assert.equal(situacaoPe('Certidão positiva com efeito de negativa'), 'POSITIVA COM EFEITOS DE NEGATIVA');
  assert.equal(situacaoPe('Certidão de Regularidade Fiscal: não constam débitos.'), 'NEGATIVA');
  assert.equal(situacaoPe('Certidão de Regularidade Fiscal. O requerente está em situação regular perante a Fazenda Pública Estadual.'), 'NEGATIVA');
  assert.equal((await interpretarCertidaoPe(envelope, async () => '')).situacao, 'INDETERMINADO');
});

test('500 interno prevalece sobre dados, e irregularidades sem PDF não geram situação', async () => {
  const dados = { protocolo: 123, listIrregularidades: [{ descricao: 'Irregularidade fictícia' }] };
  assert.deepEqual(await interpretarCertidaoPe({ http: 200, status: '500', dados }), {
    estado: 'FALHA', codigo: 'ORIGEM_INDISPONIVEL', recuperavel: false, origem_http: 200, origem_status: 500,
  });
  assert.deepEqual(await interpretarCertidaoPe({ http: 200, status: 200, dados }), {
    estado: 'IRREGULARIDADES_SEM_PDF', protocolo: '123', irregularidades: dados.listIrregularidades,
  });
});

test('autoriza somente o aplicativo PE na leitura positiva e para no restante', async () => {
  for (const permitido of [true, false]) {
    let cliques = 0;
    const page = { goto: async () => {}, clicarPonto: async () => { cliques++; } };
    const tentativa = abrirFormularioPe({
      novaAba: async () => page,
      lerEstado: async () => cliques ? { estado: 'FORMULARIO' } : {
        estado: permitido ? 'CONSENTIMENTO_PE' : 'CONSENTIMENTO_DIVERGENTE', ponto: [10, 10],
      },
    });
    if (permitido) assert.equal(await tentativa, page);
    else await assert.rejects(tentativa, { codigo: 'CONSENTIMENTO_DIVERGENTE' });
    assert.equal(cliques, permitido ? 1 : 0);
  }
});

test('variante sem certificado abre apenas uma nova aba e respeita o freio', async () => {
  let abas = 0;
  let relogins = 0;
  await assert.rejects(abrirFormularioPe({
    novaAba: async () => { abas++; return { goto: async () => {}, close: async () => {} }; },
    lerEstado: async () => ({ estado: 'LOGIN' }),
    relogar: async () => relogins++ === 0
      ? { ok: false, motivo: 'não está no Login Único com a opção de certificado' }
      : { ok: false, motivo: 'FREIO_INTERVALO_MINIMO' },
    somar: () => {}, estadoSp: async () => ({ sessao_valida: false }),
  }), { codigo: 'FREIO_INTERVALO_MINIMO' });
  assert.equal(abas, 2);
  assert.equal(relogins, 2);
});

test('PE aceita CPF na reserva e não processa novamente após reiniciar o registro', async t => {
  const dir = await mkdtemp(join(tmpdir(), 'sefaz-pe-pedidos-'));
  t.after(() => rm(dir, { recursive: true, force: true }));
  const token = 'somente-teste-token-pe';
  let chamadas = 0;
  const servidor = criarServidorEstadual({ token, ufs: ['PE'],
    peRegularidade: { estado: () => ({ estado: 'SOB_DEMANDA' }), consultar: async () => {
      chamadas++;
      return { estado: 'IRREGULARIDADES_SEM_PDF' };
    } },
    registrar: (uf, corpo, executar) => criarRegistroPedidos(dir, { cpfPe: true })(uf, corpo, executar),
  });
  await new Promise(resolve => servidor.listen(0, '127.0.0.1', resolve));
  t.after(async () => {
    servidor.closeAllConnections();
    await new Promise(resolve => servidor.close(resolve));
  });
  const url = 'http://127.0.0.1:' + servidor.address().port;
  const headers = { Authorization: 'Bearer ' + token };
  const pedido = { documento: '12345678909', pedido_id: randomUUID() };
  const enviar = (rota, corpo = pedido) => fetch(url + rota, { method: 'POST', headers, body: JSON.stringify(corpo) });
  const resultados = await Promise.all([enviar('/sefaz-pe/certidao'), enviar('/sefaz-pe/certidao')]);
  const corpos = await Promise.all(resultados.map(r => r.json()));
  assert.equal(corpos.filter(r => r.estado === 'IRREGULARIDADES_SEM_PDF').length, 1);
  assert.equal(corpos.filter(r => ['PEDIDO_JA_RECEBIDO_CONFERIR_RESULTADO', 'REGISTRO_PEDIDO_A_CONFERIR'].includes(r.codigo)).length, 1);
  assert.equal((await (await enviar('/sefaz-pe/certidao')).json()).codigo, 'PEDIDO_JA_RECEBIDO_CONFERIR_RESULTADO');
  const conflito = await enviar('/sefaz-pe/certidao', { ...pedido, documento: '63112970000107' });
  assert.equal((await conflito.json()).codigo, 'PEDIDO_ID_CONFLITANTE');
  assert.equal(chamadas, 1);
  assert.equal((await enviar('/sefaz-sp/certidao')).status, 404);
  assert.equal((await enviar('/sefaz-pe/preparar')).status, 404);
});

test('serviço PE limita a uma execução de Chrome por vez', async () => {
  let resolver;
  const conectar = new Promise(resolve => { resolver = resolve; });
  const servico = criarRegularidadePe({ evidencia: '/tmp/evidencia-pe', chave2c: 'fake',
    sp: { comChromeParaPe: () => conectar } });
  const primeira = servico.consultar({ documento: '63112970000107' });
  assert.equal((await servico.consultar({ documento: '12345678909' })).codigo, 'ATENDIMENTO_PE_OCUPADO');
  resolver(null);
  await primeira;
  assert.equal(servico.estado().ocupado, false);
});

test('a tela de consentimento exige a origem gov.br e o nome exato do aplicativo', () => {
  const govbr = 'https://sso.acesso.gov.br';
  const portal = 'https://atendimento.sefaz.pe.gov.br';
  const botao = { innerText: 'Autorizar', getClientRects: () => [{}], scrollIntoView: () => {},
    getBoundingClientRect: () => ({ x: 5, y: 5, width: 10, height: 10 }) };
  function estado(origem, app) {
    return runInNewContext('(' + lerEntradaPe.toString() + ')(...' + JSON.stringify([portal, govbr, '/form', 'button']) + ')', {
      document: { body: { innerText: 'Autorização para compartilhamento\n' + app }, querySelectorAll: () => [botao] },
      location: { origin: origem, pathname: '/authorize' },
    }).estado;
  }
  assert.equal(estado(govbr, 'e-Fisco - Sefaz PE'), 'CONSENTIMENTO_PE');
  assert.equal(estado(govbr, 'Serviço: e-Fisco - Sefaz PE'), 'CONSENTIMENTO_PE');
  assert.equal(estado(govbr, 'Serviço: e-Fisco - Sefaz SP'), 'CONSENTIMENTO_DIVERGENTE');
  assert.equal(estado(govbr, 'Serviço: e-Fisco - Sefaz PE Terceiros'), 'CONSENTIMENTO_DIVERGENTE');
  assert.equal(estado(govbr, 'e-Fisco - Sefaz SP'), 'CONSENTIMENTO_DIVERGENTE');
  assert.equal(estado(govbr, 'e-Fisco - Sefaz PE Terceiros'), 'CONSENTIMENTO_DIVERGENTE');
  assert.equal(estado(portal, 'e-Fisco - Sefaz PE'), 'CONSENTIMENTO_DIVERGENTE');
});

test('a volta em branco do portal depois de Autorizar leva ao formulário', async () => {
  const portal = 'https://atendimento.sefaz.pe.gov.br';
  const ler = (origem, caminho, texto = '') => runInNewContext('(' + lerEntradaPe.toString() + ')(...'
    + JSON.stringify([portal, 'https://sso.acesso.gov.br', '/form', 'button']) + ')', {
    document: { body: { innerText: texto }, querySelectorAll: () => [], querySelector: () => null },
    location: { origin: origem, pathname: caminho },
  });
  assert.equal(ler(portal, '/portalsefaz/lowcode/form/frm_psfz_home/default').estado, 'PORTAL_AUTENTICADO');
  assert.equal(ler(portal, '/lowcode/public/form/frm_psfz_home/default'), null);
  assert.equal(ler('https://outro.gov.br', '/portalsefaz/lowcode/form/frm_psfz_home/default'), null);

  const destinos = [];
  const page = { goto: async destino => { destinos.push(destino); } };
  const estados = [{ estado: 'PORTAL_AUTENTICADO' }, { estado: 'PORTAL_AUTENTICADO' }, { estado: 'FORMULARIO' }];
  const resultado = await abrirFormularioPe({
    novaAba: async () => page, lerEstado: async () => estados.shift(), esperaRetornoMs: 0,
    estadoSp: () => assert.fail('Sem consulta à sessão SP'), relogar: () => assert.fail('Sem relogin'),
  });
  assert.equal(resultado, page);
  assert.deepEqual(destinos, [portal + '/', portal + '/lowcode/form/frm_psfz_cert_regularidade_fiscal/default']);
});

test('espera no retorno em branco antes de abrir o formulário', async () => {
  const destinos = [];
  const inicio = Date.now();
  let foiEm = null;
  const page = { goto: async destino => { destinos.push(destino); if (destino.endsWith('/default')) foiEm = Date.now() - inicio; } };
  const resultado = await abrirFormularioPe({
    novaAba: async () => page, esperaRetornoMs: 1200,
    lerEstado: async () => (foiEm === null ? { estado: 'PORTAL_AUTENTICADO' } : { estado: 'FORMULARIO' }),
    estadoSp: () => assert.fail('Sem consulta à sessão SP'), relogar: () => assert.fail('Sem relogin'),
  });
  assert.equal(resultado, page);
  assert.equal(destinos.length, 2);
  assert.ok(foiEm >= 1200, 'abriu o formulário cedo demais: ' + foiEm);
});

test('home com Login com gov.br depois do retorno repete a entrada, com teto', async () => {
  const cliques = [];
  const page = { goto: async () => {}, clicarPonto: async (...p) => { cliques.push(p); } };
  const roteiro = [{ estado: 'ENTRADA', ponto: [1, 1] }, { estado: 'CONSENTIMENTO_PE', ponto: [2, 2] },
    { estado: 'PORTAL_AUTENTICADO' }, { estado: 'ENTRADA', ponto: [1, 1] }, { estado: 'CONSENTIMENTO_PE', ponto: [2, 2] },
    { estado: 'PORTAL_AUTENTICADO' }, { estado: 'FORMULARIO' }];
  const resultado = await abrirFormularioPe({
    novaAba: async () => page, lerEstado: async () => roteiro.shift(), esperaRetornoMs: 0, intervaloEntradaMs: 0,
    estadoSp: () => assert.fail('Sem consulta à sessão SP'), relogar: () => assert.fail('Sem relogin'),
  });
  assert.equal(resultado, page);
  assert.deepEqual(cliques, [[1, 1], [2, 2], [1, 1], [2, 2]]);

  let entradas = 0;
  await assert.rejects(abrirFormularioPe({
    novaAba: async () => ({ goto: async () => {}, clicarPonto: async () => { entradas++; }, close: async () => {} }),
    lerEstado: async () => ({ estado: 'ENTRADA', ponto: [1, 1] }), esperaMs: 1200, intervaloEntradaMs: 0, entradasMax: 3,
    estadoSp: () => assert.fail('Sem consulta à sessão SP'), relogar: () => assert.fail('Sem relogin'),
  }), { codigo: 'FORMULARIO_PE_INDISPONIVEL' });
  assert.equal(entradas, 3, 'para na terceira entrada');
});

test('captura apenas o XHR do alvo e impede um segundo envio na mesma aba', () => {
  const origem = 'https://atendimento.sefaz.pe.gov.br';
  const rota = '/lowcode/faas/run/IntegracaoSefazCertidao';
  const janela = {};
  class Xhr extends EventTarget {
    open() {}
    send() { this.enviado = true; }
    abort() { this.abortado = true; }
  }
  const doc = '63112970000107';
  runInNewContext('(' + observarCertidaoPe.toString() + ')(...' + JSON.stringify([origem, rota, doc, '2']) + ')', {
    location: { origin: origem, href: origem + '/form' }, XMLHttpRequest: Xhr, window: janela, URL,
  });
  const enviar = (documento, status) => {
    const xhr = new Xhr();
    xhr.open('POST', rota);
    xhr.send(JSON.stringify({ execute: 'certidaoRegularidadeFiscal', data: { tp: 2, nuDoc: documento } }));
    xhr.status = 200;
    xhr.responseText = JSON.stringify({ context: { response: { status, data: { protocolo: 'PE-TESTE' } } } });
    xhr.dispatchEvent(new Event('loadend'));
    return xhr;
  };
  enviar('12345678909', 500);
  assert.equal(janela.resultadoCertidaoPe, undefined);
  assert.equal(janela.envioCertidaoPe, undefined);
  assert.equal(enviar(doc, 200).enviado, true);
  assert.equal(janela.resultadoCertidaoPe.dados.protocolo, 'PE-TESTE');
  assert.equal(enviar(doc, 500).abortado, true);
  assert.equal(janela.resultadoCertidaoPe.status, 200);
});

for (const [nome, sonda, sessao, deveRelogar, codigo] of [
  ['válida', { emissor: true, autenticado: true, formulario: true }, true, false, 'SESSAO_SP_VIVA_PE_SEM_LOGIN'],
  ['expirada', { login: true }, false, true, 'FREIO_INTERVALO_MINIMO'],
  ['indeterminada', { erroSso: true }, null, false, 'SESSAO_SP_NAO_CONFERIDA'],
]) {
  test('sessão SP '+nome+' decide o relogin PE e aparece no GET de SP', async t => {
    const dir = await mkdtemp(join(tmpdir(), 'sefaz-pe-sp-'));
    const movimentos = [];
    let chamadasFreio = 0;
    const pagePe = {
      bloquearUrls: async urls => { assert(urls.includes('*logout*')); movimentos.push('bloqueio'); },
      aoAbrirDocumento: async () => {},
      goto: async url => { movimentos.push(url); },
      avaliar: async () => ({ estado: 'LOGIN' }),
      close: async opcoes => { assert.equal(opcoes.preservarUltima, true); movimentos.push('fechou PE'); },
      clicarPonto: async () => assert.fail('Não clicar nesta entrada'),
    };
    const pageSp = {
      setRequestInterception: async () => {}, on: () => {},
      goto: async () => {
        movimentos.push('sondou SP');
        return { status: () => 200 };
      },
      waitForFunction: async () => {}, evaluate: async () => sonda,
      close: async () => movimentos.push('fechou sonda'),
    };
    const browserSp = {
      connected: true, newPage: async () => pageSp, disconnect: async () => assert.fail('PE deve preservar a conexão SP'),
    };
    const navPe = {
      newPage: async () => pagePe,
      disconnect: async () => movimentos.push('desconectou PE'),
    };
    const sp = new ServicoSp({
      perfil: () => dir, endpoint: () => 'http://127.0.0.1:9346', relogar: () => assert.fail('Relogin do SP'),
      exclusao: fn => comExclusaoSp(fn, { arquivo: join(dir, 'operacao.lock') }),
      conectarPe: async (perfil, endpoint) => {
        assert.equal(perfil, dir); assert.equal(endpoint, 'http://127.0.0.1:9346');
        return navPe;
      },
    });
    sp.browser = browserSp;
    const pe = criarRegularidadePe({ sp, evidencia: dir, chave2c: 'fake', criarRelogin: opcoes => {
      assert.equal(opcoes.grupo, 'sefaz-pe');
      assert.equal(opcoes.dir, '/estado/govbr-manter');
      return async (page, rotulo, nav) => {
        chamadasFreio++;
        assert.equal(page, pagePe); assert.equal(rotulo, 'sefazpe'); assert.equal(nav, navPe);
        assert.equal((await sp.sondar()).estado, 'SESSAO_OCUPADA');
        return { ok: false, motivo: 'FREIO_INTERVALO_MINIMO' };
      };
    } });
    const token = 'somente-teste-sp-pe';
    const servidor = criarServidorEstadual({ token, sp, peRegularidade: pe, ufs: ['SP', 'PE'] });
    await new Promise(resolve => servidor.listen(0, '127.0.0.1', resolve));
    t.after(async () => {
      servidor.closeAllConnections();
      await new Promise(resolve => servidor.close(resolve));
      await rm(dir, { recursive: true, force: true });
    });
    const url = 'http://127.0.0.1:' + servidor.address().port;
    const headers = { Authorization: 'Bearer ' + token };
    const resposta = await fetch(url + '/sefaz-pe/certidao', { method: 'POST', headers,
      body: JSON.stringify({ documento: '63112970000107', pedido_id: randomUUID() }) });
    assert.deepEqual(await resposta.json(), { estado: 'FALHA', codigo, recuperavel: false,
      relogins: 0, rodadas: 0, custo_estimado_brl: 0 });
    assert.equal(chamadasFreio, deveRelogar ? 1 : 0);
    assert.deepEqual(await (await fetch(url + '/sefaz-sp/estado', { headers })).json(), sp.estado());
    assert.equal(sp.estado().sessao_valida, sessao);
    assert.deepEqual(movimentos, ['bloqueio', 'https://atendimento.sefaz.pe.gov.br/', 'sondou SP',
      'fechou sonda', 'fechou PE', 'desconectou PE']);
  });
}

test('sessão PE reaproveitada chega ao formulário sem sondar ou relogar SP', async () => {
  const page = { goto: async url => assert.equal(url, 'https://atendimento.sefaz.pe.gov.br/') };
  const resultado = await abrirFormularioPe({
    novaAba: async () => page, lerEstado: async () => ({ estado: 'FORMULARIO' }),
    estadoSp: () => assert.fail('Sessão PE já aceita'), relogar: () => assert.fail('Sem relogin'),
  });
  assert.equal(resultado, page);
});

test('SP tem prioridade se chegar antes da admissão de PE na fila compartilhada', async () => {
  let pendente = Promise.resolve();
  const fila = criarFilaSpPe((conta, _rotulo, fn) => {
    assert.equal(conta, 'sefaz-sp');
    const atual = pendente.then(fn);
    pendente = atual.catch(() => {});
    return atual;
  });
  const pe = fila.pe('sefaz-pe', 'pe', () => assert.fail('SP já pediu atendimento'));
  const sp = fila.principal('sefaz-sp', 'sp', () => 'SP_ATENDIDO');
  assert.equal(fila.spPendente(), true);
  assert.equal((await pe).codigo, 'PRIORIDADE_SP');
  assert.equal(await sp, 'SP_ATENDIDO');
  assert.equal(fila.spPendente(), false);
});

test('emissão traz a aba para a frente e separa pedido não enviado de resposta perdida', async () => {
  for (const [enviou, codigo] of [[false, 'PROSSEGUIR_SEM_ENVIO'], [true, 'RESULTADO_INDETERMINADO_SEM_REPETICAO']]) {
    const passos = [];
    const page = {
      bringToFront: async () => { passos.push('frente'); },
      clicarPonto: async () => { passos.push('prosseguir'); },
      avaliar: async expressao => {
        if (expressao.startsWith('(function preencherPesquisa') || expressao.includes('preencherPesquisa')) return true;
        if (expressao.includes('#idBtnConfirmaBso')) return [10, 10];
        if (expressao.includes('envioCertidaoPe')) return enviou ? 123 : null;
        return null;
      },
    };
    const r = await emitirPe(page, '63112970000107', '2', () => {}, { esperaBotaoMs: 100, esperaRespostaMs: 100 });
    assert.equal(r.codigo, codigo);
    assert.deepEqual(passos, ['frente', 'frente', 'prosseguir']);
  }
});

test('login que devolve a aba ao SIDEB de SP volta ao portal do PE e entra de novo', async () => {
  const portal = 'https://atendimento.sefaz.pe.gov.br';
  const ler = (href, readyState = 'complete') => {
    const u = new URL(href);
    return runInNewContext('(' + lerEntradaPe.toString() + ')(...'
      + JSON.stringify([portal, 'https://sso.acesso.gov.br', '/form', 'button']) + ')', {
      document: { body: { innerText: '' }, readyState, querySelectorAll: () => [], querySelector: () => null },
      location: { origin: u.origin, pathname: u.pathname, hostname: u.hostname, protocol: u.protocol },
    });
  };
  assert.equal(ler('https://www4.fazenda.sp.gov.br/SIDEB/CertidaoNegativaDebitos/EmitirECND').estado, 'FORA_DO_PORTAL');
  assert.equal(ler('https://www4.fazenda.sp.gov.br/SIDEB/', 'loading'), null);
  assert.equal(ler('https://certificado.sso.acesso.gov.br/login'), null);
  assert.equal(ler('https://sso.acesso.gov.br/x'), null);
  assert.equal(ler('about:blank'), null);

  const destinos = [];
  const cliques = [];
  const page = { goto: async d => { destinos.push(d); }, clicarPonto: async (...p) => { cliques.push(p); } };
  const roteiro = [{ estado: 'LOGIN' }, { estado: 'FORA_DO_PORTAL' }, { estado: 'ENTRADA', ponto: [1, 1] },
    { estado: 'CONSENTIMENTO_PE', ponto: [2, 2] }, { estado: 'PORTAL_AUTENTICADO' }, { estado: 'FORMULARIO' }];
  let relogins = 0;
  const resultado = await abrirFormularioPe({
    novaAba: async () => page, lerEstado: async () => roteiro.shift(), esperaRetornoMs: 0, intervaloEntradaMs: 0,
    estadoSp: async () => ({ sessao_valida: false }), somar: () => {},
    relogar: async () => { relogins++; return { ok: true, rodadas: 2 }; },
  });
  assert.equal(resultado, page);
  assert.equal(relogins, 1);
  assert.deepEqual(cliques, [[1, 1], [2, 2]]);
  assert.deepEqual(destinos, [portal + '/', portal + '/', portal + '/lowcode/form/frm_psfz_cert_regularidade_fiscal/default']);
});

test('captura o corpo medido em 17/12, com execute dentro de params', () => {
  const origem = 'https://atendimento.sefaz.pe.gov.br';
  const rota = '/lowcode/faas/run/IntegracaoSefazCertidao';
  const janela = {};
  class Xhr extends EventTarget {
    open() {}
    send() { this.enviado = true; }
    abort() { this.abortado = true; }
  }
  const doc = '63112970000107';
  runInNewContext('(' + observarCertidaoPe.toString() + ')(...' + JSON.stringify([origem, rota, doc, '2']) + ')', {
    location: { origin: origem, href: origem + '/form' }, XMLHttpRequest: Xhr, window: janela, URL, Date,
  });
  const xhr = new Xhr();
  xhr.open('POST', rota);
  xhr.send(JSON.stringify({ params: { execute: 'certidaoRegularidadeFiscal', input_token: 'x' },
    data: { tp: '2', nuDoc: doc, tokenBso: 'y' } }));
  assert.equal(typeof janela.envioCertidaoPe, 'number');
  xhr.status = 200;
  xhr.responseText = JSON.stringify({ context: { response: { status: 200, data: { protocolo: '2026.000022873082-19', base64PDF: 'JVBERi0=' } } } });
  xhr.dispatchEvent(new Event('loadend'));
  assert.equal(janela.resultadoCertidaoPe.status, 200);
  assert.equal(janela.resultadoCertidaoPe.dados.protocolo, '2026.000022873082-19');
});
