/**
 * Ponte de leitura do PJe por navegador honesto (TRF3, TJRN e TJPB).
 *
 * O TRF3 serve a consulta pública atrás de um Akamai que segura o TLS de qualquer cliente que não
 * seja navegador: curl e Guzzle ficam em timeout sem byte, direto e pelo residencial. O Chrome honesto
 * passa pelo próprio datacenter (docs/provedores/trf3/smokes.md). O Laravel continua dono do protocolo
 * (monta o formulário RichFaces, lê a relação, divide por data); aqui só se TRANSPORTA: a aba entra uma
 * vez pela página de entrada da origem (que planta os cookies do Akamai) e cada pedido vira um `fetch`
 * dentro dela, com os cookies e o TLS do Chrome.
 *
 * 🔴 A allowlist de host e CAMINHO é a trava de segurança: quem chega aqui pede navegação com Chrome
 * real, então destino livre seria procuração em branco. POST só no formulário do 1º grau; a API do
 * 2º grau é leitura. Host novo entra aqui E no config do Laravel no mesmo commit.
 *
 * Contrato do arquivo de pedido (`pedidos/{id}.json`): {id, sessao, criado_em, metodo, url, corpo?}.
 * Resposta (`respostas/{id}.json`): {http, corpo} ou {erro, causa}.
 */
import {mkdir, readdir, readFile, writeFile, rename, rm, stat} from 'node:fs/promises';
import {join} from 'node:path';

export const PORTAIS = {
 'pje1g.trf3.jus.br': {
  entrada: 'https://pje1g.trf3.jus.br/pje/ConsultaPublica/listView.seam',
  caminho: /^\/pje\/ConsultaPublica\/(DetalheProcessoConsultaPublica\/)?listView\.seam(;jsessionid2?=[A-Za-z0-9._-]+)?$/,
  post: true,
 },
 'pje2g-consultapublica.trf3.jus.br': {
  entrada: 'https://pje2g-consultapublica.trf3.jus.br/',
  caminho: /^\/v1\/processos(\/[A-Za-z0-9._-]+)*$/,
  post: false,
 },
 // TJRN PJe 2.x (16/11/2026): a SPA e a API em hosts diferentes, os dois no Akamai. A aba entra pela
 // SPA e chama a API como o próprio site — cross-origin, SEM credenciais (com elas o CORS recusa).
 'pje1gconsulta-api.tjrn.jus.br': {
  entrada: 'https://pje1gconsulta.tjrn.jus.br/',
  caminho: /^\/v1\/processos(\/[A-Za-z0-9._-]+)*$/,
  post: false,
  credenciais: 'omit',
 },
 'pje2gconsulta-api.tjrn.jus.br': {
  entrada: 'https://pje2gconsulta.tjrn.jus.br/',
  caminho: /^\/v1\/processos(\/[A-Za-z0-9._-]+)*$/,
  post: false,
  credenciais: 'omit',
 },
 // TJPB PJe 1.x (16/11/2026): atrás do desafio do Cloudflare ("Um momento…"), intermitente. Na
 // entrada, a ponte devolve os parâmetros do desafio ao Laravel, que resolve e manda o token (TOKEN).
 'consultapublica.tjpb.jus.br': {
  entrada: 'https://consultapublica.tjpb.jus.br/pje/ConsultaPublica/listView.seam',
  formularioNaAba: true,
  caminho: /^\/pje\/ConsultaPublica\/(DetalheProcessoConsultaPublica\/)?listView\.seam(;jsessionid2?=[A-Za-z0-9._-]+)?$/,
  post: true,
  desafio: true,
 },
 'consultapublica-pjesg.tjpb.jus.br': {
  entrada: 'https://consultapublica-pjesg.tjpb.jus.br/pje2g/ConsultaPublica/listView.seam',
  caminho: /^\/pje2g\/ConsultaPublica\/(DetalheProcessoConsultaPublica\/)?listView\.seam(;jsessionid2?=[A-Za-z0-9._-]+)?$/,
  post: true,
  desafio: true,
 },
};

const CORPO_MAX = 200_000;
const SESSOES_MAX = 2;

