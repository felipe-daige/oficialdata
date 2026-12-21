import test from 'node:test';
import assert from 'node:assert/strict';
import { EventEmitter } from 'node:events';
import { mkdtemp, readdir, readFile, rm, writeFile } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { planoDf, conferirPedidoDf, vigiarDf, capturarDf, EMISSAO_DF, RELATORIO_DF } from '../src/sefaz-df/ato.mjs';
import { pedirCertidaoDf } from '../src/sefaz-df/certidao.mjs';
import { criarRegistroPedidos } from '../src/sefaz-estaduais/pedidos.mjs';
import { criarServidorEstadual } from '../src/sefaz-estaduais/servidor.mjs';

const DOC = '63112970000107';
const corpo = doc => JSON.stringify({ Identificador: '2', ArgumentoPesquisa: doc, TipoCertidao: 'C',
  FinalidadeCertidao: '21', EmiteCertidao: 'N', AreaDeSolicitacao: 'P', TurnstileToken: 'token-local' });
const relatorio = doc => 'https://ww1.receita.fazenda.df.gov.br/WPI' + RELATORIO_DF
  + '?P_Argumento_Pesquisa=' + doc + '&P_Identificador=2&P_Tipo_Certidao=1&P_Finalidade_Certidao=21';
async function fixture(t, aoMarcar) {
  const cdp = new EventEmitter(), comandos = [];
  cdp.send = async (m, a) => { comandos.push([m, a]);return m === 'Fetch.getResponseBody'
    ? { body: Buffer.from('%PDF-original-local').toString('base64'), base64Encoded: true } : {}; };
  cdp.detach = async () => {};
  const page = { target: () => ({ createCDPSession: async () => cdp }), close: async () => {} };
  let marcadores = 0;
  const guarda = await vigiarDf(page, planoDf(DOC), { marcarInicio: async () => { marcadores++;await aoMarcar?.(); } });
  t.after(() => guarda.fechar());
  const evento = async e => { for (const f of cdp.listeners('Fetch.requestPaused')) await f(e); };
  return { guarda, comandos, evento, marcadores: () => marcadores };
}
test('DF restringe alvo tipo finalidade e desafio; plano não exporta token', () => {
  // Qualquer CNPJ desde 08/12/2026; formato inválido continua recusado antes de abrir o Chrome.
  assert.equal(planoDf('19.131.243/0001-97').documento, '19131243000197');
  assert.throws(() => planoDf('123'), /ALVO_DF_INVALIDO/);assert.throws(() => planoDf('00000000000000'), /ALVO_DF_INVALIDO/);
  const p = planoDf(DOC);assert.equal(p.gate_aberto, false);assert.equal(p.custo_solver, 0);
  assert.equal(conferirPedidoDf(corpo(DOC), p), true);
  assert.throws(() => conferirPedidoDf(corpo('44230464000160'), p));
  assert.throws(() => conferirPedidoDf(corpo(DOC).replace('"21"', '"17"'), p));
  assert.throws(() => conferirPedidoDf(corpo(DOC).replace('token-local', ''), p));
});
test('DF captura bytes originais após um POST e um relatório conferido', async t => {
  const f = await fixture(t);
  await f.evento({ requestId: 'p', request: { url: EMISSAO_DF, method: 'POST', postData: corpo(DOC) } });
  await f.evento({ requestId: 'r', request: { url: relatorio(DOC), method: 'GET' } });
  await f.evento({ requestId: 'r', responseStatusCode: 200, request: { url: relatorio(DOC), method: 'GET' } });
  const r = await f.guarda.esperar();assert.equal(r.estado, 'SUCESSO');assert.equal(r.bytes.toString(), '%PDF-original-local');
  assert.equal(r.posts, 1);assert.equal(r.relatorios, 1);assert.equal(f.marcadores(), 1);
});
test('DF bloqueia POST concorrente adicional antes de transmitir', async t => {
  const f = await fixture(t), evento = id => ({ requestId: id,
    request: { url: EMISSAO_DF, method: 'POST', postData: corpo(DOC) } });
  await Promise.all([f.evento(evento('p1')), f.evento(evento('p2'))]);
  assert.equal(f.marcadores(), 1);assert.equal((await f.guarda.esperar()).estado, 'FALHA');
  assert.ok(f.comandos.some(([m, d]) => m === 'Fetch.failRequest' && d.requestId === 'p2'));
});
test('DF recusa relatório de outro alvo e preflight falho não clica em emitir', async t => {
  const f = await fixture(t);
  await f.evento({ requestId: 'x', request: { url: relatorio('44230464000160'), method: 'GET' } });
  assert.equal((await f.guarda.esperar()).estado, 'FALHA');assert.equal(f.marcadores(), 0);
  let cliques = 0, fechou = false;
  const r = await capturarDf({ evaluate: async () => { cliques++; } }, DOC, { confirmo: true,
    preparar: async () => ({ pronto: false, codigo: 'VERIFICACAO_NATIVA_NAO_CONCLUIDA' }),
    vigiar: async () => ({ estado: () => ({ posts: 0 }), fechar: async () => { fechou = true; } }) });
  assert.equal(r.posts, 0);assert.equal(cliques, 0);assert.equal(fechou, true);
});

