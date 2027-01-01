import assert from 'node:assert/strict';
import { after, beforeEach, test } from 'node:test';
import { mkdtemp, readFile, rm, stat } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import { join } from 'node:path';

// Estado descartável, nunca /estado de produção. Nenhuma chamada à origem.
const diretorio = await mkdtemp(join(tmpdir(), 'eproc-sessao-'));
process.env.RPA_ESTADO_DIR = diretorio;
const { importarSessao, manterSessao, protocolar, portalDe, capturarCookies } = await import('../src/tjsp-eproc/login.js');
const { carregarSessao, gravarSessao } = await import('../src/sessao.js');
after(() => rm(diretorio, { recursive: true, force: true }));
beforeEach(() => rm(join(diretorio, 'tjsp-eproc'), { recursive: true, force: true }));

const cookie = (tribunal = 'tjsp', extras = {}) => ({
  name: 'certidao_session', value: 'antigo', domain: `certidoes.${tribunal}.jus.br`,
  path: '/', expires: Date.now() / 1000 + 3600, httpOnly: true, secure: true, ...extras,
});
// Marcador de sessão viva é /logout (2026-09-22: /pedidoCertidao é específico do TJSP, o TJSC
// autentica igual mas navega o menu via JS sem link estático — ver login.js).
const pagina = '<a href="/pedidoCertidao">Solicitar certidão</a> <a href="/logout">Sair</a>';
const resposta = (valor = 'novo', { html = pagina, status = 200, headers = {}, renovacao = true } = {}) => {
  const h = new Headers(headers);
  h.set('date', new Date().toUTCString());
  if (renovacao) {
    h.append('set-cookie', `certidao_session=${valor}; Max-Age=3600; Expires=Thu, 01 Jan 1970 00:00:00 GMT; Path=/; Secure; HttpOnly`);
    h.append('set-cookie', 'XSRF-TOKEN=csrf-novo; Max-Age=3600; Path=/; Secure');
  }
  return new Response(html, { status, headers: h });
};
const jar = () => carregarSessao('tjsp', 'tjsp-eproc');

test('importa só após conferir, grava 0600 e usa validade do portal, sem expor cookies', async () => {
  const r = await importarSessao({ cookies: [cookie()] }, async () => resposta());
  const salvo = await jar();
  assert.equal(r.autenticado, true);
  assert.equal(salvo.origemDaValidade, 'portal');
  assert.ok(Date.parse(salvo.expiraEm) - Date.now() > 3598000);
  assert.ok(Date.parse(salvo.expiraEm) - Date.now() <= 3600000);
  assert.equal((await stat(join(diretorio, 'tjsp-eproc/tjsp.json'))).mode & 0o777, 0o600);
  assert.equal(salvo.cookies.find((c) => c.name === 'certidao_session').value, 'novo');
  assert.equal(JSON.stringify(r).includes('antigo'), false);
  assert.equal(JSON.stringify(r).includes('csrf-novo'), false);
});

test('mantém após recarregar do disco e envia o cookie rotacionado, sem vazamento entre domínios', async () => {
  await importarSessao({ cookies: [cookie(), cookie('tjsc'), cookie('tjsp', {
    domain: '.sso.acesso.gov.br', name: 'Govbrid', value: 'dispositivo', expires: -1,
  })] }, async () => resposta('rotacao-1'));
  await manterSessao({}, async (url, opcoes) => {
    assert.equal(url, 'https://certidoes.tjsp.jus.br/');
    assert.equal(opcoes.redirect, 'manual');
    assert.equal(opcoes.headers.cookie, 'certidao_session=rotacao-1; XSRF-TOKEN=csrf-novo');
    return resposta('rotacao-2');
  });
  const salvo = await jar();
  assert.equal(salvo.cookies.find((c) => c.name === 'certidao_session').value, 'rotacao-2');
  assert.equal(salvo.cookies.find((c) => c.name === 'Govbrid').value, 'dispositivo');
  assert.equal(salvo.cookies.some((c) => c.domain.includes('certidoes.tjsc')), false);
});