export const validar = p => {
 if (!/^[a-f0-9-]{36}$/.test(p?.id ?? '') || !/^[a-zA-Z0-9]{10}$/.test(p?.sessao ?? '')) throw Error('pedido inválido');
 if (p.metodo === 'FECHAR') return p;
 if (!['GET', 'POST', 'TOKEN'].includes(p.metodo)) throw Error('método recusado');
 const u = new URL(p.url);
 const portal = PORTAIS[u.hostname];
 if (u.protocol !== 'https:' || !portal || u.port || u.username || u.password || !portal.caminho.test(u.pathname)) throw Error('destino recusado');
 if (p.metodo === 'POST' && (!portal.post || typeof p.corpo !== 'string' || p.corpo.length > CORPO_MAX)) throw Error('POST recusado');
 if (p.metodo === 'TOKEN' && (!portal.desafio || typeof p.token !== 'string' || !/^[A-Za-z0-9._-]{1,4096}$/.test(p.token))) throw Error('TOKEN recusado');
 return p;
};

/** Página de desafio do Cloudflare, pelo título (o corpo da 1ª resposta é SEMPRE o desafio). */
export const ehDesafio = titulo => /Um momento|Just a moment/i.test(String(titulo ?? ''));

/** Roda antes de qualquer script da página: guarda os parâmetros do `turnstile.render` do desafio. */
const ganchoTurnstile = () => {
 const i = setInterval(() => {
  if (window.turnstile && !window.__cfGancho) {
   window.__cfGancho = true;
   window.turnstile.render = (alvo, p) => {
    window.__cfParams = {sitekey: p.sitekey, cData: p.cData, chlPageData: p.chlPageData, action: p.action, ua: navigator.userAgent};
    window.__cfCallback = p.callback;
    return 'gancho';
   };
  }
 }, 5);
};

export const entradaDe = url => PORTAIS[new URL(url).hostname].entrada;

/** A SPA navegou sozinha durante o `evaluate` (TJRN, 16/11/2026): o único erro que vale repetir. */
export const contextoDestruido = e => /Execution context was destroyed|Cannot find context with specified id/.test(String(e?.message ?? ''));

/** `include` quando a aba está na mesma origem da API; `omit` quando a chama de outro host (TJRN). */
export const credenciaisDe = url => PORTAIS[new URL(url).hostname].credenciais ?? 'include';

/** POST no formulário da consulta (não na ficha): sai por preenchimento + clique, como um usuário. */
export const ehPesquisa = url => /\/ConsultaPublica\/listView\.seam(;|$)/.test(new URL(url).pathname);

/**
 * Do corpo que o Laravel montou, só os campos do formulário `fPP` vão para a página — o ViewState e
 * os escondidos a própria página tem; o botão (nome = valor) e os parâmetros do AJAX o clique gera.
 */
export const camposDoCorpo = corpo => {
 const campos = {};
 for (const [nome, valor] of new URLSearchParams(corpo)) {
  // Vazio fica como a página trouxe: preencher o formulário inteiro com o que o Laravel leu não enviava.
  if (nome.startsWith('fPP:') && nome !== valor && valor !== '') campos[nome] = valor;
 }
 return campos;
};

/** Índice do rádio `tipoMascaraDocumento` (0 = CPF, 1 = CNPJ) pela máscara do documento; nulo sem documento. */
export const tipoDocumento = campos => {
 const doc = campos['fPP:dpDec:documentoParte'];
 if (!doc) return null;
 return doc.includes('/') ? 1 : 0;
};

/**
 * Roda na página (`this`/argumento = window): o formulário só envia quando o A4J e o `executarPesquisa`
 * já existem. Clique antes disso não faz nada e a ponte esperava até estourar (15/11/2026).
 */
export function paginaPronta(w = globalThis) {
 return Boolean(w && w.A4J && typeof w.executarPesquisa === 'function');
}

const ehFormularioTjpb = url => {
 const u = new URL(url);
 const portal = PORTAIS[u.hostname];
 return portal?.formularioNaAba === true && u.protocol === 'https:' && !u.port && !u.username && !u.password
  && portal.caminho.test(u.pathname) && ehPesquisa(url);
};

// O Puppeteer serializa esta função para a aba. A4J sozinho também aparece no HTML incompleto.
const formularioPronto = (w = globalThis) => Boolean(w.A4J && typeof w.executarPesquisa === 'function'
 && w.document.querySelector('#fPP [name="fPP:searchProcessos"]'));

