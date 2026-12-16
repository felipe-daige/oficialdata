import test from 'node:test';
import assert from 'node:assert/strict';
import { EventEmitter } from 'node:events';
import { mkdtemp, rm, readFile, writeFile } from 'node:fs/promises';
import { join } from 'node:path';
import { createHash } from 'node:crypto';
import { ServicoSp, processoSpConfere } from '../src/sefaz-sp/servico.mjs';
import { capturarSp, conferirDownload, planoSp, CNPJ, ORIGEM, RAIZ, RESULTADO_CPEN } from '../src/sefaz-sp/ato.mjs';
import { pedidoPermitidoNaSonda, protegerSondaSp } from '../src/sefaz-sp/sonda.mjs';
import { comExclusaoSp } from '../src/sefaz-sp/exclusao.mjs';

const paginaSonda = dados => ({ setRequestInterception: async () => {}, on: () => {}, ...dados });

async function fixture(t, capturar) {
  const dir = await mkdtemp('/tmp/sp-servico-');let conexoes = 0, fechadas = 0;
  const browser = { connected: true, newPage: async () => ({ close: async () => { fechadas++; } }), disconnect: async () => {} };
  const opts = { perfil: () => dir, saida: () => join(dir, 'atos'), endpoint: () => 'http://127.0.0.1:9346', horario: () => true, relogar: null,
    verificarPerfil: async () => true,
    exclusao: fn => comExclusaoSp(fn, { arquivo: join(dir, 'operacao.lock') }),
    conectar: async () => { conexoes++;return browser; }, capturar };
  const s = new ServicoSp(opts);
  t.after(async () => { await s.soltar();await rm(dir, { recursive: true, force: true }); });
  return { s, opts, dir, conexoes: () => conexoes, fechadas: () => fechadas };
}

test('não conecta sem configuração local nem emite para alvo não homologado', async () => {
  const s = new ServicoSp({ conectar: () => assert.fail('Sem conexão'), capturar: () => assert.fail('Sem ato'),
    horario: () => true, relogar: null });
  assert.equal((await s.preparar()).estado, 'RPA_NAO_CONFIGURADO');
  assert.equal((await s.consultar({ documento: CNPJ })).codigo, 'AGUARDANDO_HUMANO');
  assert.equal((await s.consultar({ documento: '19131243000198' })).codigo, 'ALVO_NAO_HOMOLOGADO');
  assert.equal(planoSp('19131243000197').documento_base, '19131243');
  for (const invalido of ['11111111111111', '63112970000108', '1234567890123', '12345678900', '11111111111']) assert.throws(() => planoSp(invalido));
  // CPF desde 08/12/2026: os 11 dígitos vão ao campo #cpf.
  assert.deepEqual((({ tipo, documento_base, campo }) => ({ tipo, documento_base, campo }))(planoSp('529.982.247-25')),
    { tipo: 'CPF', documento_base: '52998224725', campo: '#cpf' });
  assert.equal(planoSp(CNPJ).campo, '#cnpjBase');
  assert.throws(() => planoSp('AA112970000107'));
  assert.equal(planoSp('44.230.464/0001-60').documento_base, '44230464');
});

test('recusa CDP externo ou com credenciais antes de conectar', async () => {
  for (const url of ['http://externo.test:9346', 'http://usuario:segredo@127.0.0.1:9346', 'http://127.0.0.1:9346/?token=segredo']) {
    const s = new ServicoSp({ endpoint: () => url, perfil: () => '/tmp', conectar: () => assert.fail('Não conectar') });
    assert.equal((await s.preparar()).estado, 'RPA_NAO_CONFIGURADO');
  }
});

test('porta local precisa pertencer ao processo do perfil exclusivo, não a outro Chrome', () => {
  const args = ['/usr/bin/google-chrome', '--user-data-dir=/estado/sp/perfil', '--remote-debugging-port=9346'];
  assert(processoSpConfere(args, '/estado/sp/perfil', '9346'));
  assert(!processoSpConfere(args, '/estado/pe/perfil', '9346'));
  assert(!processoSpConfere(args, '/estado/sp/perfil', '9347'));
  assert(!processoSpConfere([...args, '--type=renderer'], '/estado/sp/perfil', '9346'));
  assert(!processoSpConfere([...args, '--remote-debugging-address=0.0.0.0'], '/estado/sp/perfil', '9346'));
});

