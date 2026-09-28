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
import { appendFile, mkdir, readFile, writeFile } from 'node:fs/promises';
import { join } from 'node:path';
import { ALVOS, caminhoSeguro, classificar, linkBroker, resolverAlvos } from './govbr-encadear.mjs';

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
  if (estado === 'BLOQUEADO' || estado === 'ERRO_REDE') return { fim: estado };
  if (estado === 'BROKER') return tentativas.broker < 1 ? { ir: 'broker' } : { fim: 'CAIU' };
  if (estado === 'LOGIN') return tentativas.entrada < 1 ? { ir: 'entrada' } : { fim: 'CAIU' };
  if (estado === 'GOVBR') return msNoGovbr >= ESPERA_GOVBR_MS ? { fim: 'CAIU' } : { esperar: true };
  if (estado === 'OUTRO' && alvo.depois && tentativas.depois < 1 && host === alvo.host) return { ir: 'depois' };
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
  }
  return por;
};

/**
 * Corpo do relato ao Laravel (`POST /api/rpa/juntas/sessao`): só estado e se reentrou — nunca URL,
 * cookie ou HTML. Quem decide avisar o operador é o Laravel (`JuntasSessaoVigia`).
 */
export const montarRelato = (linhas) => ({
  // Só o que `JuntasSessaoVigia::JUNTAS` conhece (juntas + `ccc` + `mte`): o endpoint recusa o corpo INTEIRO
  // (422) se vier outra chave, e a vigilância de todos ficaria cega por causa de um alvo só.
  alvos: Object.fromEntries(linhas
    .filter((l) => ['sigfacil', 'portal-servicos', 'ccc', 'mte'].includes(ALVOS[l.alvo]?.familia))
    .map((l) => [l.alvo, { estado: l.estado, reentrou: Boolean(l.reentrou) }])),
});

// Rede do compose: o rpa-1 resolve `app`. Token é o mesmo RPA_TOKEN que o Laravel usa para chamar o RPA.
const relatar = async (linhas) => {
  const token = process.env.RPA_TOKEN;
  if (!token) return 'sem RPA_TOKEN';
  try {
    const r = await fetch(process.env.JUNTAS_RELATO_URL ?? 'http://app/api/rpa/juntas/sessao', {
      method: 'POST',
      headers: { authorization: `Bearer ${token}`, 'content-type': 'application/json', accept: 'application/json' },
      body: JSON.stringify(montarRelato(linhas)),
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

const carregarPuppeteer = async () => {
  const { createRequire } = await import('node:module');
  const { pathToFileURL } = await import('node:url');
  return (await import(pathToFileURL(createRequire('/app/package.json').resolve('puppeteer-core')).href)).default;
};

/** Visita UMA página de manutenção de um alvo e devolve o desfecho. */
const visitar = async (browser, alvo, url) => {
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

export const executar = async (argv) => {
  const porta = Number(argumento(argv, 'porta'));
  if (!Number.isInteger(porta) || porta < 1024 || porta > 65535) throw new Error('--porta CDP inválida');
  const chaves = alvosManteveis(argumento(argv, 'alvos'));
  const intervaloMs = Math.max(2, Math.min(60, Number(argumento(argv, 'intervalo', 5)) || 5)) * 60000;
  const dir = argumento(argv, 'saida', '/estado/govbr-manter');
  await mkdir(dir, { recursive: true });
  const puppeteer = await carregarPuppeteer();

  for (;;) {
    let browser;
    const linhas = [];
    try {
      browser = await comTeto(puppeteer.connect({ browserURL: `http://127.0.0.1:${porta}`, defaultViewport: null, protocolTimeout: 60000 }), 30000, null);
      if (!browser) throw new Error('sem chrome');
      for (const chave of chaves) linhas.push({ ts: new Date().toISOString(), alvo: chave, ...(await manterAlvo(browser, chave)) });
    } catch {
      // Chrome do login morreu (restart do rpa-1, fechar): não há mais sessão para manter.
      for (const chave of chaves) linhas.push({ ts: new Date().toISOString(), alvo: chave, estado: 'SEM_CHROME', reentrou: false });
    } finally {
      await comTeto(Promise.resolve(browser?.disconnect()).catch(() => undefined), 10000, undefined);
    }
    await appendFile(join(dir, 'medicoes.jsonl'), linhas.map((l) => JSON.stringify(l)).join('\n') + '\n');
    // Estado corrente legível sem varrer o histórico: é o que um alerta vai ler.
    await writeFile(join(dir, 'status.json'), JSON.stringify(resumirManter(await lerMedicoes(dir)), null, 2));
    const relato = await relatar(linhas);
    console.log(`[manter] ${linhas.map((l) => `${l.alvo}=${l.estado}${l.reentrou ? '(reentrou)' : ''}`).join(' ')} · relato ${relato}`);
    if (linhas.every((l) => l.estado === 'SEM_CHROME')) return 3;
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
