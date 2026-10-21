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

/**
 * Relogin automático do gov.br (`govbr-relogar.mjs`, e-CNPJ + desafio resolvido na aba), ligado por
 * `--relogar jucees`. Motivo (medido 2026-10-05): a sessão da JUCEES tem TETO FIXO de ~16h41 desde
 * o login — ping não estende, então sem isto alguém abre o VNC a cada 16 h.
 *
 * Freios: no máximo 1 tentativa a cada 30 min e 12 por 24 h (~R$ 0,10 de grade por tentativa).
 * Uma recusa do gov.br não pode virar torneira de dinheiro nem martelar o Login Único.
 */
export const RELOGIN_INTERVALO_MS = 30 * 60000;
export const RELOGIN_MAXIMO_DIA = 12;
export const deveRelogar = (linhas, relogaveis, tentativas, agora) => {
  if (!linhas.some((l) => l.estado === 'CAIU' && relogaveis.includes(l.alvo))) return false;
  const recentes = tentativas.filter((t) => agora - t < 24 * 3600000);
  if (recentes.length >= RELOGIN_MAXIMO_DIA) return false;
  return recentes.every((t) => agora - t >= RELOGIN_INTERVALO_MS);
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
  }
  return por;
};

/**
 * Corpo do relato ao Laravel (`POST /api/rpa/juntas/sessao`): só estado e se reentrou — nunca URL,
 * cookie ou HTML. Quem decide avisar o operador é o Laravel (`JuntasSessaoVigia`).
 */
export const montarRelato = (linhas) => ({
  // Só o que `JuntasSessaoVigia::JUNTAS` conhece: o endpoint recusa o corpo INTEIRO
  // (422) se vier outra chave, e a vigilância de todos ficaria cega por causa de um alvo só.
  alvos: Object.fromEntries(linhas
    .filter((l) => ['sigfacil', 'portal-servicos', 'ccc', 'mte', 'pdpj'].includes(ALVOS[l.alvo]?.familia))
    .map((l) => [l.alvo, { estado: l.estado, reentrou: Boolean(l.reentrou) }])),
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

/** Visita UMA página de manutenção de um alvo e devolve o desfecho. */
const visitar = async (browser, alvo, url) => {
  if (browser.comPagina) return browser.comPagina(alvo, url,
    page => visitar({ newPage: async () => page }, alvo, url));
  const page = await browser.newPage();
  const tentativas = { broker: 0, entrada: 0, depois: 0 };
  let noGovbrDesde = null;
  let fim = 'INDEFINIDO';
  try {
    await page.goto(url, { waitUntil: 'domcontentloaded', timeout: 45000 }).catch(() => undefined);
    for (let i = 0; i < 30; i++) {
      await dormir(2000);
      const html = await comTeto(page.content(), 10000, '');
      const estado = classificar(alvo, { url: page.url(), html });
      noGovbrDesde = estado === 'GOVBR' ? (noGovbrDesde ?? Date.now()) : null;
      const passo = proximoPasso(alvo, estado, tentativas, noGovbrDesde ? Date.now() - noGovbrDesde : 0, hostDe(page.url()));
      if (passo.fim) { fim = passo.fim; break; }
      if (passo.ir) {
        tentativas[passo.ir] += 1;
        const destino = passo.ir === 'broker' ? linkBroker(html, page.url()) : alvo[passo.ir];
        await page.goto(destino, { waitUntil: 'domcontentloaded', timeout: 45000 }).catch(() => undefined);
      }
    }
    return { estado: fim, reentrou: fim === 'VIVO' && (tentativas.broker + tentativas.entrada) > 0, onde: caminhoSeguro(page.url()) };
  } finally {
    await comTeto(page.close().catch(() => undefined), 10000, undefined);
  }
};

/** Um alvo está VIVO só se TODAS as páginas dele estão; o primeiro desfecho ruim vence. */
const manterAlvo = async (browser, chave) => {
  const alvo = ALVOS[chave];
  let resultado = { estado: 'VIVO', reentrou: false, onde: '' };
  for (const url of alvo.manter) {
    const r = await comTeto(visitar(browser, alvo, url), 120000, { estado: 'TRAVADA', reentrou: false, onde: caminhoSeguro(url) });
    resultado = { estado: r.estado, reentrou: resultado.reentrou || r.reentrou, onde: r.onde };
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
        motivo: e.message === 'INTERVENCAO_HUMANA' ? 'PAUSA_OPERACIONAL' : (['CDP_TIMEOUT', 'CDP_NAVEGACAO'].includes(e.code) ? e.code : 'FALHA_TECNICA'),
        operacao: ['goto', 'content', 'lerUrl', 'avaliar', 'Page.navigate', 'Runtime.evaluate'].includes(e.operacao) ? e.operacao : null }))
      : { estado: 'SEM_CHROME', reentrou: false };
    const linha = { ts: new Date().toISOString(), alvo, ...resultado };
    linhas.push(linha);
    await registrar([linha]);
  }
  return linhas;
};

export const executar = async (argv) => {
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
  const relogaveis = String(argumento(argv, 'relogar', '') || '').split(',').filter(Boolean);
  const tentativasRelogin = [];

  // Inscreve todos antes da primeira visita: um alvo travado não esconde os seguintes.
  await relatar(chaves.map((alvo) => ({ alvo, estado: 'INICIANDO', reentrou: false })));
  const resumo = resumirManter(await lerMedicoes(dir));
  for (const alvo of chaves) resumo[alvo] = { ...resumo[alvo], estado: 'INICIANDO', ultimaLeitura: new Date().toISOString() };
  const persistir = async () => {
    const json = JSON.stringify(resumo, null, 2);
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
        falhaDesde: l.estado === 'VIVO' ? null : (anterior?.falhaDesde ?? l.ts),
        vivoDesde: l.estado === 'VIVO' ? (anterior?.vivoDesde ?? l.ts) : null };
    }
    await persistir();
    const relato = await relatar(linhas);
    console.log(`[manter] ${linhas.map((l) => `${l.alvo}=${l.estado}${l.reentrou ? '(reentrou)' : ''}`).join(' ')} · relato ${relato}`);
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

      if (deveRelogar(linhas, relogaveis, tentativasRelogin, Date.now())) {
        tentativasRelogin.push(Date.now());
        const alvoRelogin = linhas.find((l) => l.estado === 'CAIU' && relogaveis.includes(l.alvo)).alvo;
        const { relogar } = await import('./govbr-relogar.mjs');
        const r = await comTeto(relogar({ porta, alvo: alvoRelogin }).catch((e) => ({ ok: false, motivo: e.message })), 6 * 60000, { ok: false, motivo: 'teto de 6 min' });
        console.log(`[manter] relogin gov.br por ${alvoRelogin}: ${r.ok ? 'OK' : 'FALHOU'} (${r.motivo}${r.rodadas ? `, ${r.rodadas} rodadas` : ''})`);
        if (r.ok) {
          // O gov.br voltou: toda junta caída reentra pelo SSO (a JUCEMG também, enquanto ele viver).
          for (const l of linhas.filter((x) => x.estado === 'CAIU')) {
            Object.assign(l, { ts: new Date().toISOString(), ...(await manterAlvo(browser, l.alvo)), relogou: true });
            if (l.estado === 'VIVO') l.reentrou = true;
            await registrar([l]);
          }
        }
      }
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