test('pareia link próprio com base/data e nunca devolve identificador PGE', () => {
  const u = new URL(`${ORIGEM}${RAIZ}/EmitirECND/BaixarCertidao`);
  for (const [k, v] of Object.entries({ numeroDocumento: '63112970', tipoCertidao: 'Negativa',
    dataEmissao: '02/11/2026 01:24:10', idConsultaPGE: 'NAO_EXPORTAR' })) u.searchParams.set(k, v);
  assert.deepEqual(conferirDownload(u.href, '63112970'), {
    documento_base_origem: '63112970', data_emissao_origem: '02/11/2026 01:24:10' });
  assert(!JSON.stringify(conferirDownload(u.href, '63112970')).includes('NAO_EXPORTAR'));
  for (const [k, v] of [['numeroDocumento', '19131243'], ['tipoCertidao', 'Positiva'], ['dataEmissao', ''], ['idConsultaPGE', '']]) {
    const outro = new URL(u);outro.searchParams.set(k, v);assert.throws(() => conferirDownload(outro.href, '63112970'));
  }
  assert.throws(() => conferirDownload(u.href.replace(ORIGEM, 'https://outro.test'), '63112970'));
});

test('preparação serializa conexão e bloqueia outro atendente no mesmo perfil', async t => {
  const f = await fixture(t, () => assert.fail('Preparar não emite'));
  await Promise.all([f.s.preparar(), f.s.preparar()]);await f.s.preparando;
  assert.equal(f.conexoes(), 1);
  const outro = new ServicoSp(f.opts);await outro.preparar();await outro.preparando;
  assert.equal(outro.estado().estado, 'AGUARDANDO_HUMANO');assert.equal(f.conexoes(), 1);
});

test('sucesso persiste original/contexto e fecha apenas a aba própria', async t => {
  const bytes = Buffer.from('%PDF-1.4\noriginal\n%%EOF');let atos = 0;
  const f = await fixture(t, async (_p, documento, opts) => {
    atos++;assert.equal(documento, CNPJ);await opts.marcarInicio({ documento });
    return { bytes, sha256: createHash('sha256').update(bytes).digest('hex'),
      documento_base_origem: '63112970', data_emissao_origem: '02/11/2026 01:24:10' };
  });
  await f.s.preparar();await f.s.preparando;
  const r = await f.s.consultar({ documento: CNPJ });assert.equal(r.estado, 'SUCESSO');
  assert.deepEqual(Buffer.from(r.pdf_base64, 'base64'), bytes);assert.equal(r.documento_base_origem, '63112970');
  assert.equal(f.fechadas(), 1);assert.equal(atos, 1);assert.equal(f.conexoes(), 1);
  await assert.rejects(readFile(join(f.dir, 'atos', 'a-conferir', 'cnpj-63112970.json')), { code: 'ENOENT' });
});

test('resultado desconhecido isola o documento e sua filial após reinício, e outro alvo emite', async t => {
  const outroCnpj = '44230464000160';
  const filial = '63112970000280';
  const atos = [];
  const f = await fixture(t, async (p, doc, opts) => {
    atos.push(doc);
    const r = await sucessoSp(p, doc, opts);
    if (doc === CNPJ) throw Error('RESULTADO_DESCONHECIDO');
    return r;
  });
  const r = await f.s.consultar({ documento: CNPJ });
  assert.equal(r.codigo, 'RESULTADO_INDETERMINADO_SEM_REPETICAO');
  const trava = join(f.dir, 'atos', 'a-conferir', 'cnpj-63112970.json');
  const registro = JSON.parse(await readFile(trava, 'utf8'));
  assert.equal(registro.documento, CNPJ);
  assert.match(registro.id, /^[a-f0-9-]{36}$/);
  assert.equal(f.s.estado().estado, 'CONEXAO_EXISTENTE');
  assert.equal((await f.s.consultar({ documento: CNPJ })).codigo, 'CONFERIR_ATO_ANTERIOR');
  assert.equal(f.fechadas(), 0);
  await f.s.soltar();
  const reiniciado = new ServicoSp(f.opts);
  t.after(() => reiniciado.soltar());
  assert.equal((await reiniciado.consultar({ documento: filial })).codigo, 'CONFERIR_ATO_ANTERIOR');
  assert.equal((await reiniciado.consultar({ documento: outroCnpj })).estado, 'SUCESSO');
  assert.deepEqual(atos, [CNPJ, outroCnpj]);
  assert.deepEqual(JSON.parse(await readFile(trava, 'utf8')), registro);
});

test('consulta concorrente não cria segundo ato', async t => {
  let liberar;const espera = new Promise(r => { liberar = r; });
  const f = await fixture(t, async (_p, _d, opts) => { await opts.marcarInicio({});await espera;throw Error('Falha'); });
  await f.s.preparar();await f.s.preparando;
  const primeira = f.s.consultar({ documento: CNPJ });
  assert.equal((await f.s.consultar({ documento: CNPJ })).codigo, 'SESSAO_OCUPADA');
  liberar();await primeira;
});

