// Atendente do PDPJ (Portal de Serviços do CNJ): busca de processos por CPF/CNPJ com filtro por
// tribunal, pela sessão gov.br do Chrome `govbr-recuperacao` (display :90). Nasceu em 18/11/2026
// para ES, PI e RS, que não têm busca por documento no próprio tribunal.
//
// Contrato medido (docs/provedores/cnj/README.md, 16/11 e 18/11/2026, R$ 0):
//   GET /api/v2/processos?cpfCnpjParte=<doc>&tribunal=<JTR sem ponto>[&searchAfter=<cursor>]
//   200 → {total, numberOfElements, searchAfter[], content[100]} · 404 "Não foram encontrados
//   registros" = negativo real. Bearer do keycloak do portal, só em memória.
//
// Como pega o token sem anexar em aba alheia: abre ABA PRÓPRIA (`ownedPage`), registra um gancho
// que roda antes do Angular (`Page.addScriptToEvaluateOnNewDocument`) e carrega `/home`; o
// keycloak-js troca o código pelo token e o gancho lê o `access_token` da resposta. ~2 s, vale
// ~100 min. A busca roda DENTRO da aba (mesma origem, CORS do portal).
//
// A principal não reloga: quem mantém a sessão do :90 (e reloga pelo certificado) é o keep-alive
// `govbr-manter.mjs`. A reserva (`--instancia reserva`, Chrome :97) reloga a si mesma pelo freio.
// Sessão caída = status `ok:false`; o Laravel só tira a fonte do plano quando as DUAS caem.
//
// Fila de arquivos igual à do TJTO: Laravel grava `pedidos/<uuid>.json`, este processo responde em
// `respostas/<uuid>.json`; batimento em `status.json` (lido por `PdpjTransporte` e pelo religador).
import { mkdir, readFile, readdir, rename, rm, stat, writeFile } from 'node:fs/promises';
import { join } from 'node:path';

/**
 * Duas sessões gov.br, uma fila (19/11/2026). `principal` = Chrome :90 (`govbr-recuperacao`, relogado
 * pelo keep-alive `govbr-manter`); `reserva` = Chrome :97 (`pdpj-reserva`), que se reloga sozinho pelo
 * freio (`criarReloginComFreio`, grupo próprio). Cada instância tem perfil, estado e status próprios;
 * a fila `pedidos/` é a mesma, e quem pega um pedido é quem tem o PRÓPRIO batimento ok.
 */
export const INSTANCIAS = Object.freeze({
  principal: { perfil: '/estado/chromes/govbr-recuperacao/perfil', estado: '/estado/pdpj-atendente', status: 'status.json', relogaSozinha: true },
  reserva: { perfil: '/estado/chromes/pdpj-reserva/perfil', estado: '/estado/pdpj-atendente-reserva', status: 'status-reserva.json', relogaSozinha: true },
});

export const configInstancia = (argv = [], env = {}) => {
  const i = argv.indexOf('--instancia');
  const nome = i >= 0 ? String(argv[i + 1] ?? '') : 'principal';
  const base = INSTANCIAS[nome];
  if (!base) throw Error(`instância desconhecida: ${nome}`);
  return { nome, ...base, perfil: env.PDPJ_PERFIL || base.perfil, estado: env.PDPJ_ESTADO || base.estado };
};

const CONFIG = configInstancia(process.argv, process.env);
const PERFIL = CONFIG.perfil;
const RAIZ = process.env.PDPJ_RAIZ || '/dados/app/private/rpa/pdpj';
const ESTADO = CONFIG.estado;
const STATUS = CONFIG.status;
const PORTAL = 'https://portaldeservicos.pdpj.jus.br';
// Sonda de batimento no NOSSO CNPJ: `404` prova sessão viva sem tocar documento de terceiro.
// Controles da sonda (20/11/2026): o 503 do CNJ é POR TRIBUNAL — TJES, TJAM, TJRS e TJPI fora com
// TJPR, TJSP e TJMG no ar, medido com a sessão real. Sonda só no TJES derrubava o PDPJ inteiro; agora
// basta UM responder (200/404) para a sessão estar provada, e o 503 de um tribunal fica naquele pedido.
export const CONTROLES = Object.freeze([
  { documento: '63112970000107', jtr: '808' },
  { documento: '63112970000107', jtr: '826' },
  { documento: '63112970000107', jtr: '813' },
]);

/** Sonda os controles em ordem até um responder. Exceção (sessão caída, sem token) sobe ao chamador.
 *
 * 🔴 23/11/2026: o `503` é JSON da APLICAÇÃO do CNJ ("Serviço indisponível", com `correlationId`),
 * devolvido DEPOIS de aceitar o nosso Bearer: prova sessão viva, e o que caiu foi o serviço. Contado
 * como sessão morta, a instância parava de atender e a sonda gastava 3 pedidos a cada 2 min nas duas
 * sessões (até ~4 mil por dia, com 82% de `503` no dia 22). `503` sem esse corpo (HTML de
 * balanceador) não prova autenticação e segue para o próximo controle. */