test('cookie TJSP não autentica TJSC; jar SC é separado', async () => {
  const nunca = () => assert.fail('não deveria chamar origem');
  await assert.rejects(importarSessao({ tribunal: 'tjsc', cookies: [cookie()] }, nunca), { codigo: 'SESSAO_EXPIRADA' });
  await importarSessao({ tribunal: 'tjsc', cookies: [cookie('tjsc')] }, async (url) => {
    assert.equal(url, 'https://certidoes.tjsc.jus.br/');
    return resposta();
  });
  assert.equal(await jar(), null);
  assert.equal((await carregarSessao('tjsc', 'tjsp-eproc')).contaId, 'tjsc');
});

test('TJMS: sessão é `certidoes_session` e cookie sem nome do portal é descartado (21/11/2026)', async () => {
  const nunca = () => assert.fail('não deveria chamar origem');
  // O nome do TJSP não autentica o TJMS.
  await assert.rejects(importarSessao({ tribunal: 'tjms', cookies: [cookie('tjms')] }, nunca), { codigo: 'SESSAO_EXPIRADA' });
  const r = await importarSessao({ tribunal: 'tjms', cookies: [
    cookie('tjms', { name: 'certidoes_session' }), cookie('tjms', { name: '', value: 'x', expires: -1 }),
  ] }, async (url, opcoes) => {
    assert.equal(url, 'https://certidoes.tjms.jus.br/');
    assert.equal(opcoes.headers.cookie, 'certidoes_session=antigo');
    const h = new Headers({ date: new Date().toUTCString() });
    h.append('set-cookie', 'certidoes_session=novo; Max-Age=7200; Path=/; Secure; HttpOnly');
    return new Response(pagina, { headers: h });
  });
  assert.equal(r.autenticado, true);
  const salvo = await carregarSessao('tjms', 'tjsp-eproc');
  assert.equal(salvo.cookies.find((c) => c.name === 'certidoes_session').value, 'novo');
  assert.equal(salvo.cookies.some((c) => c.name === ''), false);
});

test('jar ausente é no-op; jar expirado não faz rede nem reimporta as medições antigas', async () => {
  const nunca = () => assert.fail('não deveria chamar origem');
  assert.equal((await manterSessao({}, nunca)).semSessao, true);
  await gravarSessao('tjsp', [cookie()], new Date(Date.now() - 1000).toISOString(), 'tjsp-eproc');
  await assert.rejects(manterSessao({}, nunca), { codigo: 'SESSAO_EXPIRADA' });
  await assert.rejects(importarSessao({ cookies: [cookie('tjsp', { expires: 1 })] }, nunca), { codigo: 'SESSAO_EXPIRADA' });
});

test('login, redirect SSO, erro e falta de renovação nunca sobrescrevem jar bom', async () => {
  await importarSessao({ cookies: [cookie()] }, async () => resposta('bom'));
  const arquivo = join(diretorio, 'tjsp-eproc/tjsp.json');
  const antes = await readFile(arquivo, 'utf8');
  for (const [opcoes, codigo] of [
    [{ html: 'Entrar com gov.br Requisição Certidão' }, 'SESSAO_EXPIRADA'],
    [{ html: '<a href="/identificarSolicitante">Realizar pedido da certidão</a>' }, 'SESSAO_EXPIRADA'],
    [{ status: 302, headers: { location: 'https://sso.acesso.gov.br/authorize' } }, 'SESSAO_EXPIRADA'],
    [{ status: 401 }, 'SESSAO_EXPIRADA'],
    [{ status: 503 }, 'FONTE_EM_MANUTENCAO'],
    [{ html: 'Requisição Certidão — portal em manutenção' }, 'FORMA_INESPERADA'],
    [{ html: '' }, 'FORMA_INESPERADA'],
    [{ renovacao: false }, 'FORMA_INESPERADA'],
  ]) {
    await assert.rejects(importarSessao({ cookies: [cookie()] }, async () => resposta('ruim', opcoes)), { codigo });
    assert.equal(await readFile(arquivo, 'utf8'), antes);
  }
  await assert.rejects(manterSessao({}, async () => { throw new Error('segredo'); }), (e) => e.codigo === 'TIMEOUT' && !e.message.includes('segredo'));
  assert.equal(await readFile(arquivo, 'utf8'), antes);
});