test('sondagem apenas lê formulário em aba própria, sem marcador ou captura', async t => {
  const f = await fixture(t, () => assert.fail('Sondagem não emite'));
  assert.equal((await f.s.sondar()).estado, 'AGUARDANDO_HUMANO');
  let navegacoes = 0, fechadas = 0, esperasDom = 0;
  f.opts.conectar = async () => ({ connected: true, disconnect: async () => {},
    newPage: async () => paginaSonda({ goto: async () => { navegacoes++; },
      waitForFunction: async () => { esperasDom++; },
      evaluate: async () => ({ emissor: true, autenticado: true, formulario: true, login: false }),
      close: async () => { fechadas++; } }) });
  f.s.conectar = f.opts.conectar;await f.s.preparar();await f.s.preparando;
  const r = await f.s.sondar();assert.equal(r.estado, 'FORMULARIO_AUTENTICADO');
  assert.equal(r.emissao, false);assert.equal(navegacoes, 1);assert.equal(fechadas, 1);
  assert.equal(esperasDom, 1);
  await assert.rejects(readFile(join(f.dir, 'atos', 'a-conferir', 'cnpj-63112970.json')), { code: 'ENOENT' });
});

test('SSO intermediário não é classificado como login concluído ou sessão expirada', async t => {
  const f = await fixture(t, () => assert.fail('Sonda não emite'));
  f.s.conectar = async () => ({ connected: true, disconnect: async () => {},
    newPage: async () => paginaSonda({ goto: async () => ({ status: () => 200 }),
      waitForFunction: async () => { throw Error('DOM ainda em transição'); },
      evaluate: async () => ({ emissor: false, autenticado: false, formulario: false, login: false, redirecionamento_sso: true }),
      close: async () => {} }) });
  await f.s.preparar();await f.s.preparando;
  const r = await f.s.sondar();assert.equal(r.estado, 'REDIRECIONAMENTO_SSO');
  assert.equal(r.login, false);assert.equal(r.http_entrada, 200);assert.equal(r.emissao, false);
});

test('formulário sob erro de retomada não comprova sessão utilizável', async t => {
  const f = await fixture(t, () => assert.fail('Sonda não emite'));
  f.s.conectar = async () => ({ connected: true, disconnect: async () => {},
    newPage: async () => paginaSonda({ goto: async () => ({ status: () => 200 }),
      waitForFunction: async () => {},
      evaluate: async () => ({ emissor: true, autenticado: true, formulario: true, erroSessao: true }),
      close: async () => {} }) });
  await f.s.preparar();await f.s.preparando;
  const r = await f.s.sondar();assert.equal(r.estado, 'SESSAO_INTERROMPIDA');
  assert.equal(r.emissao, false);
});

test('sonda SP preserva inicialização Blazor e SSO mas bloqueia emissão e download', async () => {
  const base = ORIGEM + RAIZ;
  for (const rota of ['/_blazor/negotiate', '/_blazor', '/signin-wsfed']) {
    assert.equal(pedidoPermitidoNaSonda(base + rota + '?id=SEGREDO', 'POST'), true);
  }
  assert.equal(pedidoPermitidoNaSonda(base + '/EmitirECND', 'GET'), true);
  assert.equal(pedidoPermitidoNaSonda('https://sso.acesso.gov.br/logout', 'GET'), false);
  assert.equal(pedidoPermitidoNaSonda(base+'/signout', 'POST'), false);
  for (const [url, metodo] of [[base + '/EmitirECND', 'POST'],
    [base + '/EmitirECND/BaixarCertidao?token=SEGREDO', 'GET'],
    ['http://www4.fazenda.sp.gov.br' + RAIZ, 'GET'], ['https://externo.test/emitir', 'POST']]) {
    assert.equal(pedidoPermitidoNaSonda(url, metodo), false);
  }
  let handler, permitidas = 0, recusadas = 0;
  const bloqueados = await protegerSondaSp({ setRequestInterception: async valor => assert.equal(valor, true),
    on: (_evento, h) => { handler = h; } });
  for (const [rota, metodo] of [['/_blazor/negotiate', 'POST'], ['/EmitirECND', 'POST'], ['/EmitirECND/BaixarCertidao', 'GET']]) {
    handler({ url: () => base + rota, method: () => metodo,
      continue: async () => { permitidas++; }, abort: async () => { recusadas++; } });
  }
  assert.equal(permitidas, 1);assert.equal(recusadas, 2);assert.equal(bloqueados(), 2);
});

