/**
 * Keep-alive das sessões das JUNTAS abertas pelo login humano + encadeamento.
 *
 * Por que existe (medido 2026-09-23): a sessão do gov.br morre em ~90 min e ping não a renova
 * (playbook §1.1.3). O que sobrevive é a sessão da APLICAÇÃO mantida viva por conta própria — é o
 * que segura TJSP/TJSC há dias. Este script faz para as juntas o que `tjsp-eproc:sessao-manter` faz
 * para o eproc, só que pelo navegador: as juntas não foram medidas para keep-alive por HTTP puro, e
 * a do MG tem Keycloak no meio, que o navegador resolve sozinho.
 *
 * A cada `--intervalo` min, para cada junta, abre aba própria no Chrome do login humano e visita as
 * páginas de `ALVOS[x].manter`. Se a aplicação pediu login de novo mas a sessão do Keycloak/SSO da
 * JUNTA ainda vale, reentra sozinha (broker do Keycloak ou entrada do alvo) — foi o que a JUCEMG fez
 * em 2026-09-23 depois de ~20 min ociosa. Se só o gov.br resolveria, registra CAIU: é login humano.
 *
 * NUNCA toca a tela do gov.br, nem o eproc (que tem keep-alive HTTP próprio e jar importado).
 * Não grava cookie nem query string. Catálogo e classificador vêm do `govbr-encadear.mjs` — as duas
 * ferramentas não podem divergir sobre o que é "autenticado".
 *
 * Roda no `rpa-1` a partir de `/estado/govbr-manter/` (os dois .mjs lado a lado). Normalmente via
 * `login-humano-vnc.sh manter`. Uso direto:
 *   node /estado/govbr-manter/manter.mjs --manter --porta PORTA_CDP --alvos jucees,jucemg [--intervalo 5]
 *   node /estado/govbr-manter/manter.mjs --resumo
 */
import { appendFile, mkdir, readFile, readdir, rename, writeFile } from 'node:fs/promises';
import { join } from 'node:path';
import { ALVOS, caminhoSeguro, classificar, linkBroker, resolverAlvos, hostDoAlvo } from './govbr-encadear.mjs';

// Quanto esperar parado no gov.br antes de concluir que o SSO não vai completar sozinho.
const ESPERA_GOVBR_MS = 15000;

/** Alvos que este script mantém: só os que declaram `manter`. Eproc tem keep-alive próprio. */
export const alvosManteveis = (texto) => {
  const chaves = resolverAlvos(texto);
  const fora = chaves.filter((c) => !Array.isArray(ALVOS[c].manter));
  if (fora.length) {
    throw new Error(`sem keep-alive por navegador: ${fora.join(', ')} (eproc usa tjsp-eproc:sessao-manter)`);
  }
  return chaves;
};

/**
 * Decide o próximo passo de uma visita. Puro, para ser testável.
 * `tentativas` conta quantas vezes já seguimos broker/entrada/depois NESTA visita — cada saída de
 * reentrada vale uma vez, senão um Keycloak que devolve para si mesmo vira laço.
 * @returns {{fim: string}|{ir: 'broker'|'entrada'|'depois'}|{esperar: true}}
 */
export const proximoPasso = (alvo, estado, tentativas, msNoGovbr, host = '') => {
  if (estado === 'AUTENTICADO') return { fim: 'VIVO' };
  if (['BLOQUEADO', 'ERRO_REDE', 'ACESSO_RECUSADO'].includes(estado)) return { fim: estado };
  if (estado === 'BROKER') return tentativas.broker < 1 ? { ir: 'broker' } : { fim: 'CAIU' };
  if (estado === 'LOGIN') return tentativas.entrada < 1 ? { ir: 'entrada' } : { fim: 'CAIU' };
  if (estado === 'GOVBR') return msNoGovbr >= ESPERA_GOVBR_MS ? { fim: 'CAIU' } : { esperar: true };
  if (estado === 'OUTRO' && alvo.depois && tentativas.depois < 1 && hostDoAlvo(alvo, host)) return { ir: 'depois' };
  return { esperar: true };
};