test('Expires é usado quando Max-Age não existe e cookies removidos somem do jar', async () => {
  const expira = new Date(Math.floor(Date.now() / 1000) * 1000 + 1800000);
  const h = new Headers();
  h.append('set-cookie', `certidao_session=novo; Expires=${expira.toUTCString()}; Path=/`);
  h.append('set-cookie', 'velho=; Max-Age=0; Path=/');
  await importarSessao({ cookies: [cookie(), cookie('tjsp', { name: 'velho' })] }, async () => new Response(pagina, { headers: h }));
  assert.equal((await jar()).expiraEm, expira.toISOString());
  assert.equal((await jar()).cookies.some((c) => c.name === 'velho'), false);
});

test('importação e manutenção concorrentes serializam a rotação de cookies', async () => {
  let liberar;
  let entrou;
  const inicio = new Promise((resolve) => { entrou = resolve; });
  const espera = new Promise((resolve) => { liberar = resolve; });
  const importar = importarSessao({ cookies: [cookie()] }, async () => {
    entrou(); await espera; return resposta('primeiro');
  });
  await inicio;
  const manter = manterSessao({}, async (_, opcoes) => {
    assert.ok(opcoes.headers.cookie.includes('certidao_session=primeiro'));
    return resposta('segundo');
  });
  liberar();
  await Promise.all([importar, manter]);
  assert.equal((await jar()).cookies.find((c) => c.name === 'certidao_session').value, 'segundo');
});

test('recusa path traversal, CDP remoto e cookies injetados antes da rede', async () => {
  assert.throws(() => portalDe('../onr'), { codigo: 'CREDENCIAL_INCOMPATIVEL' });
  await assert.rejects(capturarCookies('https://externo'), { codigo: 'CREDENCIAL_INCOMPATIVEL' });
  await assert.rejects(importarSessao({ cookies: [cookie('tjsp', { value: 'valor\r\nheader: segredo' })] }), { codigo: 'CREDENCIAL_INCOMPATIVEL' });
  await assert.rejects(importarSessao({ cookies: [cookie()], porta: 1234 }), { codigo: 'CREDENCIAL_INCOMPATIVEL' });
});

test('protocolar recusa sem sessão viva, sem tentar rede', async () => {
  const nunca = () => assert.fail('não deveria chamar origem sem sessão');
  await assert.rejects(protocolar({ campos: { nome: 'Fulano' } }, nunca), { codigo: 'SESSAO_EXPIRADA' });

  await gravarSessao('tjsp', [cookie()], new Date(Date.now() - 1000).toISOString(), 'tjsp-eproc');
  await assert.rejects(protocolar({ campos: { nome: 'Fulano' } }, nunca), { codigo: 'SESSAO_EXPIRADA' });
});