/**
 * O TJPB já navega para a consulta pública ao autorizar a entrada. Outro goto interrompe essa
 * navegação e pode expirar sem o formulário. Guarde só o documento principal desta aba e devolva
 * ao Laravel o HTML original, que ele ainda valida antes de autorizar o POST.
 */
export function observarFormularioTjpb(page) {
 let documento = null;
 page.on('response', r => {
  if (r.request().isNavigationRequest() && r.frame() === page.mainFrame()) documento = r;
 });
 const ler = async () => {
  const pronta = await page.waitForFunction(formularioPronto, {timeout: 75000, polling: 500});
  await pronta.dispose();
  const r = documento;
  if (!r || r.status() !== 200 || !ehFormularioTjpb(r.url()) || !ehFormularioTjpb(page.url()) || ehDesafio(await page.title())) {
   throw Error('consulta pública do TJPB não confirmada');
  }
  const corpo = await r.text();
  if (r !== documento || !ehFormularioTjpb(page.url())) throw Error('página do TJPB mudou durante a leitura');
  return {http: r.status(), corpo, urlFinal: page.url()};
 };
 // O prazo também cobre a leitura de um corpo que a origem possa deixar pela metade.
 return async () => {
  let timer;
  try {
   return await Promise.race([ler(), new Promise((_, reject) => {
    timer = setTimeout(() => reject(Error('formulário do TJPB não carregou em 75 s')), 75000);
   })]);
  } finally {
   clearTimeout(timer);
  }
 };
}

/** Roda na página: põe os valores nos campos de texto/escondidos/seleção do `fPP` (rádio e checkbox ficam como estão). */
const preencherFormulario = campos => {
 const form = document.getElementById('fPP');
 if (!form) throw Error('formulário fPP ausente');
 for (const [nome, valor] of Object.entries(campos)) {
  const el = [...form.elements].find(e => e.name === nome && !['radio', 'checkbox', 'submit', 'button'].includes(e.type));
  if (el) el.value = String(valor);
 }
};

const dormir = ms => new Promise(r => setTimeout(r, ms));
const atomico = async (p, d) => { await writeFile(p + '.tmp', JSON.stringify(d), {mode: 0o600}); await rename(p + '.tmp', p); };

/** `fetch` dentro da aba: mesma origem, então os cookies da sessão (inclusive os do Akamai) vão juntos. */
const buscarNaAba = (url, metodo, corpo, credenciais) => fetch(url, {
 method: metodo,
 credentials: credenciais,
 headers: metodo === 'POST' ? {'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8'} : {Accept: 'text/html,application/json;q=0.9,*/*;q=0.8'},
 body: metodo === 'POST' ? corpo : undefined,
}).then(async r => ({http: r.status, corpo: await r.text(), urlFinal: r.url}));