const nadaEnviado = { estado: 'FALHA', codigo: 'DF_NADA_ENVIADO', posts: 0, recuperavel: true };
const post = { requestId: 'p', request: { url: EMISSAO_DF, method: 'POST', postData: corpo(DOC) } };
const recusar = status => pausa => pausa({ ...post, responseStatusCode: status });

async function atendimento(t, { aoEntrar, falha, verificar, emitir, resposta, aoFechar, pedido = { documento: DOC } } = {}) {
  const base = await mkdtemp(join(tmpdir(), 'df-local-'));
  t.after(() => rm(base, { recursive: true, force: true }));
  const eventos = [], comandos = [], cdp = new EventEmitter();
  cdp.send = async (metodo, dados) => {
    comandos.push([metodo, dados?.requestId]);
    if (metodo !== 'Fetch.getResponseBody') return {};
    if (resposta instanceof Error) throw resposta;
    if (typeof resposta === 'function') return resposta();
    return resposta ?? { body: '%PDF-local', base64Encoded: false };
  };
  cdp.detach = async () => {};
  const page = Object.assign(new EventEmitter(), {
    target: () => ({ createCDPSession: async () => cdp }),
    close: async () => {
      comandos.push(['fechar']);
      await aoFechar?.(cdp.listeners('Fetch.requestPaused')[0]);
    },
    goto: async () => {
      aoEntrar?.(page);
      if (falha) throw falha;
    },
    waitForSelector: async () => {}, type: async () => {}, $eval: async () => true,
    waitForFunction: async (fn, opcoes) => {
      if (String(fn).includes('cf-turnstile')) await verificar?.(page, opcoes);
    },
    evaluate: async fn => {
      if (String(fn).includes('seletores')) return { documento: DOC, gerar: 1, seletores: ['Junto ao GDF', 'Certidão de Débitos'] };
      if (String(fn).includes('BOTAO_DF')) {
        const pausa = cdp.listeners('Fetch.requestPaused')[0];
        await pausa(post);
        await emitir(pausa);
      }
    },
  });
  const r = await pedirCertidaoDf(pedido, {
    base, comChrome: async (_rotulo, fn) => fn(page), registrar: e => eventos.push(e),
  });
  for (const nome of ['framenavigated', 'console', 'pageerror']) assert.equal(page.listenerCount(nome), 0, nome);
  const pastas = await readdir(base);
  return { r, eventos, comandos, pastas, arquivos: pastas.length ? await readdir(join(base, pastas[0])) : [] };
}

function conferirFalhaNativa(x, sinais, extras = {}) {
  const espera_ms = x.eventos[0]?.turnstile?.espera_ms;
  assert.ok(Number.isInteger(espera_ms) && espera_ms >= 0);
  assert.deepEqual(x.eventos, [{ evento: 'SEFAZ_DF_FALHA', etapa: 'VERIFICACAO_NATIVA',
    codigo: 'VERIFICACAO_NATIVA_NAO_CONCLUIDA', posts: 0, relatorios: 0, turnstile: { espera_ms, ...sinais }, ...extras }]);
  assert.deepEqual(x.r, nadaEnviado);
  assert.deepEqual(x.pastas, []);
}