test('sonda SP identifica erro 20 SSO sem refresh login ou emissão', async t => {
  const f = await fixture(t, () => assert.fail('Sonda não emite'));let navegacoes = 0;
  f.s.conectar = async () => ({ connected: true, disconnect: async () => {},
    newPage: async () => paginaSonda({ goto: async () => { navegacoes++;return { status: () => 200 }; },
      waitForFunction: async () => {}, evaluate: async () => ({ erroSso: true, redirecionamento_sso: true }),
      close: async () => {} }) });
  await f.s.preparar();await f.s.preparando;
  const r = await f.s.sondar();assert.equal(r.estado, 'ERRO_RETORNO_SSO');
  assert.equal(navegacoes, 1);assert.equal(r.emissao, false);assert.equal(r.inicializacao_interativa, 'NAO_MEDIDA');
});

test('pedidos de dois alvos reutilizam uma conexão mas isolam abas e arquivos', async t => {
  const documentos = [CNPJ, '44230464000160'];
  const f = await fixture(t, async (_p, doc, opts) => {
    await opts.marcarInicio({ documento: doc });
    const bytes = Buffer.from('%PDF-1.4\n' + doc + '\n%%EOF');
    return { bytes, sha256: createHash('sha256').update(bytes).digest('hex'),
      documento_base_origem: doc.slice(0, 8), data_emissao_origem: '02/11/2026 13:00:00' };
  });
  await f.s.preparar();await f.s.preparando;
  for (const documento of documentos) {
    const r = await f.s.consultar({ documento });
    assert.equal(r.documento_base_origem, documento.slice(0, 8));
    assert.match(Buffer.from(r.pdf_base64, 'base64').toString(), new RegExp(documento));
  }
  const { readdir } = await import('node:fs/promises');
  const dirs = (await readdir(join(f.dir, 'atos'))).filter(d => d !== 'a-conferir');
  assert.equal(dirs.length, 2);assert.equal(f.fechadas(), 2);assert.equal(f.conexoes(), 1);
  const bytes = await Promise.all(dirs.map(d => readFile(join(f.dir, 'atos', d, 'documento-original.pdf'), 'utf8')));
  for (const doc of documentos) assert.equal(bytes.filter(s => s.includes(doc)).length, 1);
});

test('migra marcador global para o CPF inteiro e preserva o ato na reconexão', async t => {
  const cpf = '52998224725';
  const fixtureAtos = [];
  const f = await fixture(t, async (p, doc, opts) => {
    fixtureAtos.push(doc);
    return sucessoSp(p, doc, opts);
  });
  await f.s.preparar();
  await f.s.preparando;
  const legado = join(f.dir, 'atos', 'ato-a-conferir.json');
  const registro = { id: 'pedido-legado', documento: cpf };
  await writeFile(legado, JSON.stringify(registro), { mode: 0o600 });
  f.s.browser.connected = false;
  f.s.conectar = async () => ({ connected: true, newPage: async () => ({ close: async () => {} }), disconnect: async () => {} });
  assert.equal((await f.s.consultar({ documento: cpf })).codigo, 'CONFERIR_ATO_ANTERIOR');
  assert.equal((await f.s.consultar({ documento: CNPJ })).estado, 'SUCESSO');
  assert.deepEqual(fixtureAtos, [CNPJ]);
  assert.deepEqual(JSON.parse(await readFile(join(f.dir, 'atos', 'a-conferir', 'cpf-'+cpf+'.json'), 'utf8')), registro);
  await assert.rejects(readFile(legado), { code: 'ENOENT' });
});

// 07/12/2026, lote 1268: com débito vinculado o SIDEB volta `resultado=Positiva`, sem PDF.
const TEXTO_POSITIVA = 'Resultado: Não foi possível emitir a Certidão Negativa de Débitos\npara o CNPJ 63112970\n'
  + 'Existem débitos vinculados ao documento pesquisado';