/** Último estado de cada junta, desde quando está viva sem cair, e quantas reentradas fez. */
export const resumirManter = (medicoes) => {
  const por = {};
  for (const m of medicoes) {
    const r = (por[m.alvo] ??= { estado: null, ultimaLeitura: null, vivoDesde: null, reentradas: 0, leituras: 0 });
    r.leituras += 1;
    r.estado = m.estado;
    r.ultimaLeitura = m.ts;
    if (m.reentrou) r.reentradas += 1;
    r.vivoDesde = m.estado === 'VIVO' ? (r.vivoDesde ?? m.ts) : null;
    // O histórico é a autoridade também após reinício: não iniciar outro incidente
    // quando a falha só mudou de erro técnico para pausa humana.
    r.falhaDesde = m.estado === 'VIVO' ? null : (r.falhaDesde ?? m.ts);
  }
  return por;
};

// O histórico é preservado, mas alvos migrados para outro perfil não publicam
// mais estado por este produtor, inclusive após reinício ou cache:clear.
export const resumoDosAlvos = (resumo, chaves) => Object.fromEntries(
  chaves.filter(chave => Object.hasOwn(resumo, chave)).map(chave => [chave, resumo[chave]])
);

/**
 * Corpo do relato ao Laravel (`POST /api/rpa/juntas/sessao`): só estado e se reentrou — nunca URL,
 * cookie ou HTML. Quem decide avisar o operador é o Laravel (`JuntasSessaoVigia`).
 */
export const montarRelato = (linhas) => ({
  // Só o que `JuntasSessaoVigia::JUNTAS` conhece: o endpoint recusa o corpo INTEIRO
  // (422) se vier outra chave, e a vigilância de todos ficaria cega por causa de um alvo só.
  alvos: Object.fromEntries(linhas
    .filter((l) => ['sigfacil', 'portal-servicos', 'ccc', 'mte', 'pdpj'].includes(ALVOS[l.alvo]?.familia))
    // Pausa é detalhe local da infraestrutura; o contrato HTTP existente aceita
    // INDEFINIDO para falha técnica, sem afirmar expiração da autenticação.
    .map((l) => [l.alvo, { estado: l.estado === 'AGUARDANDO_INTERVENCAO_HUMANA' ? 'INDEFINIDO' : l.estado, reentrou: Boolean(l.reentrou) }])),
});

// Rede do compose: o rpa-1 resolve `app`. Token é o mesmo RPA_TOKEN que o Laravel usa para chamar o RPA.
const relatar = async (linhas) => {
  const token = process.env.RPA_TOKEN;
  if (!token) return 'sem RPA_TOKEN';
  const corpo = montarRelato(linhas);
  if (!Object.keys(corpo.alvos).length) return 'sem alvos vigiados';
  try {
    const r = await fetch(process.env.JUNTAS_RELATO_URL ?? 'http://app/api/rpa/juntas/sessao', {
      method: 'POST',
      headers: { authorization: `Bearer ${token}`, 'content-type': 'application/json', accept: 'application/json' },
      body: JSON.stringify(corpo),
      signal: AbortSignal.timeout(15000),
    });
    return r.ok ? 'ok' : `HTTP ${r.status}`;
  } catch {
    // Laravel fora não pode parar o keep-alive: o silêncio vira aviso pelo `rpa:juntas-vigiar`.
    return 'falhou';
  }
};

const argumento = (argv, nome, padrao = null) => {
  const i = argv.indexOf(`--${nome}`);
  return i >= 0 && argv[i + 1] !== undefined ? argv[i + 1] : padrao;
};
const dormir = (ms) => new Promise((r) => setTimeout(r, ms));
const comTeto = (promessa, ms, reserva) => Promise.race([promessa, new Promise((r) => { setTimeout(() => r(reserva), ms).unref?.(); })]);
const hostDe = (url) => { try { return new URL(url).hostname; } catch { return ''; } };

/** DevToolsActivePort pode sobreviver ao Chrome. Nunca conectar numa porta reciclada de outra conta. */
export const perfilTemChrome = async (perfil, proc = '/proc') => {
  for (const pid of await readdir(proc)) {
    if (!/^\d+$/.test(pid)) continue;
    const argv = (await readFile(join(proc, pid, 'cmdline'), 'utf8').catch(() => '')).split('\0');
    if (/(google-chrome|\/chrome)$/.test(argv[0] ?? '')
      && argv.includes(`--user-data-dir=${perfil}`)
      && !argv.some(a => a.startsWith('--type='))) return true;
  }
  return false;
};