test('DF registra o iframe e o erro 600010 desde a entrada, sem emissão nem espera adicional', async t => {
  const esperas = [];
  const x = await atendimento(t, {
    aoEntrar(page) {
      page.emit('framenavigated', { parentFrame: () => ({}),
        url: () => 'https://challenges.cloudflare.com/turnstile/?segredo=' + DOC });
      page.emit('console', { text: () => '[Cloudflare Turnstile] Error: 600010. cookie=privado ' + DOC });
    },
    verificar(page, opcoes) {
      esperas.push(opcoes.timeout);
      page.emit('console', { text: () => 'Error: 110620. token=segredo' });
      page.emit('pageerror', Error('[Cloudflare Turnstile] Error: 110620.'));
      throw Object.assign(Error('URL privada ' + DOC), { name: 'TimeoutError' });
    },
  });
  assert.deepEqual(esperas, [20000]);
  conferirFalhaNativa(x, { iframe_observado: true, codigo: '600010', tempo_esgotado: true });
});

test('DF distingue erro do widget em pageerror de uma falha sem código', async t => {
  const x = await atendimento(t, { verificar(page) {
    page.emit('pageerror', Error('TurnstileError: [Cloudflare Turnstile] Error: 200500.'));
    throw Object.assign(Error('timeout'), { name: 'TimeoutError' });
  } });
  conferirFalhaNativa(x, { iframe_observado: false, codigo: '200500', tempo_esgotado: true });
});

test('DF ignora outro domínio, página principal, texto livre e números incompatíveis com o widget', async t => {
  const x = await atendimento(t, { verificar(page) {
    page.emit('framenavigated', { parentFrame: () => ({}), url: () => 'https://challenges.cloudflare.com.invalid/' });
    page.emit('framenavigated', { parentFrame: () => null, url: () => 'https://challenges.cloudflare.com/' });
    page.emit('pageerror', Error('Turnstile input error: 123456'));
    for (const s of [DOC, '1234567', '123456-token', '12345', 'cookie=600010']) {
      page.emit('console', { text: () => '[Cloudflare Turnstile] Error: ' + s });
    }
    throw Object.assign(Error('timeout'), { name: 'TimeoutError' });
  } });
  conferirFalhaNativa(x, { iframe_observado: false, tempo_esgotado: true });
});

test('DF registra a verificação nativa sem POST e sem dados da sessão', async t => {
  const x = await atendimento(t, { verificar() { throw Error('cookie=privado ' + DOC); } });
  assert.deepEqual(x.arquivos, []);
  conferirFalhaNativa(x, { iframe_observado: false, tempo_esgotado: false });
});

test('DF só indica queda da página quando ela é observada na própria sessão', async t => {
  const x = await atendimento(t, { verificar(page) {
    page.emit('error', Error('cookie=privado ' + DOC));
    throw Error('Target closed');
  } });
  conferirFalhaNativa(x, { iframe_observado: false, tempo_esgotado: false }, { pagina_interrompida: true });
  assert.deepEqual(x.arquivos, []);
});

test('DF mantém a exceção de infraestrutura da reserva para o servidor e omite o caminho do journal', async t => {
  const base = await mkdtemp(join(tmpdir(), 'df-reserva-'));
  t.after(() => rm(base, { recursive: true, force: true }));
  const eventos = [];
  await assert.rejects(pedirCertidaoDf({ documento: DOC }, {
    base: join(base, DOC + '\0'), comChrome: () => assert.fail('sem navegador'), registrar: e => eventos.push(e),
  }), { code: 'ERR_INVALID_ARG_VALUE' });
  assert.deepEqual(eventos, [{ evento: 'SEFAZ_DF_FALHA', etapa: 'RESERVA', codigo: 'ATENDIMENTO_INTERROMPIDO', posts: 0, relatorios: 0 }]);
});

test('DF descarta o erro transitório do widget quando a verificação nativa conclui', async t => {
  const x = await atendimento(t, {
    verificar(page) { page.emit('console', { text: () => '[Cloudflare Turnstile] Error: 600010.' }); },
    emitir: recusar(403), resposta: { body: 'Acesso negado' },
  });
  assert.deepEqual(x.eventos, [{ evento: 'SEFAZ_DF_FALHA', etapa: 'EMISSAO', codigo: 'ORIGEM_DF_RECUSOU_PEDIDO',
    posts: 1, relatorios: 0, http: 403, trecho: 'Acesso negado' }]);
});