function paginaEmissor(urlRetorno, textoRetorno, href = null) {
  let url = 'about:blank', avaliacoes = 0, detalhes = 0;
  const cliques = [], selecoes = [], digitados = [];
  const download = new EventEmitter();
  download.send = async cmd => cmd === 'Fetch.getResponseBody' ? { body: PDF_SP.toString('base64'), base64Encoded: true } : {};
  download.detach = async () => {};
  const a = href ? { href, innerText: 'Baixar eCND', target: '', setAttribute: () => {},
    getClientRects: () => detalhes ? [1] : [] } : null;
  const page = {
    on: () => {}, off: () => {}, url: () => url, waitForSelector: async () => {},
    goto: async u => { url = u; }, select: async (_s, v) => { selecoes.push(v); }, type: async (c, v) => { digitados.push([c, v]); },
    waitForNavigation: async () => { url = urlRetorno; },
    waitForFunction: async () => {
      if (!a || !detalhes) throw Object.assign(Error('Tempo esgotado'), { name: 'TimeoutError' });
    },
    click: async seletor => {
      cliques.push(seletor);
      if (seletor === '[data-oficialdata-sp-baixar="1"]') download.emit('Fetch.requestPaused', {
        request: { url: href, method: 'GET' }, responseStatusCode: 200,
      });
    },
    evaluate: async (fn, ...args) => {
      avaliacoes++;
      if (avaliacoes === 1) return { form: true, autenticado: true, cnpj: true, alvo_vazio: true, csrf: true, sem_captcha_visivel: true };
      if (avaliacoes === 2) return true;
      globalThis.document = { body: { innerText: textoRetorno },
        querySelectorAll: seletor => seletor === 'a' ? (a ? [a] : [])
          : [{ innerText: 'Clique aqui para ver mais informações', click: () => { detalhes++; } }] };
      try { return fn(...args); } finally { delete globalThis.document; }
    },
    target: () => {
      if (!href) assert.fail('Resposta sem PDF não abre CDP de download');
      return { createCDPSession: async () => download };
    },
  };
  return { page, cliques, selecoes, digitados };
}
const URL_POSITIVA = `${ORIGEM}${RAIZ}/EmitirECND/CertidaoEmitida?cnpj=63112970&dataHora=07%2F12%2F2026%2018%3A59%3A17&resultado=Positiva&idConsultaPGE=2754658`;

test('SIDEB positiva vira resposta da origem, sem download e sem identificador PGE', async () => {
  const { page, cliques } = paginaEmissor(URL_POSITIVA, TEXTO_POSITIVA);let marcas = 0;
  const r = await capturarSp(page, CNPJ, { marcarInicio: async () => { marcas++; } });
  assert.deepEqual(r, { positiva: true, documento_base_origem: '63112970', data_consulta_origem: '07/12/2026 18:59:17',
    cliques_emitir: 1, cliques_baixar: 0 });
  assert.deepEqual(cliques, ['#btnEmitir']);assert.equal(marcas, 1);
  assert.ok(!JSON.stringify(r).includes('2754658'));
});

test('positiva sem o texto da origem ou de outro alvo continua indeterminada', async () => {
  for (const [url, texto] of [[URL_POSITIVA, 'Página qualquer'],
    [URL_POSITIVA.replace('cnpj=63112970', 'cnpj=18236120'), TEXTO_POSITIVA],
    [URL_POSITIVA.replace(/dataHora=[^&]+/, 'dataHora=ontem'), TEXTO_POSITIVA]]) {
    const { page } = paginaEmissor(url, texto);
    await assert.rejects(capturarSp(page, CNPJ, { marcarInicio: async () => {} }), /RESULTADO_NAO_CONFERIDO/);
  }
});

const DATA_CPEN = '15/12/2026 14:47:42';
const URL_CPEN = new URL(URL_POSITIVA);
URL_CPEN.searchParams.set('resultado', RESULTADO_CPEN);
URL_CPEN.searchParams.set('dataHora', DATA_CPEN);
const LINK_CPEN = new URL(ORIGEM + RAIZ + '/EmitirECND/BaixarCertidao');
LINK_CPEN.search = new URLSearchParams({ numeroDocumento: '63112970', tipoCertidao: RESULTADO_CPEN,
  dataEmissao: DATA_CPEN, idConsultaPGE: URL_CPEN.searchParams.get('idConsultaPGE') });
const TEXTO_CPEN = 'Resultado: Certidão Positiva de efeito negativo Emitida com sucesso para o CNPJ 63112970';

test('CPEN confere URL e texto, baixa o PDF em um clique e libera a trava após arquivar', async t => {
  const { page, cliques } = paginaEmissor(URL_CPEN.href, TEXTO_CPEN, LINK_CPEN.href);
  const f = await fixture(t, (_p, doc, opcoes) => capturarSp(page, doc, opcoes));
  const r = await f.s.consultar({ documento: CNPJ });
  assert.equal(r.estado, 'SUCESSO');
  assert.equal(r.resultado_origem, RESULTADO_CPEN);
  assert.equal(r.data_emissao_origem, DATA_CPEN);
  assert.deepEqual(Buffer.from(r.pdf_base64, 'base64'), PDF_SP);
  assert.equal(r.sha256, createHash('sha256').update(PDF_SP).digest('hex'));
  assert.deepEqual(cliques, ['#btnEmitir', '[data-oficialdata-sp-baixar="1"]']);
  await assert.rejects(readFile(join(f.dir, 'atos', 'a-conferir', 'cnpj-63112970.json')), { code: 'ENOENT' });
});