test('protocolar exige campos e busca token CSRF fresco antes de enviar', async () => {
  await importarSessao({ cookies: [cookie()] }, async () => resposta());
  await assert.rejects(protocolar({}), { codigo: 'CREDENCIAL_INCOMPATIVEL' });

  const chamadas = [];
  await protocolar({ campos: { nome: 'Fulano', cpf: '12345678900', 'modelo[]': '1' } }, async (url, opcoes) => {
    chamadas.push({ url, metodo: opcoes.method ?? 'GET', corpo: opcoes.body });
    if (chamadas.length === 1) {
      assert.equal(url, 'https://certidoes.tjsp.jus.br/pedidoCertidao');
      return resposta('rotacao-a', {
        html: '<input name="_token" type="hidden" value="token-fresco"> <a href="/logout">Sair</a>',
      });
    }
    return resposta('rotacao-b', { html: 'protocolo registrado' });
  });

  assert.equal(chamadas.length, 2);
  assert.equal(chamadas[1].url, 'https://certidoes.tjsp.jus.br/processaCertidao');
  assert.equal(chamadas[1].metodo, 'POST');
  const corpo = new URLSearchParams(chamadas[1].corpo);
  assert.equal(corpo.get('_token'), 'token-fresco');
  assert.equal(corpo.get('nome'), 'Fulano');
  assert.equal(corpo.get('cpf'), '12345678900');
});

test('protocolar preserva o jar e devolve a resposta crua, sem inventar veredito de sucesso', async () => {
  await importarSessao({ cookies: [cookie()] }, async () => resposta());
  const arquivo = join(diretorio, 'tjsp-eproc/tjsp.json');
  const antes = await readFile(arquivo, 'utf8');

  const r = await protocolar({ campos: { nome: 'Fulano', cpf: '12345678900' } }, async (url) => {
    if (url.includes('pedidoCertidao')) {
      return resposta('rotacao-a', { html: '<input name="_token" type="hidden" value="tok"> <a href="/logout">Sair</a>' });
    }
    return resposta('rotacao-b', { html: 'Pedido registrado com sucesso, protocolo 123456', status: 302, headers: { location: '/pedidoCertidao' } });
  });

  // Nunca afirma "sucesso"/"protocolado" sem contrato real medido — devolve o material cru
  // pra quem chama decidir, e não sobrescreve o jar com um cookie que a origem não confirmou.
  assert.equal(r.estado, 'SUCESSO');
  assert.equal(r.tribunal, 'tjsp');
  // 🔴 NUNCA `http` — RpaClient::chamar() sobrescreve `json['http']` com o status da chamada
  // Laravel→RPA (contrato usado por RfbCertidoesProvider/RpaCndtProvider/PortalSancaoLocalizador,
  // que esperam um INT ali). Chamar este campo `http` apagava o status/location REAL do TJSP com
  // "200" (o HTTP entre Laravel e o container, sempre 200 se o container respondeu) — achado
  // 2026-09-22 no envio real #5, que analisou `amostraResposta` e nunca tinha conferido este campo.
  assert.equal(r.respostaOrigem.status, 302);
  assert.equal(r.respostaOrigem.location, '/pedidoCertidao');
  assert.ok(r.amostraResposta.includes('protocolo 123456'));
  assert.equal('protocolado' in r, false, 'não deve inventar um veredito binário sem contrato medido');
  assert.equal(await readFile(arquivo, 'utf8'), antes);
});

test('protocolar não corta a mensagem de erro quando o corpo tem CSS grande antes dela', async () => {
  // Achado real (envio #5, 2026-09-22): a resposta de um 500 do TJSP tem ~2500 chars de <style>
  // ANTES do corpo com a mensagem de erro. Cortar em 4000 mostrava só CSS, nunca a causa.
  await importarSessao({ cookies: [cookie()] }, async () => resposta());
  const cssGrande = '.classe{color:red}'.repeat(300); // ~5400 chars, maior que o corte antigo
  const r = await protocolar({ campos: { nome: 'Fulano' } }, async (url) => {
    if (url.includes('pedidoCertidao')) {
      return resposta('rotacao-a', { html: '<input name="_token" type="hidden" value="tok"> <a href="/logout">Sair</a>' });
    }
    return resposta('rotacao-b', {
      html: `<style>${cssGrande}</style><body><h1>Server Error</h1><p>SQLSTATE[23505]: chave duplicada em pedidos_certidao</p></body>`,
    });
  });

  assert.ok(r.amostraResposta.includes('SQLSTATE[23505]'), 'a mensagem de erro real não pode ficar fora da amostra');
});