/**
 * Relogin automático pelo certificado, ligado por `RPA_RELOGIN_AUTOMATICO=1` (Felipe, 17/11/2026:
 * "dar um jeito de fazer sozinho, sem eu precisar intervir" — revê a política de 20/10/2026).
 * `null` = desligado, e o alvo que cai no gov.br segue esperando humano como antes.
 * Roda na aba da própria visita, dentro da lease: nenhuma conexão nova, nenhum clique humano.
 */
let reloginAutomatico = null;
export const definirRelogin = (f) => { reloginAutomatico = f; };

/** Visita UMA página de manutenção de um alvo e devolve o desfecho. */
const visitar = async (browser, alvo, url) => {
  if (browser.comPagina) return browser.comPagina(alvo, url,
    page => visitar({ newPage: async () => page }, alvo, url));
  const page = await browser.newPage();
  const tentativas = { broker: 0, entrada: 0, depois: 0 };
  let noGovbrDesde = null;
  let fim = 'INDEFINIDO';
  let relogin = null;
  try {
    await page.goto(url, { waitUntil: 'domcontentloaded', timeout: 45000 }).catch(() => undefined);
    for (let i = 0; i < 30; i++) {
      await dormir(2000);
      const html = await comTeto(page.content(), 10000, '');
      const estado = classificar(alvo, { url: page.url(), html });
      noGovbrDesde = estado === 'GOVBR' ? (noGovbrDesde ?? Date.now()) : null;
      // Parou na tela do Login Único: uma tentativa por visita, e só com as peças da lease.
      if (estado === 'GOVBR' && reloginAutomatico && !relogin && page.clicarPonto && Date.now() - noGovbrDesde >= 6000) {
        relogin = await reloginAutomatico(page, alvo.rotulo ?? alvo.host)
          .catch((e) => { if (e.code === 'CDP_TIMEOUT') throw e; return { ok: false, motivo: String(e.message).slice(0, 120) }; });
        console.log(`[manter] relogin ${alvo.host}: ${relogin.ok ? 'ACEITO' : 'RECUSADO'} · rodadas ${relogin.rodadas ?? 0} · R$ ${(relogin.custoEstimadoBrl ?? 0).toFixed(2)} · ${relogin.motivo ?? ''}`);
        if (relogin.ok) { noGovbrDesde = null; continue; }
      }
      const passo = proximoPasso(alvo, estado, tentativas, noGovbrDesde ? Date.now() - noGovbrDesde : 0, hostDe(page.url()));
      if (passo.fim) { fim = passo.fim; break; }
      if (passo.ir) {
        tentativas[passo.ir] += 1;
        const destino = passo.ir === 'broker' ? linkBroker(html, page.url()) : alvo[passo.ir];
        await page.goto(destino, { waitUntil: 'domcontentloaded', timeout: 45000 }).catch(() => undefined);
      }
    }
    const abas = page.resumoAbas ? await page.resumoAbas().catch(() => null) : null;
    return { estado: fim, reentrou: fim === 'VIVO' && (tentativas.broker + tentativas.entrada) > 0,
      ...(relogin ? { relogin: relogin.ok ? 'ACEITO' : 'RECUSADO' } : {}),
      onde: caminhoSeguro(page.url()), ...(abas ? { abas } : {}) };
  } finally {
    await comTeto(page.close().catch(() => undefined), 10000, undefined);
  }
};

/** Um alvo está VIVO só se TODAS as páginas dele estão; o primeiro desfecho ruim vence. */
const manterAlvo = async (browser, chave) => {
  const alvo = ALVOS[chave];
  let resultado = { estado: 'VIVO', reentrou: false, onde: '' };
  for (const url of alvo.manter) {
    // A primeira visita inclui até3min de consentimento humano; não abandoná-la
    // aos2min enquanto o núcleo ainda aguarda o operador e conserva o lease.
    // Com relogin ligado a visita pode incluir até 6 rodadas de desafio (~40 s cada).
    const tetoVisita = reloginAutomatico ? 600000 : browser.comPagina && process.env.RPA_INFRA_CONSENTIDO === '1' ? 300000 : 120000;
    const r = await comTeto(visitar(browser, alvo, url), tetoVisita, { estado: 'TRAVADA', reentrou: false, onde: caminhoSeguro(url) });
    resultado = { estado: r.estado, reentrou: resultado.reentrou || r.reentrou, onde: r.onde,
      ...(r.relogin ? { relogin: r.relogin } : {}),
      ...(r.abas ? { abas: r.abas } : {}) };
    if (r.estado !== 'VIVO') break;
  }
  return resultado;
};