test('CPEN sem link comunica a emissão confirmada e libera o documento', async t => {
  const { page, cliques } = paginaEmissor(URL_CPEN.href, TEXTO_CPEN);
  const f = await fixture(t, (_p, doc, opcoes) => capturarSp(page, doc, opcoes));
  const r = await f.s.consultar({ documento: CNPJ });
  assert.equal(r.estado, 'POSITIVA_COM_EFEITO_NEGATIVA');
  assert.equal(r.certidao_emitida, true);
  assert.equal(r.pdf_base64, undefined);
  assert.deepEqual(cliques, ['#btnEmitir']);
  const arquivo = join(f.dir, 'atos', 'a-conferir', 'cnpj-63112970.json');
  await assert.rejects(readFile(arquivo), { code: 'ENOENT' });
});

test('CPEN divergente de texto, alvo, data ou link conserva a recusa', async () => {
  const casos = [
    [URL_CPEN.href, TEXTO_POSITIVA, LINK_CPEN.href],
    [URL_CPEN.href.replace('cnpj=63112970', 'cnpj=18236120'), TEXTO_CPEN, LINK_CPEN.href],
    [URL_CPEN.href.replace('15%2F12%2F2026', '31%2F02%2F2026'), TEXTO_CPEN, LINK_CPEN.href],
    [URL_CPEN.href, TEXTO_CPEN, LINK_CPEN.href.replace('idConsultaPGE=2754658', 'idConsultaPGE=2345678')],
    [URL_CPEN.href, TEXTO_CPEN, LINK_CPEN.href.replace('tipoCertidao=PositivaComEfeitoNegativo', 'tipoCertidao=Negativa')],
  ];
  for (const [url, texto, link] of casos) {
    const { page, cliques } = paginaEmissor(url, texto, link);
    await assert.rejects(capturarSp(page, CNPJ, { marcarInicio: async () => {} }), /NAO_CONFERIDO/);
    assert.deepEqual(cliques, ['#btnEmitir']);
  }
});

test('positiva solta o marcador, fecha a aba e não bloqueia o próximo pedido', async t => {
  let atos = 0;
  const f = await fixture(t, async (_p, documento, opts) => {
    atos++;await opts.marcarInicio({ documento });
    return { positiva: true, documento_base_origem: '63112970', data_consulta_origem: '07/12/2026 18:59:17', cliques_emitir: 1, cliques_baixar: 0 };
  });
  await f.s.preparar();await f.s.preparando;
  const r = await f.s.consultar({ documento: CNPJ });
  assert.equal(r.estado, 'POSITIVA');assert.equal(r.certidao_emitida, false);assert.equal(r.motivo_origem, 'DEBITOS_VINCULADOS');
  assert.equal(r.pdf_base64, undefined);assert.equal(f.fechadas(), 1);
  await assert.rejects(readFile(join(f.dir, 'atos', 'a-conferir', 'cnpj-63112970.json')), { code: 'ENOENT' });
  assert.equal((await f.s.consultar({ documento: CNPJ })).estado, 'POSITIVA');assert.equal(atos, 2);
});

// 08/12/2026: relogin automático sob demanda (certificado + 2Captcha), horário da origem.
import { criarReloginSp, reloginSpDoAmbiente, dentroDoHorarioSp, endpointDoChrome, ENTRADA_SP, GRUPO_SP } from '../src/sefaz-sp/relogin.mjs';

const PDF_SP = Buffer.from('%PDF-1.4\nok\n%%EOF');
const sucessoSp = async (_p, documento, opts) => { await opts.marcarInicio({ documento });
  return { bytes: PDF_SP, sha256: createHash('sha256').update(PDF_SP).digest('hex'),
    documento_base_origem: '63112970', data_emissao_origem: '08/12/2026 09:12:00' }; };

test('sessão caída antes do marcador reloga uma vez e emite na mesma aba', async t => {
  let capturas = 0, relogins = 0;
  const f = await fixture(t, async (p, d, o) => { capturas++;if (capturas === 1) throw Error('AGUARDANDO_HUMANO');return sucessoSp(p, d, o); });
  f.s.relogar = async () => { relogins++;return { ok: true, rodadas: 2 }; };
  await f.s.preparar();await f.s.preparando;
  const r = await f.s.consultar({ documento: CNPJ });
  assert.equal(r.estado, 'SUCESSO');assert.equal(capturas, 2);assert.equal(relogins, 1);assert.equal(f.fechadas(), 1);
});