export const sondarControles = async (buscar) => {
  let ultimo = null;
  for (const c of CONTROLES) {
    const r = await buscar(c);
    if (r?.http === 404 || r?.http === 200) return { ok: true, motivo: null };
    if (r?.http === 503 && r?.corpo && typeof r.corpo === 'object') return { ok: true, motivo: null, cnj: 'instavel' };
    ultimo = r?.http;
  }
  return { ok: false, motivo: `sonda respondeu ${ultimo}` };
};
/** 5 min (era 2): com o `503` contando como sessão viva, 1 pedido por batimento basta. Não mais
 *  espaçado que isso: a reserva só se mantém logada pelo batimento, e sessão caída custa relogin com captcha. */
export const BATIMENTO_MS = 300000;
/** O status.json prova o PROCESSO vivo e é regravado a cada minuto sem nova sonda: o Laravel
 *  (`batimento_max_s`) e o vigia dão o atendente por morto com o arquivo acima de 300 s. */
export const RENOVA_STATUS_MS = 60000;
export const statusRenovado = (anterior, agora = Date.now()) => (anterior ? { ...anterior, ts: new Date(agora).toISOString() } : null);

/** Linha do log de cada busca. Erro 5xx leva a mensagem e o `correlationId` do CNJ: sem eles, "quem
 *  respondeu o 503?" ficou sem resposta por 4 dias (19–23/11/2026). */
export const resumoBusca = (p, r, ms) => {
  const linha = { jtr: p.jtr, http: r?.http, total: r?.corpo?.total ?? null, ms };
  if (r?.http >= 500) {
    linha.erro = String(r?.corpo?.message ?? r?.bruto ?? '').slice(0, 120) || null;
    linha.cid = r?.corpo?.correlationId ?? null;
  }
  return linha;
};
const VENCIMENTO_PEDIDO_S = 100;

const dormir = (ms) => new Promise((r) => setTimeout(r, ms));
const log = (tipo, extra = {}) => console.error(JSON.stringify({ ts: new Date().toISOString(), tipo, ...extra }));

/** Gancho de documento: captura o token do keycloak do portal (resposta do `/token` ou header). */
export const GANCHO = `(() => { if (window.__pdpj) return; window.__pdpj = { tok: null };
  const pega = (v) => { if (v && /^bearer /i.test(v)) window.__pdpj.tok = v.slice(7); };
  const sh = XMLHttpRequest.prototype.setRequestHeader;
  XMLHttpRequest.prototype.setRequestHeader = function (k, v) { if (/^authorization$/i.test(k)) pega(v); return sh.apply(this, arguments); };
  const op = XMLHttpRequest.prototype.open;
  XMLHttpRequest.prototype.open = function (m, u) { const x = this;
    if (/openid-connect[/]token$/.test(String(u).split('?')[0])) x.addEventListener('load', () => { try { const j = JSON.parse(x.responseText); if (j.access_token) window.__pdpj.tok = j.access_token; } catch (e) {} });
    return op.apply(this, arguments); };
})()`;

/** Pedido do Laravel, validado antes de virar URL. Só BUSCAR existe. */
export const validarPedido = (p) => {
  if (!p || typeof p !== 'object' || p.acao !== 'BUSCAR') throw Error('pedido inválido');
  if (!/^[0-9a-f-]{36}$/.test(String(p.id))) throw Error('id inválido');
  if (!/^(\d{11}|\d{14})$/.test(String(p.documento))) throw Error('documento inválido');
  if (!/^\d{3}$/.test(String(p.jtr))) throw Error('tribunal inválido');
  if (p.searchAfter != null && !/^[\w.,:-]{1,400}$/.test(String(p.searchAfter))) throw Error('cursor inválido');
  if (!Number.isFinite(Number(p.criado_em))) throw Error('carimbo inválido');
  return p;
};

export const montarCaminho = ({ documento, jtr, searchAfter }) => {
  const q = new URLSearchParams({ cpfCnpjParte: String(documento), tribunal: String(jtr) });
  if (searchAfter) q.set('searchAfter', String(searchAfter));
  return `/api/v2/processos?${q}`;
};

/** Minutos até o `exp` do JWT; `-1` se ilegível. */
export const minutosRestantes = (jwt, agora = Date.now()) => {
  try {
    const corpo = JSON.parse(Buffer.from(String(jwt).split('.')[1], 'base64url').toString('utf8'));
    return Math.floor((corpo.exp * 1000 - agora) / 60000);
  } catch { return -1; }
};