test('protocolar detecta sessão caída no meio do envio e não mascara como sucesso', async () => {
  await importarSessao({ cookies: [cookie()] }, async () => resposta());
  await assert.rejects(protocolar({ campos: { nome: 'Fulano' } }, async (url) => {
    if (url.includes('pedidoCertidao')) {
      return resposta('rotacao-a', { html: 'Entrar com gov.br Requisição Certidão' });
    }
    assert.fail('não deveria protocolar sem token válido');
  }), { codigo: 'SESSAO_EXPIRADA' });
});

test('CDP captura cookies da aplicação e do SSO e apenas desconecta do Chrome humano', async () => {
  const { default: puppeteer } = await import('puppeteer-core');
  const browser = await puppeteer.launch({
    executablePath: process.env.RPA_CHROMIUM ?? '/usr/bin/google-chrome', headless: true,
    args: ['--no-sandbox', '--disable-dev-shm-usage', '--host-resolver-rules=MAP * ~NOTFOUND, EXCLUDE localhost'],
  });
  try {
    const page = await browser.newPage();
    await page.setCookie(cookie(), cookie('tjsp', { name: 'Govbrid', domain: '.sso.acesso.gov.br', value: 'teste-dispositivo' }));
    const porta = Number(new URL(browser.wsEndpoint()).port);
    const cookies = await capturarCookies(porta);
    assert.ok(cookies.some((c) => c.name === 'certidao_session' && c.value === 'antigo'));
    assert.ok(cookies.some((c) => c.name === 'Govbrid' && c.value === 'teste-dispositivo'));
    assert.equal(await page.evaluate(() => 1 + 1), 2);
  } finally {
    await browser.close();
  }
});

test('TJMS importa sessão própria sem aceitar cookies TJSP ou TJSC', async () => {
  assert.equal(portalDe('tjms'), 'certidoes.tjms.jus.br');
  // O TJMS chama a sessão de `certidoes_session` (medido 21/11/2026), não `certidao_session`.
  const tjms = cookie('tjms', { name: 'certidoes_session' });
  await importarSessao({ tribunal: 'tjms', cookies: [tjms, cookie('tjsp'), cookie('tjsc')] }, async (url, opcoes) => {
    assert.equal(url, 'https://certidoes.tjms.jus.br/');
    assert.equal(opcoes.headers.cookie, 'certidoes_session=antigo');
    const h = new Headers({ date: new Date().toUTCString() });
    h.append('set-cookie', 'certidoes_session=tjms-novo; Max-Age=7200; Path=/; Secure; HttpOnly');
    return new Response('<a href="https://certidoes.tjms.jus.br/logout">Sair</a>', { headers: h });
  });
  const salvo = await carregarSessao('tjms', 'tjsp-eproc');
  assert.ok(salvo.cookies.every(c => c.domain === 'certidoes.tjms.jus.br'));
});

const terceiroSc = () => ({
  'modelo[]': '1', 'instancia[]': '2', certidao_terceiros: 'true', tipo_pessoa: '2', tipo_pessoa_hidden: '2',
  nome: 'Empresa Exemplo', cnpj: '63112970', finalidade: 'Conferência da escritura',
  estado_endereco: 'SANTA CATARINA', municipio_endereco: 'São José', outros_dados_endereco: 'Rua B, 200',
  declaracaoVeracidadeDados: 'on', declaracaoLGPD: 'on',
});
const formularioSc = '<a href="/logout">Sair</a><input name="_token" type="hidden" value="simulado">'
  + '<form action="/processaCertidao"><select name="estado_endereco"><option value="42">SANTA CATARINA</option></select></form>';

