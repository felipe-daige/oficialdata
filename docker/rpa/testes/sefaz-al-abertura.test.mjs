import test from 'node:test';
import assert from 'node:assert/strict';
import { EventEmitter } from 'node:events';
import { mkdtemp, readFile, rm, readdir } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import { criarAtendimentoAl, criarAutorizacaoAutonomaAl } from '../src/sefaz-al/certidao.mjs';
import { EMISSAO_AL, VALIDACAO_AL, planoAl, conferirPedidoAl, mensagemRecusaAl } from '../src/sefaz-al/medicao.mjs';
import { conferirIntencaoAl, documentoValidoAl } from '../src/sefaz-al/entrega.mjs';
import { diretorioAl, lerResumosAl } from '../src/sefaz-al/arquivos.mjs';
import { criarClassificadorAl } from '../src/sefaz-al/classificador.mjs';
import { resolverCaptchaAl } from '../src/sefaz-al/captcha.mjs';
const pdf = await readFile(new URL('../../../tests/Fixtures/SefazAl/negativa-original.pdf', import.meta.url));
const uuid = 'ef180093-3f79-4042-9e14-c15736816d22';
const token = 'CHAVE_LOCAL_EXCLUSIVA_DO_TESTE';
const CPF = '52998224725', OUTRO_CNPJ = '11222333000181';

test('AL aceita qualquer CPF ou CNPJ com DV e monta o corpo do tipo certo', () => {
  for (const d of ['63112970000107', OUTRO_CNPJ, CPF]) assert.equal(documentoValidoAl(d), true);
  for (const d of ['63112970000108', '52998224726', '11111111111', '00000000000000', '123', 63112970000107]) assert.equal(documentoValidoAl(d), false);
  assert.equal(conferirIntencaoAl({ documento: CPF, pedido_id: uuid, responsavel_id: '7' }).documento, CPF);
  assert.throws(() => conferirIntencaoAl({ documento: '52998224726', pedido_id: uuid, responsavel_id: '7' }));
  const pf = planoAl(CPF);assert.equal(pf.tipo, 'CPF');
  conferirPedidoAl(JSON.stringify({ numeroDocumento: CPF, tipoDocumento: 'CPF' }), pf);
  assert.throws(() => conferirPedidoAl(JSON.stringify({ numeroDocumento: CPF, tipoDocumento: 'CNPJ' }), pf));
  assert.equal(planoAl(OUTRO_CNPJ).tipo, 'CNPJ');
  assert.equal(mensagemRecusaAl(Buffer.from('{"mensagem":"  Contribuinte   com pendências "}')), 'Contribuinte com pendências');
  assert.equal(mensagemRecusaAl(Buffer.from('<html>')), null);
});