test('relogin recusado devolve RELOGIN_FALHOU sem marcador e não trava o próximo pedido', async t => {
  let capturas = 0;
  const f = await fixture(t, async () => { capturas++;throw Error('AGUARDANDO_HUMANO'); });
  f.s.relogar = async () => ({ ok: false, rodadas: 4, motivo: 'FREIO_LIMITE_DIARIO' });
  await f.s.preparar();await f.s.preparando;
  const r = await f.s.consultar({ documento: CNPJ });
  assert.deepEqual([r.codigo, r.motivo, r.recuperavel, r.solicitacao_iniciada], ['RELOGIN_FALHOU', 'FREIO_LIMITE_DIARIO', true, false]);
  assert.equal(capturas, 1);assert.equal(f.fechadas(), 1);assert.equal(f.s.estado().estado, 'CONEXAO_EXISTENTE');
  await assert.rejects(readFile(join(f.dir, 'atos', 'a-conferir', 'cnpj-63112970.json')), { code: 'ENOENT' });
  f.s.relogar = async () => { throw Error('2captcha caiu'); };
  assert.equal((await f.s.consultar({ documento: CNPJ })).codigo, 'RELOGIN_FALHOU');
});

test('falha depois do marcador nunca reloga nem repete o ato', async t => {
  let relogins = 0;
  const f = await fixture(t, async (_p, _d, o) => { await o.marcarInicio({});throw Error('AGUARDANDO_HUMANO'); });
  f.s.relogar = async () => { relogins++;return { ok: true }; };
  await f.s.preparar();await f.s.preparando;
  assert.equal((await f.s.consultar({ documento: CNPJ })).codigo, 'RESULTADO_INDETERMINADO_SEM_REPETICAO');
  assert.equal(relogins, 0);
});

test('fora do horário da origem não conecta, não reloga e não gasta', async () => {
  const s = new ServicoSp({ horario: () => false, relogar: () => assert.fail('Sem relogin'),
    conectar: () => assert.fail('Sem conexão'), capturar: () => assert.fail('Sem ato') });
  assert.deepEqual(await s.consultar({ documento: CNPJ }), { estado: 'FALHA', codigo: 'FORA_DO_HORARIO_ORIGEM', recuperavel: true });
});

test('janela do SIDEB: dias úteis das 06h às 21h de Brasília', () => {
  const sp = iso => new Date(iso + '-03:00');
  assert.equal(dentroDoHorarioSp(sp('2026-12-08T09:10:00')), true);
  assert.equal(dentroDoHorarioSp(sp('2026-12-08T06:00:00')), true);
  assert.equal(dentroDoHorarioSp(sp('2026-12-08T20:59:00')), true);
  assert.equal(dentroDoHorarioSp(sp('2026-12-08T21:00:00')), false);
  assert.equal(dentroDoHorarioSp(sp('2026-12-08T05:59:00')), false);
  assert.equal(dentroDoHorarioSp(sp('2026-12-12T10:00:00')), false);
  assert.equal(dentroDoHorarioSp(sp('2026-12-13T10:00:00')), false);
});

test('relogin só liga com as quatro envs de produção', () => {
  const tudo = { RPA_RELOGIN_AUTOMATICO: '1', TWOCAPTCHA_KEY: 'k', RPA_SEFAZ_SP_RELOGIN_MODULO: '/r.mjs', RPA_SEFAZ_SP_CDP_MODULO: '/c.mjs' };
  assert.equal(typeof reloginSpDoAmbiente(tudo, { endpoint: () => '', perfil: () => '' }), 'function');
  for (const k of Object.keys(tudo)) assert.equal(reloginSpDoAmbiente({ ...tudo, [k]: '' }), null);
  assert.equal(new ServicoSp({}).relogar, null);
});

test('endpoint do Chrome só local e com a mesma porta', async () => {
  const versao = ws => async () => ({ json: async () => ({ webSocketDebuggerUrl: ws }) });
  assert.deepEqual(await endpointDoChrome('http://127.0.0.1:9346', versao('ws://127.0.0.1:9346/devtools/browser/ab-12')),
    { porta: 9346, caminho: '/devtools/browser/ab-12' });
  await assert.rejects(endpointDoChrome('http://10.0.0.5:9346', versao('ws://10.0.0.5:9346/devtools/browser/x')), /CDP_NAO_LOCAL/);
  await assert.rejects(endpointDoChrome('http://127.0.0.1:9346', versao('ws://127.0.0.1:9999/devtools/browser/x')), /CDP_ENDPOINT_INVALIDO/);
  await assert.rejects(endpointDoChrome('http://127.0.0.1:9346', versao('ws://127.0.0.1:9346/outra/coisa')), /CDP_ENDPOINT_INVALIDO/);
});