test('TJSC resolve o município na UF do alvo e envia só uma vez mesmo sem resposta', async () => {
  await importarSessao({ tribunal: 'tjsc', cookies: [cookie('tjsc')] }, async () => resposta());
  const chamadas = [];
  let enviado;
  await assert.rejects(protocolar({ tribunal: 'tjsc', campos: terceiroSc() }, async (url, opcoes) => {
    const caminho = new URL(url).pathname;
    chamadas.push(caminho);
    if (caminho === '/pedidoCertidao') return resposta('simulado', { html: formularioSc });
    if (caminho === '/municipios/42') return Response.json([{ nome: 'SAO JOSE', id: 923 }]);
    enviado = new URLSearchParams(opcoes.body);
    throw new Error('resposta perdida');
  }), { recuperavel: false });
  assert.deepEqual(chamadas, ['/pedidoCertidao', '/municipios/42', '/processaCertidao']);
  assert.equal(enviado.get('municipio_endereco'), '923');
  assert.equal(enviado.get('oldIdMunicipio'), '923');
  assert.equal(enviado.get('certidao_terceiros'), 'true');
  assert.equal(enviado.get('instancia[]'), '2');
});

test('TJSC transmite filiação, RG e nascimento informados no primeiro grau', async () => {
  await importarSessao({ tribunal: 'tjsc', cookies: [cookie('tjsc')] }, async () => resposta());
  const campos = { ...terceiroSc(), 'instancia[]': '1', tipo_pessoa: '1', tipo_pessoa_hidden: '1',
    cpf: '52998224725', nome: 'Maria Exemplo', nome_mae: 'Ana Exemplo', nome_pai: 'José Exemplo',
    rg: '12345', orgao_expedidor: 'SSP', data_nascimento: '10/02/1990', estado_civil: 'Solteiro',
    nacionalidade_nao_tem: '1', endereco_nao_tem: '1' };
  delete campos.cnpj;
  delete campos.outros_dados_endereco;
  const html = formularioSc.replace('</form>', '<select name="estado_civil"><option value="2">Solteiro(a)</option></select></form>');
  let post;
  await protocolar({ tribunal: 'tjsc', campos }, async (url, opcoes) => {
    if (url.endsWith('/pedidoCertidao')) return resposta('simulado', { html });
    if (url.endsWith('/municipios/42')) return Response.json([{ id: 921, nome: 'São José' }]);
    post = new URLSearchParams(opcoes.body);
    return resposta('simulado', { html: 'pedido em avaliação' });
  });
  assert.equal(post.get('estado_civil'), '2');
  assert.equal(post.get('nome_pai'), 'José Exemplo');
  assert.equal(post.get('rg'), '12345');
  assert.equal(post.get('data_nascimento'), '10/02/1990');
  assert.equal(post.get('nacionalidade_nao_tem'), '1');
  for (const campo of ['rg', 'nome_pai', 'nome_mae', 'estado_civil', 'data_nascimento']) {
    assert.equal(post.has(campo + '_nao_tem'), false);
  }
});

test('TJSC recusa antes de enviar se o município for ambíguo ou faltar filiação', async () => {
  await importarSessao({ tribunal: 'tjsc', cookies: [cookie('tjsc')] }, async () => resposta());
  const pf = { ...terceiroSc(), tipo_pessoa: '1', tipo_pessoa_hidden: '1', nome_mae: 'Ana Exemplo',
    rg_nao_tem: '1', data_nascimento_nao_tem: '1', nacionalidade_nao_tem: '1', estado_civil_nao_tem: '1' };
  for (const campos of [terceiroSc(), pf, { ...pf, nome_pai: 'João Exemplo', nome_pai_nao_tem: '1' }]) {
    const chamadas = [];
    await assert.rejects(protocolar({ tribunal: 'tjsc', campos }, async (url) => {
      chamadas.push(new URL(url).pathname);
      if (chamadas.length === 1) return resposta('simulado', { html: formularioSc });
      return Response.json([{ id: 4, nome: 'São José' }, { id: 5, nome: 'São José' }]);
    }));
    assert.deepEqual(chamadas, campos.tipo_pessoa === '1' ? ['/pedidoCertidao'] : ['/pedidoCertidao', '/municipios/42']);
  }
});