test('DF separa o diagnóstico HTTP da resposta ao cliente e da falha de entrada', async t => {
  const body = JSON.stringify({ mensagem: 'Serviço temporariamente indisponível.', nome: 'Maria Silva',
    documento: DOC, cookie: 'sid=privado', token: 'segredo', detalheInterno: 'texto livre' });
  const x = await atendimento(t, { emitir: recusar(503),
    resposta: { body: Buffer.from(body).toString('base64'), base64Encoded: true } });
  assert.deepEqual(x.arquivos, ['post-iniciado.json']);
  assert.deepEqual(x.r, { estado: 'FALHA', codigo: 'ORIGEM_DF_RECUSOU_PEDIDO', posts: 1, relatorios: 0, recuperavel: false });
  assert.deepEqual(x.eventos, [{ evento: 'SEFAZ_DF_FALHA', etapa: 'EMISSAO', codigo: x.r.codigo,
    posts: 1, relatorios: 0, http: 503, trecho: 'Serviço temporariamente indisponível' }]);
  const y = await atendimento(t, { falha: Error('COOKIE_' + DOC) });
  assert.deepEqual(y.r, nadaEnviado);
  assert.deepEqual(y.eventos, [{ evento: 'SEFAZ_DF_FALHA', etapa: 'ENTRADA',
    codigo: 'ATO_DF_NAO_CONFERIDO_SEM_REPETICAO', posts: 0, relatorios: 0 }]);
});

test('DF libera a reserva no tempo limite da entrada e não expõe a URL', async t => {
  const x = await atendimento(t, { falha: Object.assign(Error('https://privado.invalid/' + DOC), { name: 'TimeoutError' }) });
  assert.deepEqual(x.r, nadaEnviado);
  assert.deepEqual(x.eventos, [{ evento: 'SEFAZ_DF_FALHA', etapa: 'ENTRADA', codigo: 'TEMPO_LIMITE_DF', posts: 0, relatorios: 0 }]);
});

test('DF identifica a falha de contrato no journal e preserva o código genérico na resposta', async t => {
  const x = await atendimento(t, { emitir: pausa => pausa({ requestId: 'r', request: { url: relatorio('44230464000160'), method: 'GET' } }) });
  assert.equal(x.r.codigo, 'ATO_DF_NAO_CONFERIDO_SEM_REPETICAO');
  assert.deepEqual(x.eventos, [{ evento: 'SEFAZ_DF_FALHA', etapa: 'RELATORIO', codigo: 'RELATORIO_DF_DIVERGENTE', posts: 1, relatorios: 0 }]);
});

async function entregarPdf(pausa) {
  const e = { requestId: 'r', request: { url: relatorio(DOC), method: 'GET' } };
  await pausa(e);await pausa({ ...e, responseStatusCode: 200 });
}

test('DF não registra falha na entrega com um POST e um relatório', async t => {
  const x = await atendimento(t, { emitir: entregarPdf });
  assert.equal(x.r.estado, 'SUCESSO');
  assert.deepEqual(x.eventos, []);
  assert.deepEqual(x.arquivos.sort(), ['documento-original.pdf', 'post-iniciado.json', 'resultado.json']);
});

test('DF preserva o original já capturado se a aba fechar antes do comando de encerramento', async t => {
  const x = await atendimento(t, { emitir: entregarPdf, aoFechar() { throw Error('Target closed'); } });
  assert.equal(x.r.estado, 'SUCESSO');
  assert.deepEqual(x.arquivos.sort(), ['documento-original.pdf', 'post-iniciado.json', 'resultado.json']);
});

test('DF impede POST tardio durante o fechamento antes de confirmar zero envios', async t => {
  const x = await atendimento(t, {
    verificar() { throw Error('tempo limite'); },
    aoFechar: pausa => pausa(post),
  });
  assert.ok(x.comandos.some(([m, id]) => m === 'Fetch.failRequest' && id === 'p'));
  assert.ok(!x.comandos.some(([m, id]) => m === 'Fetch.continueRequest' && id === 'p'));
  assert.deepEqual(x.r, nadaEnviado);
  assert.deepEqual(x.pastas, []);
});