function modulosFalsos(urls, resultado = { ok: true, rodadas: 2, custoEstimadoBrl: 0.04 }) {
  const registro = { conexoes: [], relogins: [], fechadas: 0, desconectado: false };
  const page = { goto: async u => { registro.goto = u; }, lerUrl: async () => urls.shift() ?? urls.ultimo,
    close: async () => { registro.fechadas++; } };
  return { registro, modulos: async () => ({
    conectarPorPerfil: async opts => { registro.conexoes.push(opts);return { newPage: async () => page, disconnect: async () => { registro.desconectado = true; } }; },
    criarReloginComFreio: opts => async (p, rotulo, nav) => { registro.relogins.push({ ...opts, rotulo, mesmaPagina: p === page, nav: !!nav });return resultado; },
  }) };
}
const buscarVersao = async () => ({ json: async () => ({ webSocketDebuggerUrl: 'ws://127.0.0.1:9346/devtools/browser/abc' }) });

test('relogin SP abre a entrada, espera o Login Único e usa o freio do grupo sefaz-sp', async () => {
  const urls = ['about:blank', 'https://idp.sp.gov.br/auth', 'https://sso.acesso.gov.br/login?client_id=idp.sp.gov.br'];
  const { registro, modulos } = modulosFalsos(urls);
  const relogar = criarReloginSp({ endpoint: () => 'http://127.0.0.1:9346', perfil: () => '/perfil', chave2c: 'k',
    modulos, buscar: buscarVersao, esperaMs: 50, passoMs: 1 });
  const r = await relogar();
  assert.equal(r.ok, true);assert.equal(registro.goto, ENTRADA_SP);
  assert.deepEqual(registro.conexoes[0].endpoint, { porta: 9346, caminho: '/devtools/browser/abc' });
  assert.deepEqual(registro.relogins.map(x => [x.grupo, x.dir, x.chave2c, x.rotulo, x.mesmaPagina, x.nav]),
    [[GRUPO_SP, '/estado/govbr-manter', 'k', 'sidebsp', true, true]]);
  assert.equal(registro.fechadas, 1);assert.equal(registro.desconectado, true);
});

test('relogin SP não gasta com sessão viva nem fora do Login Único', async () => {
  for (const [urls, motivo] of [[[ENTRADA_SP], 'SESSAO_VIVA'], [['https://www4.fazenda.sp.gov.br/erro'], 'LOGIN_UNICO_NAO_ALCANCADO']]) {
    urls.ultimo = urls[0];
    const { registro, modulos } = modulosFalsos(urls);
    const r = await criarReloginSp({ endpoint: () => 'http://127.0.0.1:9346', perfil: () => '/p', chave2c: 'k',
      modulos, buscar: buscarVersao, esperaMs: 5, passoMs: 1 })();
    assert.equal(r.motivo, motivo);assert.equal(registro.relogins.length, 0);assert.equal(registro.fechadas, 1);
  }
});

test('CPF: escolhe o tipo CPF, digita os 11 dígitos e confere a positiva pelo CPF inteiro', async () => {
  const cpf = '52998224725';
  const url = `${ORIGEM}${RAIZ}/EmitirECND/CertidaoEmitida?cnpj=${cpf}&dataHora=08%2F12%2F2026%2014%3A00%3A00&resultado=Positiva&idConsultaPGE=1`;
  const texto = `Resultado: Não foi possível emitir a Certidão Negativa de Débitos\npara o CPF ${cpf}\nExistem débitos vinculados ao documento pesquisado`;
  const { page, selecoes, digitados } = paginaEmissor(url, texto);
  const r = await capturarSp(page, cpf, { marcarInicio: async () => {} });
  assert.deepEqual(selecoes, ['CPF']);assert.deepEqual(digitados, [['#cpf', cpf]]);
  assert.equal(r.positiva, true);assert.equal(r.documento_base_origem, cpf);
  const { conferirDownload: conferir } = await import('../src/sefaz-sp/ato.mjs');
  const link = `${ORIGEM}${RAIZ}/EmitirECND/BaixarCertidao?numeroDocumento=${cpf}&tipoCertidao=Negativa&dataEmissao=08%2F12%2F2026%2014%3A00%3A00&idConsultaPGE=9`;
  assert.equal(conferir(link, cpf).documento_base_origem, cpf);
  assert.throws(() => conferir(link, '52998224'), /DOWNLOAD_NAO_CONFERIDO/);
});
