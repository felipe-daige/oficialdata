/** Uma entrada desde a origem; CPF/captcha humanos, A1 nativo possível, zero emissão. */
import { readFile, open } from 'node:fs/promises';
import { createHash, createCipheriv, randomBytes } from 'node:crypto';
import { createRequire } from 'node:module';
import { comChromeDedicadoSp } from '../src/sefaz-sp/dedicado.mjs';
import { janelaExperimentoSp } from '../src/sefaz-sp/experimento.mjs';
import { EMISSOR_SP } from '../src/sefaz-sp/manter.mjs';
import { sondarBrowserSp, pedidoPermitidoNaSonda } from '../src/sefaz-sp/sonda.mjs';
import { criarClienteCertificadoGovbrSp } from '../src/sefaz-sp/certificado-govbr.mjs';
import { criarLimitesTransacaoSp, operadorVncConectadoSp, cookiesTransacaoSp, autorizarEtapaTransacaoSp, observarFormularioNativoSp, padroesIntercepcaoPassivaSp, podeContinuarCertificadoSp, classificarPedidoGovbrSp, interpretarRetornoQrSp } from '../src/sefaz-sp/transacao-nova.mjs';
import { lerCertificadoPublicoSe, conferirTlsCertificadoSe } from '../src/sefaz-se/certificado.mjs';
import { metadadosPedidoCaptchaSp, respostaCaptchaSp, snapshotSessaoGovSp, metadadosHeadersGovSp, metadadosRetornoGovSp, compararContinuidadeGovSp } from '../src/sefaz-sp/diagnostico-captcha.mjs';
const base = process.argv[2], prefixo = process.argv[3];
const somenteGovbr = process.argv.includes('--somente-autenticacao-govbr');
const passivoGovbr = process.argv.includes('--observacao-passiva-govbr');
const enviarCpfNativo = process.argv.includes('--enviar-cpf-nativo');
const etapaPermitida = () => autorizarEtapaTransacaoSp(janelaExperimentoSp(), somenteGovbr);
if (!process.argv.includes('--uma-transacao-sem-emissao') || !/^transacao-nova-\d{8}-\d{4}$/.test(prefixo) || !etapaPermitida().autenticar) throw Error('ESCOPO_OU_JANELA');
const key = createHash('sha256').update('sefaz-sp-transacao-v1:' + base + ':' + process.env.RPA_TOKEN).digest();let seq = 0;
async function salvar(nome, dados) { const f = await open(base + '/' + nome, 'wx', 0o600);try { await f.writeFile(JSON.stringify(dados));await f.sync(); } finally { await f.close(); } }
async function reg(tipo, dados) { const iv = randomBytes(12), c = createCipheriv('aes-256-gcm', key, iv), b = Buffer.concat([c.update(JSON.stringify(dados)), c.final()]);await salvar(prefixo + '-' + (++seq) + '-' + tipo + '.enc', { iv: iv.toString('base64'), tag: c.getAuthTag().toString('base64'), bytes: b.toString('base64') }); }
await comChromeDedicadoSp({ base, conectar: async url => {
  // Abas antigas ficam preservadas e fora desta conexão; só alvos criados depois entram.
  let novos = false;const b = await createRequire('/app/package.json')('puppeteer-core').connect({ browserURL: url, defaultViewport: null, protocolTimeout: 12000, targetFilter: () => novos });novos = true;return b;
}, executar: async browser => {
  console.log('SP_AGUARDANDO_CONEXAO_VNC_ANTES_DE_CRIAR_TRANSACAO');
  const ateOperador = Date.now() + 120000;
  while (!operadorVncConectadoSp(await readFile('/proc/net/tcp', 'utf8'))) {
    if (Date.now() >= ateOperador || !etapaPermitida().autenticar) throw Error('SEM_OPERADOR_VNC_NA_JANELA_SEM_ENTRADA');
    await new Promise(r => setTimeout(r, 500));
  }
  const certificado = await lerCertificadoPublicoSe(process.env.RPA_A1_PFX, process.env.RPA_A1_SENHA, { legado: true });
  await conferirTlsCertificadoSe(process.env.RPA_A1_PFX, process.env.RPA_A1_SENHA);
  await salvar(prefixo + '-reserva.json', { iniciado_em: new Date().toISOString(), somente_govbr: somenteGovbr, govbr_sem_interceptacao: passivoGovbr,
    limite_humano_nao_guarda_govbr: passivoGovbr, entrada_max: 1, identificacao_max: 1, captcha_confirmacao_max: 1, certificado_max: 1, emissoes: 0, solver: 0 });
  const page = await browser.newPage(), cdp = await page.createCDPSession(), pendentes = new Set(), urls = new Map(), pedidos = new Map(), extras = new Map();
  const limites = criarLimitesTransacaoSp();let falhas = 0, terminal, snapshot, clicouCpf = false, clicouCert = false, hcaptcha, gov, pedidoEnviado, govPosts = 0, operacaoEnviada, inicio = Date.now();
  const guardar = p => { pendentes.add(p);p.catch(() => falhas++).finally(() => pendentes.delete(p)); };
  const registrarExtra = async (id, p) => {
    const url = urls.get(id);
    if (!url) { if (extras.size < 200) extras.set(id, p);return; }
    await reg('COOKIES_PEDIDO', { id, url, cookies: cookiesTransacaoSp(p.associatedCookies), observado_em: new Date().toISOString() });
    if (url.startsWith('https://sso.acesso.gov.br/login')) {
      const headers = metadadosHeadersGovSp(url, p.headers, p.associatedCookies);
      await reg('CONTINUIDADE', { id, ...headers, ...compararContinuidadeGovSp(snapshot, pedidos.get(url) ?? {}, headers) });
    }
  };
  const cliente = criarClienteCertificadoGovbrSp({ certificado, pfx: process.env.RPA_A1_PFX, senha: process.env.RPA_A1_SENHA, registrar: reg });
  for (const tipo of ['requestWillBeSent', 'requestWillBeSentExtraInfo', 'responseReceived', 'responseReceivedExtraInfo', 'loadingFailed']) cdp.on('Network.' + tipo, p => {
    guardar((async () => {
      if (tipo === 'requestWillBeSent') {
        urls.set(p.requestId, p.request.url);
        if (extras.has(p.requestId)) { const x = extras.get(p.requestId);extras.delete(p.requestId);await registrarExtra(p.requestId, x); }
        if (p.redirectResponse) await reg('REDIRECT', { id: p.requestId, origem: p.redirectResponse.url, http: p.redirectResponse.status, destino: p.request.url, metodo: p.request.method, ...metadadosRetornoGovSp(p.redirectResponse.headers) });
        await reg('PEDIDO', { id: p.requestId, url: p.request.url, metodo: p.request.method, instante_monotonico: p.timestamp, wallTime: p.wallTime,
          ...(p.request.method === 'POST' && p.request.url.startsWith('https://sso.acesso.gov.br/login') ? { formulario_observado_rede: observarFormularioNativoSp(p.request.url, p.request.postData, snapshot) } : {}) });
      }
      if (tipo === 'requestWillBeSentExtraInfo') {
        await registrarExtra(p.requestId, p);
      }
      if (tipo === 'responseReceived') await reg('HTTP', { id: p.requestId, url: p.response.url, http: p.response.status, ...metadadosRetornoGovSp(p.response.headers) });
      if (tipo === 'responseReceivedExtraInfo') await reg('HTTP_EXTRA', { id: p.requestId, http: p.statusCode, ...metadadosRetornoGovSp(p.headers) });
      if (tipo === 'loadingFailed') await reg('FALHA_TRANSPORTE', { id: p.requestId, erro: p.errorText, abortado: p.canceled });
    })());
  });
  await cdp.send('Network.enable');
  if (passivoGovbr) {
    // Nenhum Fetch/abort/continue em gov.br ou hCaptcha. Só emissor e delegaçãoA1 são guardados.
    await cdp.send('Fetch.enable', { patterns: padroesIntercepcaoPassivaSp() });
    cdp.on('Fetch.requestPaused', e => guardar((async () => {
      const q = e.request;
      try {
        if (new URL(q.url).hostname === 'certificado.sso.acesso.gov.br' && q.method === 'POST') {
          limites.permitir(q.url, q.method, q.postData, q.headers);
          const r = await cliente({ url: q.url, metodo: q.method, corpo: q.postData, headers: q.headers });
          const headers = Object.entries(r.headers).flatMap(([name, value]) => (Array.isArray(value) ? value : [value]).map(value => ({ name, value: String(value) })));
          await cdp.send('Fetch.fulfillRequest', { requestId: e.requestId, responseCode: r.http, responseHeaders: headers, body: r.bytes.toString('base64') });
        } else await cdp.send(pedidoPermitidoNaSonda(q.url, q.method) ? 'Fetch.continueRequest' : 'Fetch.failRequest', { requestId: e.requestId,
          ...(!pedidoPermitidoNaSonda(q.url, q.method) ? { errorReason: 'Aborted' } : {}) });
      } catch (err) { terminal = 'GUARDA_CERTIFICADO_OU_EMISSOR';await reg('ERRO_GUARDA', { mensagem: err.message });await cdp.send('Fetch.failRequest', { requestId: e.requestId, errorReason: 'Aborted' }).catch(() => {}); }
    })()));
    page.on('request', q => {
      if (q.method() !== 'POST' || !q.url().startsWith('https://sso.acesso.gov.br/login')) return;
      const tipo = classificarPedidoGovbrSp(q.url(), q.method(), q.postData());
      if (tipo === 'QR_AUXILIAR') { guardar(reg('QR_AUXILIAR', { operacao: new URL(q.url()).searchParams.get('operation'), instante: Date.now() }));return; }
      govPosts++;const r = observarFormularioNativoSp(q.url(), q.postData(), snapshot);
      pedidoEnviado = r.pedido;operacaoEnviada = r.operacao_nativa;pedidos.set(q.url(), r.pedido);guardar(reg('FORMULARIO_PASSIVO', { ...r, tipo }));
      if (govPosts > 1) terminal = 'MAIS_DE_UMA_SUBMISSAO_OBSERVADA_SEM_REPETICAO_AUTOMATICA';
    });
  } else {
  await page.setRequestInterception(true);
  page.on('request', q => guardar((async () => {
    try {
      if (q.method() === 'POST' && q.url().startsWith('https://sso.acesso.gov.br/login')) {
        // Registra inclusive operação recusada/corpo indisponível, antes de aplicar a guarda.
        guardar(reg('METADADOS_ANTES_GUARDA', { ...observarFormularioNativoSp(q.url(), q.postData(), snapshot),
          metodo: q.method(), content_type: q.headers()['content-type'] ?? null }));
      }
      const acao = limites.permitir(q.url(), q.method(), q.postData(), q.headers());
      if (q.method() === 'POST' && q.url().startsWith('https://sso.acesso.gov.br/login')) {
        const r = observarFormularioNativoSp(q.url(), q.postData(), snapshot);
        pedidoEnviado = r.pedido;pedidos.set(q.url(), r.pedido);guardar(reg('FORMULARIO_NATIVO', r));
      }
      if (acao === 'CERTIFICADO') { const r = await cliente({ url: q.url(), metodo: q.method(), corpo: q.postData(), headers: q.headers() });await q.respond({ status: r.http, headers: r.headers, body: r.bytes }); }
      else if (acao === 'CONTINUAR') await q.continue();else { await reg('BLOQUEIO', { url: q.url(), metodo: q.method() });await q.abort(); }
    } catch (e) { terminal = 'GUARDA_INTERROMPEU';await reg('ERRO_GUARDA', { mensagem: e.message });await q.abort().catch(() => {}); }
  })()));
  }
  page.on('response', r => guardar((async () => {
    if (classificarPedidoGovbrSp(r.url(), r.request().method(), r.request().postData()) === 'QR_AUXILIAR') {
      await reg('QR_AUXILIAR_RETORNO', { ...interpretarRetornoQrSp(r.status(), await r.text().catch(() => '')), operacao: new URL(r.url()).searchParams.get('operation') });return;
    }
    const u = new URL(r.url()), etapa = u.hostname === 'sso.acesso.gov.br' && u.pathname === '/login' && (r.request().method() === 'POST' || r.request().redirectChain().some(q => q.method() === 'POST')) ? 'CONSUMO_GOVBR'
      : ['api.hcaptcha.com', 'hcaptcha.com'].includes(u.hostname) && u.pathname.startsWith('/checkcaptcha/') ? 'VALIDACAO_HCAPTCHA' : null;
    if (!etapa) return;const corpo = await r.text().catch(() => '');const a = respostaCaptchaSp(etapa, r.status(), corpo);await reg('RETORNO_PAREADO', a);
    if (etapa === 'VALIDACAO_HCAPTCHA') hcaptcha = a;else gov = { ...a, pedido: pedidos.get(r.url()) };
    // Códigos em scripts/HTML200 não comprovam exibição de erro; DOMvisível é conferido abaixo.
    if (a.erros_govbr?.length && r.status() >= 400 || a.aprovado === false) terminal = 'RECUSA_NA_TRANSACAO_NOVA';
  })()));
  try {
    await page.goto(EMISSOR_SP, { waitUntil: 'domcontentloaded', timeout: 40000 });
    await page.waitForFunction(() => location.hostname === 'sso.acesso.gov.br' && location.pathname === '/login' || !!document.querySelector('#formEmitir #tipoDocumento'), { timeout: 15000 });
    const antes = await page.evaluate(() => ({ url: location.href, csrf: document.querySelector('input[name="_csrf"]')?.value, erros: [...new Set((document.body?.innerText ?? '').match(/ERL\d{7}/g) ?? [])] }));
    if (antes.erros.length) { terminal = 'ERRO_ANTES_DA_CONFIRMACAO';await reg('ERRO_ENTRADA', antes); }
    else { snapshot = snapshotSessaoGovSp({ ...antes, cookies: await browser.defaultBrowserContext().cookies() });await reg('SNAPSHOT_INICIAL', snapshot);await page.bringToFront();console.log('SP_TRANSACAO_NOVA_PRONTA_CPF_CONTINUAR_UMA_CONFIRMACAO'); }
    while (!terminal && Date.now() - inicio < 10 * 60000 && etapaPermitida().autenticar) {
      await new Promise(r => setTimeout(r, 500));
      const d = await page.evaluate(() => ({ url: location.href, csrf: document.querySelector('input[name="_csrf"]')?.value, erros: [...new Set((document.body?.innerText ?? '').match(/ERL\d{7}/g) ?? [])], senha: !!document.querySelector('input[type=password]'), cert: !!document.querySelector('#login-certificate'), formulario: !!document.querySelector('#formEmitir #tipoDocumento'), sair: [...document.querySelectorAll('button')].some(b => b.innerText.trim() === 'Sair'), humano: /verifica.{0,20}duas etapas|segundo fator/i.test(document.body?.innerText ?? '') || !!document.querySelector('#confirmationFormId'), cpf_pronto: (() => {
        const input=document.querySelector('input[name="accountId"]'), botao=document.querySelector('#enter-account-id'), qr=document.querySelector('#modal-qrcode');
        return location.hostname==='sso.acesso.gov.br' && /^\d{11}$/.test((input?.value??'').replace(/\D/g,'')) && input.getBoundingClientRect().width>0
          && !!botao && !botao.disabled && botao.getBoundingClientRect().width>0 && !(qr && qr.getBoundingClientRect().height>0 && getComputedStyle(qr).display!=='none');
      })() })).catch(() => null);
      if (!d) continue;
      if (d.url.startsWith('https://sso.acesso.gov.br/login') && d.csrf) {
        // Snapshot DOM da leitura periódica anterior ao envio, sem bloquear a requisição.
        snapshot = { ...snapshot, csrf_sha256: createHash('sha256').update(d.csrf).digest('hex'),
          authorization_sha256: createHash('sha256').update(new URL(d.url).searchParams.get('authorization_id') ?? '').digest('hex'), observado_em: new Date().toISOString() };
      }
      if (d.erros.length) { await reg('ERRO_DOM', d);terminal = 'RECUSA_NA_TRANSACAO_NOVA'; }
      else if (enviarCpfNativo && d.cpf_pronto && !clicouCpf && govPosts === 0) {
        clicouCpf = true;await reg('CPF_CONTINUAR_RESERVADO', { cliques_max: 1, identificador_em_claro: false, instante: new Date().toISOString() });
        await page.click('#enter-account-id');console.log('SP_CPF_CONTINUAR_ACIONADO_UMA_VEZ_AGUARDAR_CAPTCHA');
      }
      else if (d.formulario && d.sair) {
        if (!etapaPermitida().conferirSideb) terminal = 'RETORNO_SIDEB_FORA_JANELA_SEM_VALIDAR_EMISSOR';
        else { const r = await sondarBrowserSp(browser);await reg('VALIDACAO_SIDEB', r);terminal = r.estado === 'FORMULARIO_AUTENTICADO' ? 'SIDEB_CONFIRMADO_APOS_EXPERIMENTO' : 'SIDEB_SEM_CONFIRMACAO'; }
      }
      else if (d.humano) terminal = 'INTERVENCAO_SEGURANCA_NECESSARIA';
      else if (d.senha && (passivoGovbr ? govPosts === 1 : limites.estado().identificacoes === 1)) {
        if (podeContinuarCertificadoSp({ senha: d.senha, certificado: d.cert, operacao: passivoGovbr ? operacaoEnviada : pedidoEnviado?.operacao,
          envios: passivoGovbr ? govPosts : limites.estado().identificacoes, jaClicou: clicouCert })) { clicouCert = true;await reg('CONTINUACAO_CERTIFICADO', { nativo: true });await page.click('#login-certificate'); }
        else if (!d.cert) terminal = 'IDENTIFICACAO_AVANCOU_CERTIFICADO_NAO_OFERECIDO_NESTA_TELA';
      }
    }
  } catch (e) { terminal = 'INDETERMINADO_SEM_REPETICAO';await reg('FALHA', { nome: e.name, mensagem: e.message }); }
  finally {
    await Promise.race([Promise.allSettled([...pendentes]), new Promise(r => setTimeout(r, 3000))]);
    await reg('FINAL', { url: page.url(), html: await page.content().catch(() => null) });
    if (passivoGovbr) await cdp.send('Fetch.disable').catch(() => {});else await page.setRequestInterception(false).catch(() => {});
    await cdp.detach().catch(() => {});
    await salvar(prefixo + '-resultado.json', { estado: terminal ?? 'TEMPO_OU_JANELA_ENCERRADOS', somente_govbr: somenteGovbr, govbr_sem_interceptacao: passivoGovbr,
      gov_posts_observados: passivoGovbr ? govPosts : undefined, ...limites.estado(), hcaptcha_aprovado: hcaptcha?.aprovado, token_pareado: hcaptcha?.token_sha256 && pedidoEnviado?.captcha_sha256 ? hcaptcha.token_sha256 === pedidoEnviado.captcha_sha256 : null, falhas_captura: falhas, emissoes: 0, solver: 0, custo_externo_reais: 0, concluido_em: new Date().toISOString() });
    console.log('SP_TRANSACAO_FINALIZADA_SEM_REPETICAO');
  }
} });