test('DF não libera um POST ainda pausado se a guarda falhar durante a gravação do marcador', async t => {
  let liberar;
  const gravacao = new Promise(resolve => { liberar = resolve; });
  const f = await fixture(t, () => gravacao);
  const primeiro = f.evento(post);
  await f.evento({ ...post, requestId: 'repetido' });
  liberar();
  await primeiro;
  assert.equal((await f.guarda.esperar()).posts, 1);
  assert.equal(f.marcadores(), 1);
  assert.ok(f.comandos.some(([m, d]) => m === 'Fetch.failRequest' && d.requestId === 'p'));
  assert.ok(!f.comandos.some(([m]) => m === 'Fetch.continueRequest'));
});

test('rota DF aceita o mesmo pedido após falha sem POST e bloqueia outro envio após HTTP 403', async t => {
  const base = await mkdtemp(join(tmpdir(), 'df-pedidos-'));
  t.after(() => rm(base, { recursive: true, force: true }));
  const p = { documento: DOC, pedido_id: '886313e1-3b8a-5372-9b90-0c9aee199e5d' };
  const token = 'token-interno-teste', tentativas = [];
  const servidor = criarServidorEstadual({
    token, ufs: ['DF'], registrar: criarRegistroPedidos(base),
    df: async pedido => {
      const x = await atendimento(t, tentativas.length === 0
        ? { pedido, verificar() { throw Error('tempo limite'); } }
        : { pedido, emitir: recusar(403), resposta: { body: 'Acesso negado' } });
      tentativas.push(x);
      return x.r;
    },
  });
  await new Promise(resolve => servidor.listen(0, '127.0.0.1', resolve));
  t.after(async () => {
    servidor.closeAllConnections();
    await new Promise(resolve => servidor.close(resolve));
  });
  const pedir = async () => (await fetch('http://127.0.0.1:' + servidor.address().port + '/sefaz-df/certidao', {
    method: 'POST', headers: { Authorization: 'Bearer ' + token }, body: JSON.stringify(p),
  })).json();
  assert.deepEqual(await pedir(), nadaEnviado);
  assert.deepEqual(await readdir(base), []);
  assert.deepEqual(tentativas[0].pastas, []);
  const depois = await pedir();
  assert.equal(depois.codigo, 'ORIGEM_DF_RECUSOU_PEDIDO');
  assert.equal(depois.posts, 1);
  const [arquivo] = await readdir(base);
  const registro = JSON.parse(await readFile(join(base, arquivo), 'utf8'));
  assert.equal(registro.estado, 'CONFERIR_RESULTADO');
  assert.equal(registro.codigo, depois.codigo);
  assert.ok(!('trecho' in registro || 'http' in registro));
  assert.equal((await pedir()).codigo, 'PEDIDO_JA_RECEBIDO_CONFERIR_RESULTADO');
  assert.deepEqual(tentativas.map(x => x.eventos[0].posts), [0, 1]);
  assert.deepEqual(tentativas[1].arquivos, ['post-iniciado.json']);
});

test('DF preserva a reserva se não for possível confirmar o encerramento da página', async t => {
  const x = await atendimento(t, {
    verificar() { throw Error('tempo limite'); },
    aoFechar() { throw Error('segredo ' + DOC); },
  });
  assert.equal(x.r.recuperavel, false);
  assert.notEqual(x.r.codigo, nadaEnviado.codigo);
  assert.equal(x.pastas.length, 1);
  assert.equal(x.eventos[0].codigo, 'ENCERRAMENTO_DF_INDETERMINADO');
});

test('DF mantém o POST e a recusa HTTP mesmo com falha no fechamento da página', async t => {
  const x = await atendimento(t, { emitir: recusar(429), resposta: { body: 'Too many requests' },
    aoFechar() { throw Error('segredo ' + DOC); } });
  assert.equal(x.r.recuperavel, false);
  assert.equal(x.r.codigo, 'ORIGEM_DF_RECUSOU_PEDIDO');
  assert.deepEqual(x.arquivos, ['post-iniciado.json']);
  assert.deepEqual(x.eventos, [{ evento: 'SEFAZ_DF_FALHA', etapa: 'EMISSAO', codigo: 'ORIGEM_DF_RECUSOU_PEDIDO',
    posts: 1, relatorios: 0, http: 429, trecho: 'Too many requests' }]);
});