/** Uma visita com erro não mascara outros alvos; ausência de Chrome também produz sinais. */
export const manterRodada = async (browser, chaves, registrar, medir = manterAlvo) => {
  const linhas = [];
  for (const alvo of chaves) {
    const resultado = browser
      ? await medir(browser, alvo).catch(e => ({ estado: e.message === 'INTERVENCAO_HUMANA' ? 'AGUARDANDO_INTERVENCAO_HUMANA' : 'INDEFINIDO', reentrou: false,
        motivo: e.message === 'INTERVENCAO_HUMANA' ? 'PAUSA_OPERACIONAL'
          // Falta um clique em "Permitir", não é defeito: o sinal precisa dizer qual das duas.
          : e.code === 'CDP_CONSENTIMENTO' ? 'CONSENTIMENTO_PENDENTE'
            : (['CDP_TIMEOUT', 'CDP_NAVEGACAO'].includes(e.code) ? e.code : 'FALHA_TECNICA'),
        operacao: ['goto', 'content', 'lerUrl', 'avaliar', 'Page.navigate', 'Runtime.evaluate'].includes(e.operacao) ? e.operacao : null }))
      : { estado: 'SEM_CHROME', reentrou: false };
    const linha = { ts: new Date().toISOString(), alvo, ...resultado };
    linhas.push(linha);
    await registrar([linha]);
  }
  return linhas;
};