// Sessão simulada: `roteiro` diz, por sessão, o que o captcha/validação/emissão fazem.
async function fixture(t, documento, roteiro) {
  const p = { documento, pedido_id: uuid, responsavel_id: '42' };
  const base = await mkdtemp(tmpdir() + '/al-abre-');t.after(() => rm(base, { recursive: true, force: true }));
  const { dir } = diretorioAl(base, p);let sessoes = 0, posts = 0;
  const corpo = JSON.stringify({ numeroDocumento: documento, tipoDocumento: documento.length === 11 ? 'CPF' : 'CNPJ' });
  let atual, guarda;
  const novaPagina = () => {
    const cdp = new EventEmitter();let transmitido = false;
    cdp.send = async (m, d) => {
      if (m === 'Fetch.getResponseBody') {
        if (d.requestId === 'e1') return { body: Buffer.from(atual.emissao === 'recusa' ? '{"mensagem":"Existem pendências para o contribuinte."}' : JSON.stringify({ conteudo: pdf.toString('base64') })).toString('base64'), base64Encoded: true };
        return { body: Buffer.from(JSON.stringify({ success: atual.validacao === undefined })).toString('base64'), base64Encoded: true };
      }
      // continueRequest vale para o pedido e para a resposta: só o primeiro é transmissão.
      if (m === 'Fetch.continueRequest' && d.requestId === 'e1' && !transmitido) { transmitido = true;posts++; }
      return {};
    };cdp.detach = async () => {};
    return { target: () => ({ createCDPSession: async () => cdp }), close: async () => {}, browserContext: () => ({ cookies: async () => [] }), cdp };
  };
  const evento = async (page, requestId, url, postData, status) => {
    page.cdp.emit('Fetch.requestPaused', { requestId, request: { url, method: 'POST', postData }, ...(status ? { responseStatusCode: status } : {}) });await guarda.drenar();
  };
  const opts = { base, token, emitir: true, autorizacao: { ...p, maximo_tarefas: 4 }, classificar: async () => assert.fail('sem classificador real'),
    comChrome: async (_r, f) => { atual = roteiro[sessoes++];return f(novaPagina()); }, preparar: async () => {},
    vigiar: async (...a) => { guarda = await (await import('../src/sefaz-al/medicao.mjs')).vigiarAl(...a);return guarda; },
    resolver: async page => {
      if (atual.captcha !== 'ok') return { estado: 'DESAFIO_RECUSADO', tarefas: atual.tarefas ?? 2, custo_usd: 0.012, custo_parcial_usd: 0.012 };
      await evento(page, 'v1', VALIDACAO_AL, 'TOKEN_LOCAL_NATIVO_COM_VINTE_CARACTERES');
      await evento(page, 'v1', VALIDACAO_AL, 'TOKEN_LOCAL_NATIVO_COM_VINTE_CARACTERES', atual.validacao === 'recusada' ? 403 : 200);
      return { estado: 'TOKEN_NATIVO', tarefas: 1, custo_usd: 0.006, custo_parcial_usd: 0.006 };
    },
    limiteEsperaMs: 50 };
  // O submit simulado precisa da página da sessão corrente: guardada pelo vigia.
  let paginaAtual;const vigiarOriginal = opts.vigiar;
  opts.vigiar = async (page, ...r) => { paginaAtual = page;return vigiarOriginal(page, ...r); };
  opts.submeter = async () => {
    await evento(paginaAtual, 'e1', EMISSAO_AL, corpo);
    await evento(paginaAtual, 'e1', EMISSAO_AL, corpo, atual.emissao === 'recusa' ? 422 : 200);
  };
  return { p, dir, opts, a: () => criarAtendimentoAl(opts), contagens: () => ({ sessoes, posts }) };
}

test('AL captcha que não fecha abre nova sessão; a segunda emite uma vez para um CPF', async t => {
  const f = await fixture(t, CPF, [{ captcha: 'falha' }, { captcha: 'ok' }]);
  const r = await f.a().consultar(f.p);
  assert.equal(r.estado, 'SUCESSO');assert.deepEqual(Buffer.from(r.pdf_base64, 'base64'), pdf);
  assert.deepEqual(f.contagens(), { sessoes: 2, posts: 1 });
  const custo = JSON.parse(await readFile(f.dir + '/classificacao.json', 'utf8'));
  assert.equal(custo.tarefas, 3);assert.equal(custo.sessoes, 2);assert.ok(Math.abs(custo.custo_usd - 0.018) < 1e-9);
  assert.equal((await f.a().consultar(f.p)).emissao_nova, false);assert.equal(f.contagens().sessoes, 2);
});

test('AL validação recusada repete sessão só enquanto há orçamento e nunca transmite o POST emissor', async t => {
  const f = await fixture(t, OUTRO_CNPJ, [{ captcha: 'ok', validacao: 'recusada' }, { captcha: 'ok', validacao: 'recusada' }, { captcha: 'ok', validacao: 'recusada' }, { captcha: 'ok' }]);
  const r = await f.a().consultar(f.p);
  assert.equal(r.codigo, 'AL_VALIDACAO_RECUSADA_SEM_EMISSAO');assert.deepEqual(f.contagens(), { sessoes: 3, posts: 0 });
  assert.equal((await readdir(f.dir)).includes('emissao.json'), false);
  // Replay não abre navegador: pedido já reservado vai à recuperação, que não acha original.
  assert.equal((await f.a().consultar(f.p)).estado, 'FALHA');assert.equal(f.contagens().sessoes, 3);
});

test('AL success:false com HTTP 200 (como medido na origem) emite, como o próprio portal', async t => {
  const f = await fixture(t, OUTRO_CNPJ, [{ captcha: 'ok', validacao: 'success_false' }]);
  assert.equal((await f.a().consultar(f.p)).estado, 'SUCESSO');assert.deepEqual(f.contagens(), { sessoes: 1, posts: 1 });
});