test('DF aguarda a leitura assíncrona da recusa antes de fechar e registrar o diagnóstico', async t => {
  const x = await atendimento(t, {
    emitir(pausa) { void recusar(422)(pausa); },
    resposta: async () => {
      await new Promise(resolve => setImmediate(resolve));
      return { body: '{"message":"Não foi possível verificar a solicitação"}' };
    },
  });
  assert.equal(x.r.codigo, 'ORIGEM_DF_RECUSOU_PEDIDO');
  assert.equal(x.eventos[0].trecho, 'Não foi possível verificar a solicitação');
  assert.deepEqual(x.comandos.slice(-3), [['Fetch.getResponseBody', 'p'], ['Fetch.continueRequest', 'p'], ['fechar']]);
});

test('DF não remove evidência inesperada nem autoriza retry se a pasta não puder ser liberada', async t => {
  const base = await mkdtemp(join(tmpdir(), 'df-preservar-'));
  t.after(() => rm(base, { recursive: true, force: true }));
  const eventos = [];
  const r = await pedirCertidaoDf({ documento: DOC }, { base, registrar: e => eventos.push(e),
    comChrome: async () => {
      const [pasta] = await readdir(base);
      await writeFile(join(base, pasta, 'post-iniciado.json'), '{}');
      throw Error('falha');
    },
  });
  assert.equal(r.recuperavel, false);
  assert.notEqual(r.codigo, nadaEnviado.codigo);
  assert.equal(eventos[0].codigo, 'RESERVA_DF_NAO_LIBERADA');
  assert.deepEqual(await readdir(join(base, (await readdir(base))[0])), ['post-iniciado.json']);
});

test('DF mantém status e recusa sem vazamento em JSON, texto, HTML e corpo indisponível', async t => {
  for (const [resposta, esperado] of [
    [{ body: JSON.stringify({ errors: [{ message: 'Verificação inválida para João Silva ' + DOC }],
      nome: 'José', token: 'ABCprivado', cookie: 'sid=123' }) }, 'Verificação inválida'],
    [{ body: 'Acesso negado.\r\nEmpresa Secreta LTDA 63.112.970/0001-07. Cookie: sid=privado; Bearer segredo' }, 'Acesso negado'],
    [{ body: '<html><head><script>segredo</script></head><h1>Bad Gateway</h1><p>Maria Silva</p></html>' }, 'Bad Gateway'],
    [{ body: '{"mensagem":"Erro interno do servidor para CONFIANÇA LTDA"}' }, 'Erro interno do servidor'],
    [{ body: '{"mensagem":"Falha na validação do captcha. Pessoa privada."}' }, 'Falha na validação do captcha'],
    [{ body: '{"mensagem":"Token inválido ou expirado. segredo"}' }, 'inválido ou expirado'],
    [{ body: '{"mensagem":"Serviço indisponível"' }, null],
    [{ body: 'Serviço indisponível ' + 'a'.repeat(65536) }, null],
    [{ body: JSON.stringify({ nome: 'Acesso negado', cookie: 'segredo', mensagem: 'José Maria de Souza' }) }, null],
    [{ body: '%PDF-confidencial' }, null],
    [{ body: '' }, null],
    [Error('cookie secreto ' + DOC), null],
  ]) {
    const x = await atendimento(t, { emitir: recusar(400), resposta });
    assert.equal(x.eventos.length, 1);
    assert.deepEqual(x.eventos[0], { evento: 'SEFAZ_DF_FALHA', etapa: 'EMISSAO', codigo: 'ORIGEM_DF_RECUSOU_PEDIDO',
      posts: 1, relatorios: 0, http: 400, trecho: esperado });
    assert.equal(x.r.codigo, 'ORIGEM_DF_RECUSOU_PEDIDO');
    assert.equal(x.r.recuperavel, false);
    assert.equal(x.r.posts, 1);
    assert.ok(!('http' in x.r || 'trecho' in x.r));
    assert.deepEqual(x.arquivos, ['post-iniciado.json']);
  }
});