/**
 * Estado da SESSÃO para o vigia (`JuntasSessaoVigia`, modo `sessao`): VIVA quando a sonda respondeu;
 * EXPIRADA quando o portal mandou para o SSO; SEM_CONEXAO quando nem o Chrome atendeu. 18/11/2026.
 */
export const estadoSessao = (ok, codigo) => (ok ? 'VIVA' : codigo === 'SESSAO_CAIDA' ? 'EXPIRADA' : codigo === 'SEM_CONEXAO' ? 'SEM_CONEXAO' : 'INDEFINIDO');

/** Só atende quem está de pé: com a própria sessão caída, deixa o pedido para a outra instância. */
export const podeAtender = (ultimoOk) => ultimoOk === true;

const atomico = async (arquivo, dados) => {
  await writeFile(`${arquivo}.tmp`, JSON.stringify(dados), { mode: 0o640 });
  await rename(`${arquivo}.tmp`, arquivo);
};

const executar = async () => {
  const { conectarPorPerfil } = await import('./cdp-browser-ws.mjs');
  for (const d of ['pedidos', 'respostas']) await mkdir(join(RAIZ, d), { recursive: true, mode: 0o750 });
  await mkdir(ESTADO, { recursive: true, mode: 0o700 });
  let parar = false;
  process.once('SIGTERM', () => { parar = true; });
  process.once('SIGINT', () => { parar = true; });

  let b = null;
  let q = null;
  let token = null;
  let ultimoBatimento = 0;
  let ultimoOk = false;
  let ultimoStatus = null;
  let ultimoStatusEm = 0;
  let relogin = null;
  if (CONFIG.relogaSozinha && process.env.RPA_RELOGIN_AUTOMATICO === '1' && process.env.TWOCAPTCHA_KEY) {
    const { criarReloginComFreio } = await import('./govbr-relogar-certificado.mjs');
    relogin = criarReloginComFreio({ dir: '/estado/govbr-manter', chave2c: process.env.TWOCAPTCHA_KEY, grupo: `pdpj-${CONFIG.nome}` });
  }

  const desligar = async () => { try { await q?.soltar?.(); } catch {} try { await b?.disconnect?.(); } catch {} b = null; q = null; token = null; };

  const conectar = async () => {
    b = await conectarPorPerfil({ perfil: PERFIL });
    q = await b.ownedPage(join(ESTADO, 'aba.json'));
    await q.aoAbrirDocumento(GANCHO);
    token = null;
  };

  const obterToken = async (forcar = false) => {
    if (!forcar && token && minutosRestantes(token) > 5) return token;
    await q.goto(`${PORTAL}/home`, { timeout: 45000 });
    for (let i = 0; i < 40; i++) {
      const t = await q.avaliar('window.__pdpj && window.__pdpj.tok').catch(() => null);
      if (t && minutosRestantes(t) > 1) { token = t; return token; }
      await dormir(500);
    }
    const onde = String(await q.avaliar('location.host').catch(() => '?'));
    throw Object.assign(Error(`sem token do portal (aba em ${onde})`), { code: /sso\./.test(onde) ? 'SESSAO_CAIDA' : 'SEM_TOKEN' });
  };

  const buscar = async (p, tentativa = 0) => {
    const t = await obterToken();
    const r = await q.avaliar(`(async () => {
      const resp = await fetch(${JSON.stringify(montarCaminho(p))}, { headers: { Accept: 'application/json', Authorization: 'Bearer ' + ${JSON.stringify(t)} }, signal: AbortSignal.timeout(45000) });
      const texto = await resp.text(); let corpo = null; try { corpo = JSON.parse(texto); } catch (e) {}
      return { http: resp.status, corpo, bruto: corpo ? null : texto.slice(0, 300) };
    })()`);
    if (r?.http === 401 && tentativa === 0) { await obterToken(true); return buscar(p, 1); }
    return r;
  };

  /** Sessão caída na reserva: segue o botão gov.br do Keycloak do portal e reloga pelo certificado,
   *  sob o freio (30 min por grupo, 6/dia, teto mensal compartilhado no livro). */
  const relogar = async () => {
    const { linkBroker } = await import('./govbr-encadear.mjs');
    await q.goto(`${PORTAL}/`, { timeout: 45000 }).catch(() => undefined);
    for (let i = 0; i < 30; i++) {
      await dormir(2000);
      const url = String(await q.avaliar('location.href').catch(() => ''));
      if (/sso\.acesso\.gov\.br\/login/.test(url)) {
        const r = await relogin(q, `PDPJ · ${CONFIG.nome}`, b);
        log('relogin', { ok: r.ok, rodadas: r.rodadas, motivo: r.motivo });
        token = null;
        return r.ok;
      }
      if (/sso\.cloud\.pje\.jus\.br/.test(url)) {
        const link = linkBroker(String(await q.avaliar('document.documentElement.outerHTML').catch(() => '')), url);
        if (link) await q.goto(link, { timeout: 45000 }).catch(() => undefined);
      } else if (/^https:\/\/portaldeservicos\.pdpj\.jus\.br\/home/.test(url)) { token = null; return true; }
    }
    log('relogin', { ok: false, motivo: 'não chegou ao Login Único' });
    return false;
  };

  const batimento = async () => {
    let ok = false;
    let motivo = null;
    let codigo = null;
    let cnj = null;
    try {
      ({ ok, motivo, cnj = null } = await sondarControles(buscar));
    } catch (e) { motivo = String(e.message).slice(0, 160); codigo = e.code ?? null; }
    ultimoStatus = { ts: new Date().toISOString(), instancia: CONFIG.nome, ok, sessao: estadoSessao(ok, codigo), motivo, cnj, token_min: token ? minutosRestantes(token) : null };
    await atomico(join(RAIZ, STATUS), ultimoStatus);
    ultimoStatusEm = Date.now();
    if (!ok) log('batimento', { motivo });
    else if (cnj) log('batimento', { motivo: 'CNJ 503, sessão viva' });
    ultimoOk = ok;
    if (!ok && codigo === 'SESSAO_CAIDA' && relogin) {
      if (await relogar().catch((e) => { log('relogin', { ok: false, motivo: String(e.message).slice(0, 160) }); return false; })) ultimoBatimento = 0;
    }
    return ok;
  };

  try {
    while (!parar) {
      try {
        if (!b?.isConnected?.()) { await desligar(); await conectar(); log('conectado'); ultimoBatimento = 0; }
        if (Date.now() - ultimoBatimento > BATIMENTO_MS) { ultimoBatimento = Date.now(); await batimento(); }
        else if (ultimoStatus && Date.now() - ultimoStatusEm > RENOVA_STATUS_MS) {
          await atomico(join(RAIZ, STATUS), statusRenovado(ultimoStatus));
          ultimoStatusEm = Date.now();
        }

        const fila = podeAtender(ultimoOk) ? await readdir(join(RAIZ, 'pedidos')) : [];
        for (const nome of fila.filter((n) => n.endsWith('.json')).sort()) {
          const arq = join(RAIZ, 'pedidos', nome);
          const em = `${arq}.atendendo`;
          try { await rename(arq, em); } catch { continue; }
          let p = null;
          try {
            p = validarPedido(JSON.parse(await readFile(em, 'utf8')));
            if (`${p.id}.json` !== nome || Math.abs(Date.now() / 1000 - p.criado_em) > VENCIMENTO_PEDIDO_S) throw Error('vencido');
            const t0 = Date.now();
            const r = await buscar(p);
            log('busca', resumoBusca(p, r, Date.now() - t0));
            await atomico(join(RAIZ, 'respostas', nome), r);
          } catch (e) {
            log('pedido_falhou', { motivo: String(e.message).slice(0, 160), codigo: e.code ?? null });
            await atomico(join(RAIZ, 'respostas', nome), { erro: 'PDPJ indisponível ou sessão expirada.', codigo: e.code ?? null });
          } finally { await rm(em, { force: true }); }
        }

        for (const nome of await readdir(join(RAIZ, 'respostas'))) {
          const p = join(RAIZ, 'respostas', nome);
          if (Date.now() - (await stat(p)).mtimeMs > 180000) await rm(p, { force: true });
        }
      } catch (e) {
        log('laco', { motivo: String(e.message).slice(0, 160), codigo: e.code ?? null });
        // Processo vivo sem alcançar o Chrome (morto ou "Permitir" pendente): o vigia lê SEM_CONEXAO
        // e avisa; apagar o arquivo deixava o painel mudo até o batimento envelhecer.
        ultimoOk = false;
        ultimoStatus = null; // a renovação nunca regrava um "ok" antigo por cima deste SEM_CONEXAO
        await atomico(join(RAIZ, STATUS), { ts: new Date().toISOString(), instancia: CONFIG.nome, ok: false, sessao: estadoSessao(false, 'SEM_CONEXAO'), motivo: String(e.message).slice(0, 160) }).catch(() => {});
        await desligar();
        // Cada conexão nova custa um "Permitir" (clicado pela máquina com o marcador de autonomia).
        await dormir(30000);
      }
      await dormir(400);
    }
  } finally {
    await rm(join(RAIZ, STATUS), { force: true });
    await desligar();
  }
};

if (process.argv.includes('--executar')) executar().catch((e) => { log('fatal', { motivo: String(e?.message ?? e) }); process.exit(1); });