export const executar = async (argv) => {
  // Relogin por solver (2Captcha) desativado desde 20/10/2026: alvo que cai espera login humano.
  if (argumento(argv, 'relogar')) throw new Error('Relogin gov.br por solver desativado; use autenticação humana.');
  let porta = Number(argumento(argv, 'porta'));
  if (!Number.isInteger(porta) || porta < 1024 || porta > 65535) throw new Error('--porta CDP inválida');
  const chaves = alvosManteveis(argumento(argv, 'alvos'));
  const intervaloMs = Math.max(2, Math.min(60, Number(argumento(argv, 'intervalo', 5)) || 5)) * 60000;
  const dir = argumento(argv, 'saida', '/estado/govbr-manter');
  await mkdir(dir, { recursive: true });
  const statusCompartilhado = argumento(argv, 'status-compartilhado', '/dados/app/private/rpa/govbr-manter/status.json');
  await mkdir(join(statusCompartilhado, '..'), { recursive: true });
  // CDP cru, não Puppeteer: `puppeteer.connect` trava no Chrome 153 (ver `cdp-cru.mjs`).
  const { conectar } = await import('./cdp-cru.mjs');
  const ponte = process.env.RPA_INFRA_CATALOGO
    ? (await import('../infra-sessoes/infra/manutencao.mjs')).criarPonteManutencao({
      catalogo: process.env.RPA_INFRA_CATALOGO, instancia: process.env.RPA_INFRA_INSTANCIA || 'govbr-recuperacao',
      agruparPorOrigem: process.env.RPA_INFRA_CONSENTIDO === '1',
      consentimentoMs: process.env.RPA_INFRA_CONSENTIDO === '1' ? 180000 : 20000,
    }) : null;

  if (process.env.RPA_RELOGIN_AUTOMATICO === '1' && process.env.TWOCAPTCHA_KEY) {
    const { criarReloginComFreio } = await import('./govbr-relogar-certificado.mjs');
    definirRelogin(criarReloginComFreio({ dir, chave2c: process.env.TWOCAPTCHA_KEY, grupo: process.env.RPA_INFRA_INSTANCIA || 'govbr-recuperacao' }));
    console.log('[manter] relogin automático pelo certificado LIGADO (freio: 1 a cada 30 min, 6 por dia, teto de gasto no livro)');
  }

  // Inscreve todos antes da primeira visita: um alvo travado não esconde os seguintes.
  await relatar(chaves.map((alvo) => ({ alvo, estado: 'INICIANDO', reentrou: false })));
  const resumo = resumirManter(await lerMedicoes(dir));
  for (const alvo of chaves) resumo[alvo] = { ...resumo[alvo], estado: 'INICIANDO', ultimaLeitura: new Date().toISOString() };
  const persistir = async () => {
    const json = JSON.stringify(resumoDosAlvos(resumo, chaves), null, 2);
    await writeFile(join(dir, 'status.json'), json);
    // Não expõe URL, cookie, token ou HTML. O Laravel pode reconstruir o monitor sem cache.
    await writeFile(statusCompartilhado + '.tmp', json, { mode: 0o640 });
    await rename(statusCompartilhado + '.tmp', statusCompartilhado);
    const heartbeat = join(dir, 'batimento.json');
    await writeFile(heartbeat + '.tmp', JSON.stringify({ ts: new Date().toISOString(), pid: process.pid }), { mode: 0o640 });
    await rename(heartbeat + '.tmp', heartbeat);
  };
  await persistir();
  const registrar = async (linhas) => {
    await appendFile(join(dir, 'medicoes.jsonl'), linhas.map((l) => JSON.stringify(l)).join('\n') + '\n');
    for (const l of linhas) {
      const anterior = resumo[l.alvo];
      const atual = resumirManter([l])[l.alvo];
      resumo[l.alvo] = { ...atual, motivo: l.motivo ?? null, operacao: l.operacao ?? null, leituras: (anterior?.leituras ?? 0) + 1,
        reentradas: (anterior?.reentradas ?? 0) + (l.reentrou ? 1 : 0),
        abas: l.abas ?? anterior?.abas ?? null,
        falhaDesde: l.estado === 'VIVO' ? null : (anterior?.falhaDesde ?? l.ts),
        vivoDesde: l.estado === 'VIVO' ? (anterior?.vivoDesde ?? l.ts) : null };
    }
    await persistir();
    const relato = await relatar(linhas);
    const abas = linhas.map((l) => l.abas?.total).filter((n) => Number.isInteger(n)).pop();
    console.log(`[manter] ${linhas.map((l) => `${l.alvo}=${l.estado}${l.reentrou ? '(reentrou)' : ''}`).join(' ')}`
      + `${abas === undefined ? '' : ` · abas ${abas}`} · relato ${relato}`);
  };

  for (;;) {
    let browser;
    const linhas = [];
    try {
      // O perfil pode ganhar outra porta após intervenção humana; não reinicia o Chrome.
      const perfil = argumento(argv, 'perfil');
      if (perfil) {
        const ativa = Number((await readFile(join(perfil, 'DevToolsActivePort'), 'utf8').catch(() => '')).split('\n')[0]);
        if (Number.isInteger(ativa) && ativa >= 1024 && ativa <= 65535) porta = ativa;
      }
      browser = perfil && !await perfilTemChrome(perfil)
        ? null : (ponte ?? await comTeto(conectar({ porta }).catch(() => null), 30000, null));
      linhas.push(...await manterRodada(browser, chaves, registrar));
    } finally {
      await comTeto(Promise.resolve(browser?.disconnect()).catch(() => undefined), 10000, undefined);
    }
    // Continua observando e relendo a porta. O vigia avisa; só o humano decide reabrir o Chrome.
    await dormir(intervaloMs);
  }
};

const lerMedicoes = async (dir) => {
  try {
    return (await readFile(join(dir, 'medicoes.jsonl'), 'utf8')).split('\n').filter(Boolean).map((l) => JSON.parse(l));
  } catch {
    return [];
  }
};

if (process.argv.includes('--manter')) {
  executar(process.argv).then((c) => { process.exitCode = c; }, (e) => {
    console.error(`[manter] ${e.message}`);
    process.exitCode = 2;
  });
} else if (process.argv.includes('--resumo')) {
  lerMedicoes(argumento(process.argv, 'saida', '/estado/govbr-manter'))
    .then((m) => console.log(JSON.stringify(resumirManter(m), null, 2)));
}