test('AL canvas com enunciado fora do censo depois dos giros não paga', async () => {
  let recargas = 0;
  const driver = { ENUNCIADOS_TRATAVEIS: [{ re: /la[çc]os fechados/i }], estadoToken: async () => ({ estado: 'pendente' }), armarCaixa: async () => {}, quadroDesafio: () => ({}),
    formaDoDesafio: async () => 'canvas', recarregarDesafio: async () => { recargas++;return true; },
    lerRodada: async () => assert.fail('não lê nem paga'), enunciadoDe: async () => 'Arraste o cano para ajudar o coelho a chegar ao outro lado' };
  const r = await resolverCaptchaAl({}, { driver, registrar: async () => {}, classificar: async () => assert.fail('não paga') });
  assert.equal(r.estado, 'ENUNCIADO_NAO_TRATAVEL');assert.equal(r.tarefas, 0);assert.equal(recargas, 8);
});

test('AL mantém o texto recusado apenas no resumo privado, sem vazamento na resposta ou no replay', async t => {
  const f = await fixture(t, CPF, [{}]);
  const texto = 'Arraste o objeto até o destino';
  f.opts.maxSessoes = 1;
  f.opts.resolver = (page, opcoes) => resolverCaptchaAl(page, { ...opcoes, driver: {
    estadoToken: async () => ({ estado: 'pendente' }), armarCaixa: async () => {}, quadroDesafio: () => ({}),
    formaDoDesafio: async () => 'canvas', recarregarDesafio: async () => false, enunciadoDe: async () => texto,
  } });
  const resposta = await f.a().consultar(f.p);
  assert.equal(resposta.codigo, 'AL_CAPTCHA_NAO_CONCLUIDO_SEM_EMISSAO');
  assert.equal(resposta.tarefas, 0);
  assert.equal(resposta.custo_parcial_usd, 0);
  assert.ok(!JSON.stringify(resposta).includes(texto));
  const resumos = await lerResumosAl(f.opts.base, token, { inicio: 0, fim: Infinity });
  assert.equal(resumos.length, 1);
  assert.deepEqual(resumos[0].enunciados_recusados, [{ forma: 'canvas', texto }]);
  assert.ok(!JSON.stringify(resumos).includes(CPF));
  for (const arquivo of await readdir(f.dir)) {
    assert.ok(!(await readFile(f.dir + '/' + arquivo, 'utf8')).includes(texto));
  }
  assert.equal((await f.a().consultar(f.p)).estado, 'FALHA');
  assert.deepEqual(f.contagens(), { sessoes: 1, posts: 0 });
});

test('AL giro que cai na grade para de girar e paga a grade (medido em 09/12: canvas e grade se alternam)', async () => {
  let recargas = 0;const formas = ['canvas', 'canvas', 'grade'];
  const driver = { ENUNCIADOS_TRATAVEIS: [{ re: /la[çc]os fechados/i }], estadoToken: async () => ({ estado: 'pendente' }), armarCaixa: async () => {}, quadroDesafio: () => ({}),
    formaDoDesafio: async () => formas[Math.min(recargas, 2)], recarregarDesafio: async () => { recargas++;return true; },
    enunciadoDe: async () => recargas < 2 ? 'Por favor, arraste a nave espacial até à estrela' : 'Toque nos itens com o mesmo número de rodas que o exemplo',
    lerRodada: async () => ({ forma: 'grade', imagem: 'aW1hZ2Vt', referencia: 'ZXhlbXBsbw==', assinatura: 'g' }), responderDesafio: async () => ({ estado: 'TOKEN' }) };
  const r = await resolverCaptchaAl({}, { driver, limite: 1, registrar: async () => {}, classificar: async p => { assert.equal(p.tipo, 'GridTask');return { resposta: [1, 5], custo_usd: '0.006' }; } });
  assert.equal(r.estado, 'TOKEN_NATIVO');assert.equal(recargas, 2);assert.equal(r.tarefas, 1);
});

test('AL canvas adversário ("número que pertence") também gira', async () => {
  let recargas = 0;
  const driver = { ENUNCIADOS_TRATAVEIS: [{ re: /id[êe]nticos/i }], ENUNCIADO_ADVERSARIO: /n[úu]mero que pertence/i, estadoToken: async () => ({ estado: 'pendente' }),
    armarCaixa: async () => {}, quadroDesafio: () => ({}), formaDoDesafio: async () => 'canvas', recarregarDesafio: async () => { recargas++;return true; },
    enunciadoDe: async () => recargas === 0 ? 'Clique no número que pertence aos idênticos' : 'Clique nos idênticos',
    lerRodada: async () => ({ forma: 'canvas', imagem: 'aW1hZ2Vt', assinatura: 'c' }), responderDesafio: async () => ({ estado: 'TOKEN' }) };
  const r = await resolverCaptchaAl({}, { driver, limite: 1, registrar: async () => {}, classificar: async () => ({ resposta: [{ x: 1, y: 1 }], custo_usd: '0.006' }) });
  assert.equal(r.estado, 'TOKEN_NATIVO');assert.equal(recargas, 1);
});

