import assert from 'node:assert/strict';
import { randomUUID } from 'node:crypto';
import { EventEmitter } from 'node:events';
import { mkdtemp, readFile, readdir, rm, writeFile } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import test from 'node:test';
import { runInNewContext } from 'node:vm';
import { criarAtendimentoMt } from '../src/sefaz-mt/certidao.mjs';
import { ENTRADA_MT, SERVLET_MT } from '../src/sefaz-mt/rede.mjs';
import { criarServidorEstadual } from '../src/sefaz-estaduais/servidor.mjs';

const pastaFixture = new URL('../../../tests/Fixtures/SefazMt/', import.meta.url);
const pdf = await readFile(new URL('negativa.pdf', pastaFixture));
const texto = await readFile(new URL('negativa-real.txt', pastaFixture), 'utf8');
const htmlVigente = await readFile(new URL('dedup-certidao-vigente.html', pastaFixture), 'utf8');
const acaoNova = htmlVigente.match(/<a [^>]*onclick="(clickEmitirNova\(\))"/)[1];
const scriptNova = htmlVigente.match(/function clickEmitirNova\(\)\s*\{[^}]+\}/)[0];
const seletorNova = 'form#form a[onclick="' + acaoNova + '"]';
const pedido = () => ({ documento: '63112970000107', responsavel_id: '25', pedido_id: randomUUID() });

async function ambiente(t, opcoes = {}) {
  const base = await mkdtemp(join(tmpdir(), 'sefaz-mt-teste-'));
  t.after(() => rm(base, { recursive: true, force: true }));
  const logs = [];
  const deps = { base, emitir: true, timeoutMs: 700, lerTexto: async () => texto,
    registrar: linha => logs.push(linha), ...opcoes };
  return { base, logs, deps, atendimento: criarAtendimentoMt(deps) };
}