export async function executar(raiz = '/dados/app/private/rpa/pje-transporte') {
 const {abrirChromeHonesto} = await import('../src/navegador-honesto.js');
 const sessoes = new Map();
 const filas = new Map();
 for (const d of ['pedidos', 'respostas']) await mkdir(join(raiz, d), {recursive: true, mode: 0o700});
 const limpar = async id => { const s = sessoes.get(id); if (s) { sessoes.delete(id); try { s.navegador.disconnect(); } catch {} await s.fechar(); } };

 const atender = async (p, nome) => {
  if (p.metodo === 'FECHAR') { await limpar(p.sessao); await atomico(join(raiz, 'respostas', nome), {fechado: true}); return; }
  let s = sessoes.get(p.sessao);
  if (!s) {
   if (sessoes.size >= SESSOES_MAX) throw Error('capacidade esgotada');
   const chrome = await abrirChromeHonesto('pje-' + new URL(p.url).hostname.split('.')[0]);
   const page = (await chrome.navegador.pages())[0] ?? await chrome.navegador.newPage();
   page.setDefaultTimeout(45000);
   if (PORTAIS[new URL(p.url).hostname]?.desafio) await page.evaluateOnNewDocument(ganchoTurnstile);
   s = {...chrome, page, origem: null, usada: Date.now()};
   if (ehFormularioTjpb(p.url)) s.lerFormulario = observarFormularioTjpb(page);
   sessoes.set(p.sessao, s);
  }
  s.usada = Date.now();
  const u = new URL(p.url);
  const page = s.page;
  let res;
  if (p.metodo === 'GET' && PORTAIS[u.hostname].post) {
   // 1º grau: GET é navegação de verdade (formulário novo a cada fatia, ficha aberta como aba).
   const r = await page.goto(p.url, {waitUntil: 'domcontentloaded', timeout: ehFormularioTjpb(p.url) ? 60000 : 45000});
   if (!r) throw Error('navegação sem resposta');
   if (PORTAIS[u.hostname].desafio && ehDesafio(await page.title().catch(() => ''))) {
    // Desafio do Cloudflare: devolve os parâmetros ao Laravel e segura a aba para o TOKEN.
    let params = null;
    for (let i = 0; i < 30 && !params; i++) { await dormir(500); params = await page.evaluate(() => window.__cfParams ?? null).catch(() => null); }
    if (!params) throw Error('desafio sem parâmetros do Turnstile');
    s.usada = Date.now();
    await atomico(join(raiz, 'respostas', nome), {desafio: {...params, url: p.url}});
    return;
   }
   res = {http: r.status(), corpo: await r.text(), urlFinal: page.url()};
  } else if (p.metodo === 'TOKEN') {
   // Token resolvido no Laravel: entrega pelo callback do desafio, espera a liberação e relê a página.
   await page.evaluate(t => window.__cfCallback(t), p.token);
   let liberou = false;
   for (let i = 0; i < 30 && !liberou; i++) { await dormir(1000); liberou = !ehDesafio(await page.title().catch(() => 'Um momento')); }
   if (!liberou) throw Error('o desafio não liberou com o token');
   if (ehFormularioTjpb(p.url)) {
    res = await s.lerFormulario();
   } else {
    const r = await page.goto(p.url, {waitUntil: 'domcontentloaded', timeout: 45000});
    if (!r || ehDesafio(await page.title().catch(() => ''))) throw Error('desafio voltou depois do token');
    res = {http: r.status(), corpo: await r.text(), urlFinal: page.url()};
   }
  } else if (p.metodo === 'POST' && ehPesquisa(p.url)) {
   // Pesquisa: campos na página e clique de mouse no botão, como um usuário. `fetch` em rajada
   // levou o Akamai a recusar a aba depois de ~3 pesquisas (15/11/2026).
   if (new URL(page.url()).hostname !== u.hostname || !ehPesquisa(page.url())) {
    const r = await page.goto(entradaDe(p.url), {waitUntil: 'domcontentloaded', timeout: 45000});
    if (!r || r.status() >= 400) throw Error('entrada recusada (HTTP ' + (r?.status() ?? '?') + ')');
   }
   await page.waitForFunction(paginaPronta, {timeout: 30000, polling: 500});
   const campos = camposDoCorpo(p.corpo);
   // Roteiro do usuário (o único medido enviando): rádio do tipo antes — o onclick dele limpa o campo —,
   // depois os valores, depois o clique no botão (rolado até a vista).
   const tipo = tipoDocumento(campos);
   if (tipo !== null) {
    const radios = await page.$$('input[name="tipoMascaraDocumento"]');
    if (!radios[tipo]) throw Error('rádio do tipo de documento ausente');
    await radios[tipo].click();
   }
   await page.evaluate(preencherFormulario, campos);
   const botao = await page.$('[name="fPP:searchProcessos"]');
   if (!botao) throw Error('botão de pesquisa ausente');
   // Abaixo da espera do Laravel (timeout do portal + 15 s), para a falha chegar como erro, não como silêncio.
   const espera = page.waitForResponse(r => r.request().method() === 'POST' && ehPesquisa(r.url()), {timeout: 60000});
   await botao.click();
   const r = await espera;
   res = {http: r.status(), corpo: await r.text(), urlFinal: r.url()};
  } else {
   // API JSON (2.x) e paginação da ficha: `fetch` na aba, que entrou pela página de entrada da origem.
   if (s.origem !== u.origin) {
    const r = await page.goto(entradaDe(p.url), {waitUntil: 'domcontentloaded', timeout: 45000});
    if (!r || r.status() >= 400) throw Error('entrada recusada (HTTP ' + (r?.status() ?? '?') + ')');
    // A SPA pode navegar sozinha logo depois de carregar (TJRN): deixar a rede assentar antes do fetch.
    await page.waitForNetworkIdle({idleTime: 800, timeout: 15000}).catch(() => {});
   }
   try {
    res = await page.evaluate(buscarNaAba, p.url, p.metodo, p.corpo ?? '', credenciaisDe(p.url));
   } catch (e) {
    if (!contextoDestruido(e)) throw e;
    await page.waitForNetworkIdle({idleTime: 800, timeout: 15000}).catch(() => {});
    res = await page.evaluate(buscarNaAba, p.url, p.metodo, p.corpo ?? '', credenciaisDe(p.url));
   }
  }
  s.origem = u.origin;
  if (new URL(res.urlFinal).hostname !== u.hostname) throw Error('redirecionamento fora da origem');
  // Recusa da borda (403 do Akamai) volta ao Laravel como resposta; o log é o que mostra o ritmo aceito.
  if (res.http >= 400) console.error(JSON.stringify({ts: new Date().toISOString(), host: u.hostname, metodo: p.metodo, caminho: u.pathname.replace(/;.*$/, ''), http: res.http}));
  s.usada = Date.now();
  await atomico(join(raiz, 'respostas', nome), {http: res.http, corpo: res.corpo});
 };

 let batimento = 0, encerrar = false;
 const parar = () => { encerrar = true; };
 process.once('SIGTERM', parar); process.once('SIGINT', parar);
 try {
  while (!encerrar) {
   if (Date.now() - batimento > 10000) {
    await atomico(join(raiz, 'status.json'), {ts: new Date().toISOString(), sessoes: sessoes.size, emAtendimento: filas.size});
    batimento = Date.now();
   }
   for (const [id, s] of sessoes) if (!filas.has(id) && Date.now() - s.usada > 300000) await limpar(id);
   const nomes = (await readdir(join(raiz, 'pedidos'))).filter(n => n.endsWith('.json')).sort();
   for (const nome of nomes) {
    const arq = join(raiz, 'pedidos', nome), em = arq + '.atendendo';
    try { await rename(arq, em); } catch { continue; }
    let p = null;
    try {
     p = validar(JSON.parse(await readFile(em, 'utf8')));
     if (p.id + '.json' !== nome || Math.abs(Date.now() / 1000 - p.criado_em) > 90) throw Error('pedido vencido');
    } catch (e) {
     await atomico(join(raiz, 'respostas', nome), {erro: 'Pedido recusado pela ponte PJe.', causa: String(e?.message || e).slice(0, 160)});
     await rm(em, {force: true});
     continue;
    }
    // Uma fila por sessão: os pedidos da mesma pesquisa saem em ordem; pesquisas diferentes em paralelo.
    const anterior = filas.get(p.sessao) ?? Promise.resolve();
    const atual = anterior.then(() => atender(p, nome)).catch(async e => {
     let diag = null;
     try {
      const pg = sessoes.get(p.sessao)?.page;
      if (pg) diag = {caminho: new URL(pg.url()).pathname.replace(/;.*$/, ''), titulo: (await pg.title()).slice(0, 80),
       globais: await pg.evaluate(() => ({A4J: typeof window.A4J, executarPesquisa: typeof window.executarPesquisa, fPP: !!document.getElementById('fPP')}))};
     } catch {}
     console.error(JSON.stringify({ts: new Date().toISOString(), host: (() => { try { return new URL(p.url).hostname; } catch { return null; } })(), metodo: p.metodo, causa: String(e?.message || e).slice(0, 200), diag}));
     await limpar(p.sessao);
     await atomico(join(raiz, 'respostas', nome), {erro: 'Navegador PJe indisponível ou origem não reconhecida.', causa: String(e?.message || e).slice(0, 160)});
    }).finally(async () => {
     await rm(em, {force: true});
     if (filas.get(p.sessao) === atual) filas.delete(p.sessao);
    });
    filas.set(p.sessao, atual);
   }
   // Respostas de quem desistiu não guardam indefinidamente conteúdo processual.
   for (const nome of await readdir(join(raiz, 'respostas'))) {
    const arq = join(raiz, 'respostas', nome);
    try { if (Date.now() - (await stat(arq)).mtimeMs > 120000) await rm(arq, {force: true}); } catch {}
   }
   await dormir(200);
  }
 } finally {
  process.removeListener('SIGTERM', parar); process.removeListener('SIGINT', parar);
  await Promise.allSettled([...filas.values()]);
  for (const id of [...sessoes.keys()]) await limpar(id);
  await rm(join(raiz, 'status.json'), {force: true});
 }
}

if (process.argv.includes('--executar')) await executar();