test('AL orçamento de tarefas esgotado encerra sem nova sessão', async t => {
  const f = await fixture(t, OUTRO_CNPJ, [{ captcha: 'falha', tarefas: 4 }, { captcha: 'ok' }]);
  const r = await f.a().consultar(f.p);
  assert.equal(r.codigo, 'AL_CAPTCHA_NAO_CONCLUIDO_SEM_EMISSAO');assert.equal(r.tarefas, 4);assert.deepEqual(f.contagens(), { sessoes: 1, posts: 0 });
});

test('AL recusa da origem ao POST emissor vira AL_NAO_EMITIU com a mensagem, gravada e sem repetir', async t => {
  const f = await fixture(t, OUTRO_CNPJ, [{ captcha: 'ok', emissao: 'recusa' }, { captcha: 'ok' }]);
  const r = await f.a().consultar(f.p);
  assert.equal(r.codigo, 'AL_NAO_EMITIU');assert.equal(r.origem_respondeu, true);assert.equal(r.http, 422);
  assert.equal(r.mensagem_origem, 'Existem pendências para o contribuinte.');assert.deepEqual(f.contagens(), { sessoes: 1, posts: 1 });
  const replay = await f.a().consultar(f.p);assert.equal(replay.codigo, 'AL_NAO_EMITIU');assert.equal(replay.mensagem_origem, r.mensagem_origem);
  assert.deepEqual(f.contagens(), { sessoes: 1, posts: 1 });
});

test('AL autorização autônoma reserva o pior caso no livro do mês e para no teto', async () => {
  let livro = '';const ler = async () => livro, anexar = async (_f, l) => { livro += l; };
  const agora = () => Date.parse('2026-12-09T15:00:00Z');
  const aut = criarAutorizacaoAutonomaAl({ livro: '/x', tetoUsd: 0.05, agora, ler, anexar });
  const p = { documento: CPF, pedido_id: uuid, responsavel_id: '1' };
  const a1 = await aut(p), a2 = await aut({ ...p, pedido_id: 'ef180093-3f79-4042-9e14-c15736816d23' });
  assert.equal(a1.maximo_tarefas, 4);assert.equal(a1.documento, CPF);assert.ok(a2);
  assert.equal(await aut({ ...p, pedido_id: 'ef180093-3f79-4042-9e14-c15736816d24' }), null);
  assert.equal(livro.trim().split('\n').length, 2);assert.equal(JSON.parse(livro.split('\n')[0]).mes, '2026-12');
  // Mês novo (horário de São Paulo) zera a conta.
  const jan = criarAutorizacaoAutonomaAl({ livro: '/x', tetoUsd: 0.05, agora: () => Date.parse('2027-01-01T03:30:00Z'), ler, anexar });
  assert.ok(await jan({ ...p, pedido_id: 'ef180093-3f79-4042-9e14-c15736816d25' }));
});

test('AL teto mensal atingido recusa antes de reservar o pedido ou abrir navegador', async t => {
  const f = await fixture(t, OUTRO_CNPJ, [{ captcha: 'ok' }]);
  const r = await criarAtendimentoAl({ ...f.opts, autorizacao: async () => null }).consultar(f.p);
  assert.equal(r.codigo, 'AL_TETO_MENSAL_CAPTCHA_SEM_EMISSAO');assert.equal(f.contagens().sessoes, 0);
  await assert.rejects(readFile(f.dir + '/reserva.json'));
});

test('AL classificador tolera consulta ilegível no meio da espera sem criar outra tarefa', async () => {
  const rotas = [];let consultas = 0;
  const classificar = criarClassificadorAl({ chave: token, dormir: async () => {}, fetchImpl: async u => {
    rotas.push(u.split('/').pop());
    if (u.endsWith('/createTask')) return { ok: true, json: async () => ({ taskId: 9 }) };
    if (++consultas === 1) return { ok: true, json: async () => { throw SyntaxError('HTML'); } };
    if (consultas === 2) return { ok: false, json: async () => ({}) };
    return { ok: true, json: async () => ({ status: 'ready', cost: '0.006', solution: { coordinates: [{ x: 1, y: 2 }] } }) };
  } });
  const r = await classificar({ tipo: 'CoordinatesTask', imagem: 'aW1hZ2Vt', instrucao: 'Clique nos laços fechados' });
  assert.deepEqual(r.resposta, [{ x: 1, y: 2 }]);assert.equal(rotas.filter(x => x === 'createTask').length, 1);assert.equal(consultas, 3);
});