function navegador({ primeiraTela = { formulario: true }, telaNoEnvio, respostaPdf = pdf, repetir = false, captchaNoClique = false,
  documento = '63112970000107', captchaNoPost = '', travar, antesDoPost,
  trocaMascaraPendente = false, valorLido, vigente = false, terceiraTentativa = false,
  telaAposNova, documentoVigente = documento, antesDaNova } = {}) {
  const cdp = new EventEmitter();
  const pagina = new EventEmitter();
  const comandos = [];
  const postar = { requestId: 'emissao-1', resourceType: 'Document', frameId: 'principal',
    request: { method: 'POST', url: SERVLET_MT, postData: new URLSearchParams({
      origem: '76', tipoDocumento: 'CNPJ', tipoDoctSele: '2', numeroDocumento: documento, numrDoctFinal: documento,
      'cf-turnstile-response': captchaNoPost,
    }).toString() } };
  let tipos = 0;
  let cliques = 0;
  let tela = primeiraTela;
  const eventos = [];
  const radio = { checked: false };
  const campo = {
    value: '', maxLength: trocaMascaraPendente ? 14 : 18,
    dispatchEvent(evento) { eventos.push(evento.type); },
  };
  let mascara = trocaMascaraPendente ? '000.000.000-00' : 'AA.AAA.AAA/AAAA-00';
  const jquery = () => ({
    data: chave => chave === 'mask' ? { mask: mascara } : undefined,
    masked: doc => doc.replace(/^(..)(...)(...)(....)(..)$/, '$1.$2.$3/$4-$5'),
  });
  const executarNoDom = (fn, ...args) => runInNewContext('(' + fn + ')(...args)', {
    args, Event, window: { jQuery: jquery },
    document: { querySelector: seletor => seletor.includes('tipoDocumento') ? radio : campo },
  });
  cdp.send = async (metodo, params) => {
    comandos.push({ metodo, params });
    if (metodo === 'Page.getFrameTree') return { frameTree: { frame: { id: 'principal' } } };
    if (metodo === 'Fetch.getResponseBody') return { body: respostaPdf.toString('base64'), base64Encoded: true };
    if (metodo === 'Fetch.continueRequest' && params.requestId === 'emissao-1') await antesDoPost?.();
    if (metodo === 'Fetch.continueRequest' && params.requestId === 'emissao-nova') await antesDaNova?.();
  };
  const interceptar = async evento => {
    for (const escutar of cdp.listeners('Fetch.requestPaused')) await escutar(evento);
  };
  const responderPdf = pedido => interceptar({ ...pedido, requestId: 'resposta-pdf', responseStatusCode: 200,
    responseHeaders: [{ name: 'Content-Type', value: 'application/pdf' }] });
  const navegarPara = novaTela => {
    tela = novaTela;
    pagina.emit('domcontentloaded');
  };
  const page = {
    target: () => ({ createCDPSession: async () => cdp }),
    on: (nome, ouvir) => pagina.on(nome, ouvir),
    async goto(url) {
      assert.equal(url, ENTRADA_MT);
      assert.ok(comandos.some(c => c.metodo === 'Fetch.enable'
        && c.params.patterns.some(p => p.requestStage === 'Response' && p.urlPattern.startsWith(SERVLET_MT))));
      await travar?.();
    },
    async evaluate() { return tela; },
    async click(seletor) {
      if (seletor.includes('tipoDocumento')) {
        tipos++;
        radio.checked = true;
        if (telaNoEnvio) tela = telaNoEnvio;
        return;
      }
      cliques++;
      if (seletor === seletorNova) {
        const origem = { value: '76' };
        let enviada;
        const form = { submit() { enviada = origem.value; } };
        runInNewContext(scriptNova + '\n' + acaoNova, {
          document: { getElementById: id => id === 'origem' ? origem : form },
        });

        const campos = new URLSearchParams();
        for (const [, nome, valor] of htmlVigente.matchAll(/<input type="hidden" id="[^"]+" name="([^"]+)"(?: value="([^"]*)")?\s*\/?>/g)) {
          campos.append(nome, valor ?? '');
        }
        campos.set('origem', enviada);
        campos.set('numrDoctFinal', documentoVigente);
        const nova = { ...postar, requestId: 'emissao-nova', request: { ...postar.request, postData: campos.toString() } };
        await interceptar(nova);
        if (terceiraTentativa) await interceptar({ ...nova, requestId: 'emissao-3' });
        if (telaAposNova) navegarPara(telaAposNova);
        else await responderPdf(nova);
        return;
      }
      if (captchaNoClique) {
        await interceptar({ ...postar, requestId: 'captcha', resourceType: 'XHR',
          request: { method: 'POST', url: new URL('/auth/captcha/validate', SERVLET_MT).href } });
      }
      await interceptar(postar);
      if (repetir) {
        await interceptar({ ...postar, requestId: 'emissao-2' });
      } else if (vigente) {
        navegarPara({ vigente: true, emitirNova: true });
      } else {
        await responderPdf(postar);
      }
    },
    async type(_seletor, doc) { campo.value = trocaMascaraPendente ? doc.slice(0, 11) : doc; },
    async waitForFunction(fn, _opcoes, ...args) {
      if (trocaMascaraPendente) {
        assert.equal(executarNoDom(fn, ...args), false);
        mascara = 'AA.AAA.AAA/AAAA-00';
        campo.maxLength = 18;
      }
      assert.equal(executarNoDom(fn, ...args), true);
    },
    async $eval(_seletor, fn, ...args) {
      return executarNoDom(fn, args.length ? campo : { value: valorLido ?? campo.value }, ...args);
    },
    async close() {},
  };
  return { comandos, eventos, valor: () => campo.value, cliques: () => cliques, tipos: () => tipos, comChrome: async (_rotulo, executar) => executar(page) };
}

test('MT captura os bytes originais via CDP e recupera o pedido sem Chrome após reinício', async t => {
  const p = pedido();
  const n = navegador({ antesDoPost: async () => {
    const [dir] = await readdir(a.base);
    assert.ok((await readdir(join(a.base, dir))).includes('envio.json'));
  } });
  const a = await ambiente(t, { comChrome: n.comChrome });
  const r = await a.atendimento.consultar(p);
  assert.equal(r.estado, 'SUCESSO');
  assert.equal(r.posts, 1);
  assert.equal(r.certidao_numero, '0065617687');
  assert.equal(r.documento_origem, p.documento);
  assert.deepEqual(Buffer.from(r.pdf_base64, 'base64'), pdf);
  assert.equal(n.cliques(), 1);
  assert.ok(n.comandos.some(c => c.metodo === 'Fetch.getResponseBody' && c.params.requestId === 'resposta-pdf'));
  const reiniciado = criarAtendimentoMt({ ...a.deps, comChrome: () => assert.fail('Replay abriu Chrome') });
  assert.deepEqual(await reiniciado.consultar(p), r);
  assert.deepEqual(await reiniciado.recuperar(p), r);
  assert.equal((await reiniciado.recuperar({ ...p, responsavel_id: '26' })).codigo, 'MT_INTENCAO_CONFLITANTE');
  assert.equal((await reiniciado.consultar({ ...p, documento: '44230464000160' })).codigo, 'MT_INTENCAO_CONFLITANTE');
  const [dir] = await readdir(a.base);
  await writeFile(join(a.base, dir, 'original.pdf'), '%PDF-trocado');
  assert.equal((await reiniciado.recuperar(p)).codigo, 'MT_RESULTADO_DIVERGENTE');
});

for (const [nome, opcoes, codigo, etapa] of [
  ['bloqueio', { primeiraTela: { codigo: 'MT_SEFAZ_SEGURA' } }, 'MT_SEFAZ_SEGURA', 'ENTRADA'],
  ['formulário ausente', { primeiraTela: {} }, 'MT_FORMULARIO_AUSENTE', 'ENTRADA'],
  ['CAPTCHA antes do envio', { telaNoEnvio: { codigo: 'MT_CAPTCHA_PRESENTE' } }, 'MT_CAPTCHA_PRESENTE', 'FORMULARIO'],
]) {
  test('MT encerra diante de ' + nome + ' e grava a falha para replay', async t => {
    const p = pedido();
    const n = navegador(opcoes);
    const a = await ambiente(t, { comChrome: n.comChrome });
    const r = await a.atendimento.consultar(p);
    assert.equal(r.codigo, codigo);
    assert.equal(r.posts, 0);
    assert.equal(n.cliques(), 0);
    assert.deepEqual(a.logs, [{ etapa, codigo }]);
    assert.deepEqual(await a.atendimento.consultar(p), r);
    assert.equal(n.tipos(), etapa === 'ENTRADA' ? 0 : 1);
  });
}

test('MT espera a máscara do CNPJ e preenche os 14 caracteres de uma vez', async t => {
  const p = pedido();
  const n = navegador({ trocaMascaraPendente: true });
  const a = await ambiente(t, { comChrome: n.comChrome });
  const r = await a.atendimento.consultar(p);
  assert.equal(r.estado, 'SUCESSO');
  assert.equal(n.valor().replace(/[^A-Z0-9]/g, ''), p.documento);
  assert.deepEqual(n.eventos, ['input', 'change']);
  assert.equal(n.cliques(), 1);
});

test('MT interrompe se o valor final for diferente e registra somente as contagens', async t => {
  const n = navegador({ valorLido: '44.230.464/0001-60' });
  const a = await ambiente(t, { comChrome: n.comChrome });
  const r = await a.atendimento.consultar(pedido());
  assert.equal(r.codigo, 'MT_DOCUMENTO_DIVERGENTE');
  assert.equal(r.posts, 0);
  assert.equal(n.cliques(), 0);
  assert.deepEqual(a.logs, [{ etapa: 'FORMULARIO', codigo: 'MT_DOCUMENTO_DIVERGENTE',
    caracteres_esperados: 14, caracteres_lidos: 14 }]);
});

test('MT clica em Emitir nova na tela vigente, captura o PDF e recupera os dois envios', async t => {
  const p = pedido();
  let origemGravada;
  const n = navegador({ vigente: true, antesDaNova: async () => {
    const [dir] = await readdir(a.base);
    const estado = JSON.parse(await readFile(join(a.base, dir, 'envio-nova.json'), 'utf8'));
    origemGravada = estado.origem;
  } });
  const a = await ambiente(t, { comChrome: n.comChrome });
  const r = await a.atendimento.consultar(p);

  assert.equal(r.estado, 'SUCESSO');
  assert.equal(r.posts, 2);
  assert.equal(n.cliques(), 2);
  assert.equal(origemGravada, '62');
  assert.deepEqual(Buffer.from(r.pdf_base64, 'base64'), pdf);
  const reiniciado = criarAtendimentoMt({ ...a.deps, comChrome: () => assert.fail('Replay abriu Chrome') });
  assert.deepEqual(await reiniciado.consultar(p), r);
});

test('MT recusa terceiro POST mesmo depois da confirmação de Emitir nova', async t => {
  const n = navegador({ vigente: true, terceiraTentativa: true });
  const a = await ambiente(t, { comChrome: n.comChrome });
  const r = await a.atendimento.consultar(pedido());

  assert.equal(r.codigo, 'MT_ENVIO_REPETIDO_BLOQUEADO');
  assert.equal(r.posts, 2);
  assert.ok(n.comandos.some(c => c.metodo === 'Fetch.failRequest' && c.params.requestId === 'emissao-3'));
});

for (const [nome, opcoes, codigo, posts] of [
  ['a confirmação troca o documento', { documentoVigente: '44230464000160' }, 'MT_PEDIDO_DIVERGENTE', 1],
  ['a origem insiste na tela vigente', { telaAposNova: { vigente: true, emitirNova: true } }, 'MT_CERTIDAO_VIGENTE', 2],
  ['a origem entrega tela desconhecida', { telaAposNova: {} }, 'MT_RESULTADO_INESPERADO', 2],
]) {
  test('MT encerra quando ' + nome, async t => {
    const n = navegador({ vigente: true, ...opcoes });
    const a = await ambiente(t, { comChrome: n.comChrome });
    const r = await a.atendimento.consultar(pedido());

    assert.equal(r.codigo, codigo);
    assert.equal(r.posts, posts);
    assert.equal(n.cliques(), 2);
  });
}

test('MT barra POST divergente e o segundo POST da mesma intenção', async t => {
  for (const [opcoes, codigo, posts, requestId] of [
    [{ documento: '44230464000160' }, 'MT_PEDIDO_DIVERGENTE', 0, 'emissao-1'],
    [{ repetir: true }, 'MT_ENVIO_REPETIDO_BLOQUEADO', 1, 'emissao-2'],
    [{ captchaNoPost: 'valor-ficticio' }, 'MT_CAPTCHA_PRESENTE', 0, 'emissao-1'],
  ]) {
    const n = navegador(opcoes);
    const a = await ambiente(t, { comChrome: n.comChrome });
    const r = await a.atendimento.consultar(pedido());
    assert.equal(r.codigo, codigo);
    assert.equal(r.posts, posts);
    assert.ok(n.comandos.some(c => c.metodo === 'Fetch.failRequest' && c.params.requestId === requestId));
    assert.equal(n.comandos.filter(c => c.metodo === 'Fetch.continueRequest' && c.params.requestId.startsWith('emissao-')).length, posts);
  }
});

test('MT bloqueia CAPTCHA iniciado no clique antes de transmitir o pedido', async t => {
  const n = navegador({ captchaNoClique: true });
  const a = await ambiente(t, { comChrome: n.comChrome });
  const r = await a.atendimento.consultar(pedido());
  assert.equal(r.codigo, 'MT_CAPTCHA_PRESENTE');
  assert.equal(r.etapa, 'ENVIO');
  assert.equal(r.posts, 0);
  for (const id of ['captcha', 'emissao-1']) {
    assert.ok(n.comandos.some(c => c.metodo === 'Fetch.failRequest' && c.params.requestId === id));
  }
});

test('MT recusa casca HTML e PDF cujo texto aponta outro contribuinte', async t => {
  const html = navegador({ respostaPdf: Buffer.from('<html>visualizador</html>') });
  const a = await ambiente(t, { comChrome: html.comChrome });
  assert.equal((await a.atendimento.consultar(pedido())).codigo, 'MT_PDF_INVALIDO');
  const pdfIncorreto = navegador();
  const b = await ambiente(t, { comChrome: pdfIncorreto.comChrome,
    lerTexto: async () => texto.replace('63.112.970/0001-07', '44.230.464/0001-60') });
  assert.equal((await b.atendimento.consultar(pedido())).codigo, 'MT_CERTIDAO_NAO_CONFERIDA');
});

test('MT reserva antes de abrir Chrome e uma chamada concorrente só lê o checkpoint', async t => {
  const p = pedido();
  let abrir, liberar;
  const abriu = new Promise(r => { abrir = r; });
  const liberado = new Promise(r => { liberar = r; });
  const n = navegador({ travar: async () => { abrir(); await liberado; } });
  const a = await ambiente(t, { comChrome: n.comChrome });
  const primeira = a.atendimento.consultar(p);
  await abriu;
  try {
    assert.equal((await a.atendimento.consultar(p)).codigo, 'MT_SEM_RESULTADO_GRAVADO');
  } finally {
    liberar();
  }
  assert.equal((await primeira).estado, 'SUCESSO');
  assert.equal(n.cliques(), 1);
});

test('MT registra emissão pela fila e recuperação fora da fila, sem remover as rotas PI', async t => {
  const chamadas = [];
  const token = 'token-interno-mt-testes';
  const servidor = criarServidorEstadual({ token, ufs: ['MT', 'PI'],
    mt: async () => ({ estado: 'SUCESSO' }), recuperarMt: async () => ({ estado: 'FALHA', codigo: 'MT_SEM_RESULTADO_GRAVADO' }),
    pi: async () => ({ estado: 'SUCESSO' }), fila: async (conta, rotulo, executar) => {
      chamadas.push({ conta, rotulo });
      return executar();
    } });
  await new Promise(resolve => servidor.listen(0, '127.0.0.1', resolve));
  t.after(() => new Promise(resolve => servidor.close(resolve)));
  const base = 'http://127.0.0.1:' + servidor.address().port;
  const headers = { Authorization: 'Bearer ' + token };
  const postar = rota => fetch(base + rota, { method: 'POST', headers }).then(r => r.json());
  assert.equal((await fetch(base + '/estado', { headers }).then(r => r.json())).mt.estado, 'SEM_SESSAO');
  assert.equal((await postar('/sefaz-mt/certidao')).estado, 'SUCESSO');
  assert.equal((await postar('/sefaz-mt/recuperar')).codigo, 'MT_SEM_RESULTADO_GRAVADO');
  assert.equal((await postar('/sefaz-pi/certidao')).estado, 'SUCESSO');
  assert.deepEqual(chamadas.map(c => c.conta), ['sefaz-mt', 'sefaz-pi']);
});