test('AL gira de graça antes de pagar e, após resposta recusada, recarrega e segue no orçamento', async () => {
  const ordem = [];let rodada = 0;
  const driver = { estadoToken: async () => ({ estado: 'pendente' }), armarCaixa: async () => {}, quadroDesafio: () => ({}),
    ENUNCIADOS_TRATAVEIS: [{ re: /laços fechados/i }],
    formaDoDesafio: async () => 'canvas', recarregarDesafio: async () => { ordem.push('recarga');return true; },
    lerRodada: async () => ({ forma: 'canvas', imagem: 'aW1hZ2Vt', assinatura: 'a' + rodada }), enunciadoDe: async () => 'Clique nos laços fechados',
    responderDesafio: async () => ({ estado: ++rodada === 1 ? 'RECUSADO' : 'TOKEN' }) };
  const r = await resolverCaptchaAl({}, { driver, limite: 4, registrar: async () => {},
    classificar: async () => { ordem.push('paga');return { resposta: [{ x: 1, y: 1 }], custo_usd: '0.006' }; } });
  assert.equal(r.estado, 'TOKEN_NATIVO');assert.equal(r.tarefas, 2);
  assert.deepEqual(ordem, ['paga', 'recarga', 'paga']);
  await assert.rejects(resolverCaptchaAl({}, { driver, limite: 5, registrar: async () => {}, classificar: async () => ({}) }));
});

test('AL grade lida como animada na troca de rodada é relida; canvas animado segue recusado', async () => {
  let leituras = 0, giros = 0;
  const driver = { estadoToken: async () => ({ estado: 'pendente' }), armarCaixa: async () => {}, quadroDesafio: () => ({}),
    formaDoDesafio: async () => 'grade', recarregarDesafio: async () => { giros++;return true; },
    lerRodada: async () => ({ forma: 'grade', imagem: 'aW1hZ2Vt', referencia: 'ZXhlbXBsbw==', assinatura: 'g', animado: ++leituras === 1 }),
    enunciadoDe: async () => 'Toque nos itens com o mesmo número de rodas que o exemplo', responderDesafio: async () => ({ estado: 'TOKEN' }) };
  const r = await resolverCaptchaAl({}, { driver, limite: 1, registrar: async () => {}, classificar: async p => { assert.equal(p.tipo, 'GridTask');return { resposta: [2, 4, 9], custo_usd: '0.006' }; } });
  assert.equal(r.estado, 'TOKEN_NATIVO');assert.equal(giros, 0);assert.ok(leituras >= 3);
});

test('AL grade com mesmos endereços no DOM responde mesmo se a foto mudou; endereços novos não recebem clique', async () => {
  for (const [urls2, esperado] of [['mesmos', 'TOKEN_NATIVO'], ['novos', 'IMAGEM_MUDOU_SEM_RESPOSTA']]) {
    let leitura = 0, dom = 0, cliques = 0;
    const frame = { evaluate: async () => (++dom === 1 || urls2 === 'mesmos' ? 'url(https://imgs.hcaptcha.com/a)|x9' : 'url(https://imgs.hcaptcha.com/b)|x9') };
    const driver = { estadoToken: async () => ({ estado: 'pendente' }), armarCaixa: async () => {}, quadroDesafio: () => frame, formaDoDesafio: async () => 'grade',
      lerRodada: async () => ({ forma: 'grade', imagem: 'aW1hZ2Vt' + ++leitura, assinatura: 'foto' + leitura }), enunciadoDe: async () => 'Selecione o item relacionado com desporto e jogos',
      responderDesafio: async () => { cliques++;return { estado: 'TOKEN' }; } };
    const r = await resolverCaptchaAl({}, { driver, limite: 1, registrar: async () => {}, classificar: async () => ({ resposta: [1], custo_usd: '0.006' }) });
    assert.equal(r.estado, esperado);assert.equal(cliques, esperado === 'TOKEN_NATIVO' ? 1 : 0);
  }
});
