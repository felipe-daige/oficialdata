/**
 * Turnstile pago do DF, aprovado por Felipe em 21/12/2026.
 *
 * Desde 17/12/2026 o widget responde 600010 ao Chrome honesto do CJF, mesmo sem a guarda CDP
 * (sondagem de 21/12). Só depois que a verificação nativa falha o robô compra UM token
 * TurnstileTaskProxyless e o entrega ao callback que o próprio app registrou no `turnstile.render`.
 * O POST continua saindo do botão nativo e passando pela guarda de um envio.
 */
import { appendFile, readFile } from 'node:fs/promises';
import { dirname, join } from 'node:path';

export const SITEKEY_DF = '0x4AAAAAAAaOvnbOLak1uio1';
// Mesmo valor de ENTRADA_DF (ato.mjs), repetido para não criar import circular.
export const ENTRADA_TURNSTILE_DF = 'https://ww1.receita.fazenda.df.gov.br/cidadao/certidoes/Certidao';
// Prova de 21/12/2026: o 2Captcha cobrou US$ 0,0075 pela tarefa. A reserva cobre com folga.
export const RESERVA_TURNSTILE_DF_USD = 0.01;

// Instalado antes da navegação. Não pode criar `window.turnstile`: o api.js testa
// `"turnstile" in window` e, se existir, não carrega (medido 21/12/2026). O gancho embrulha o
// `onloadTurnstileCallback` do app e, só durante essa chamada, entrega um `turnstile` cujo
// `render` guarda o callback e os parâmetros. O objeto original não é alterado.
export const GANCHO_TURNSTILE_DF = `(() => {
  const nome = 'onloadTurnstileCallback';
  let doApp;
  const embrulhar = t => {
    const render = (el, o) => {
      try {
        (window.__dfTurnstile = window.__dfTurnstile || []).push({ callback: o && o.callback,
          action: (o && o.action) || null, cdata: (o && o.cData) || null, sitekey: (o && o.sitekey) || null });
      } catch (e) {}
      return t.render(el, o);
    };
    return new Proxy({}, {
      get: (_, k) => { if (k === 'render') return render; const x = t[k]; return typeof x === 'function' ? x.bind(t) : x; },
      has: (_, k) => k in t,
    });
  };
  const aoCarregar = function () {
    const t = window.turnstile, antes = Object.getOwnPropertyDescriptor(window, 'turnstile');
    let trocou = false;
    if (t && typeof t.render === 'function' && antes && antes.configurable) {
      try { Object.defineProperty(window, 'turnstile', { value: embrulhar(t), configurable: true, writable: true, enumerable: true }); trocou = true; } catch (e) {}
    }
    try { return doApp.apply(this, arguments); }
    finally { if (trocou) { try { Object.defineProperty(window, 'turnstile', antes); } catch (e) {} } }
  };
  Object.defineProperty(window, nome, { configurable: true, enumerable: true,
    get: () => (typeof doApp === 'function' ? aoCarregar : doApp), set: v => { doApp = v; } });
})();`;

/** Uma tarefa por chamada, sem retry de createTask. Nunca recebe CNPJ, cookies ou corpo da página. */
export function criarSolverTurnstileDf({ chave, fetchImpl = fetch, dormir = ms => new Promise(r => setTimeout(r, ms)),
  agora = Date.now, esperaMs = 60000 } = {}) {
  if (typeof chave !== 'string' || chave.length < 16) throw Error('SOLVER_DF_NAO_CONFIGURADO');
  const api = async (rota, dados) => {
    const r = await fetchImpl('https://api.2captcha.com/' + rota, { method: 'POST', redirect: 'error',
      headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ clientKey: chave, ...dados }),
      signal: AbortSignal.timeout(15000) });
    if (!r.ok) throw Error('SOLVER_DF_HTTP');
    return r.json();
  };
  return async ({ url, sitekey, action = null, cdata = null }) => {
    if (typeof url !== 'string' || !url.startsWith('https://') || sitekey !== SITEKEY_DF) throw Error('TAREFA_DF_INVALIDA');
    const task = { type: 'TurnstileTaskProxyless', websiteURL: url, websiteKey: sitekey,
      ...(typeof action === 'string' && action ? { action } : {}), ...(typeof cdata === 'string' && cdata ? { data: cdata } : {}) };
    const criada = await api('createTask', { task });
    if (!criada?.taskId || criada.errorId) return { token: null, custo_usd: null, codigo: criada?.errorCode ?? 'TAREFA_DF_RECUSADA' };
    let r;
    const fim = agora() + esperaMs;
    while (agora() < fim) {
      await dormir(3000);
      // Tarefa criada já é paga: resposta ilegível no meio da espera não perde a tarefa.
      try { r = await api('getTaskResult', { taskId: criada.taskId }); } catch { r = undefined; continue; }
      if (r?.errorId || r?.status === 'ready') break;
    }
    const token = !r?.errorId && r?.status === 'ready' && typeof r.solution?.token === 'string' && r.solution.token.length > 20
      && r.solution.token.length < 4096 ? r.solution.token : null;
    return { token, custo_usd: typeof r?.cost === 'string' && /^\d+(?:\.\d+)?$/.test(r.cost) ? r.cost : null,
      codigo: token ? null : r?.errorCode ?? (r?.status === 'ready' ? 'TOKEN_DF_INVALIDO' : 'TAREFA_DF_SEM_RESPOSTA') };
  };
}

/** Livro mensal: reserva o pior caso antes de criar a tarefa, e a linha fica mesmo se o processo cair. */
export function criarOrcamentoTurnstileDf({ livro, tetoUsd = 1, reservaUsd = RESERVA_TURNSTILE_DF_USD,
  agora = () => Date.now(), ler = readFile, anexar = appendFile }) {
  return async () => {
    const mes = new Date(agora() - 3 * 3600000).toISOString().slice(0, 7);
    const linhas = (await ler(livro, 'utf8').catch(() => '')).split('\n').filter(Boolean)
      .map(l => { try { return JSON.parse(l); } catch { return {}; } });
    const gasto = linhas.filter(l => l.mes === mes).reduce((t, l) => t + (Number(l.reserva_usd) || 0), 0);
    if (gasto + reservaUsd > tetoUsd + 1e-9) return false;
    await anexar(livro, JSON.stringify({ mes, ts: new Date(agora()).toISOString(), reserva_usd: reservaUsd }) + '\n', { mode: 0o600 });
    return true;
  };
}

/** Compõe orçamento e solver. Sem chave no ambiente, o DF segue só com a verificação nativa. */
export function turnstilePagoDoAmbiente(base, env = process.env) {
  const chave = env.RPA_SEFAZ_DF_TURNSTILE_CHAVE;
  if (typeof chave !== 'string' || chave.length < 16) return undefined;
  const solver = criarSolverTurnstileDf({ chave });
  const reservar = criarOrcamentoTurnstileDf({ livro: join(dirname(base), 'turnstile-livro.jsonl'),
    tetoUsd: Number(env.RPA_SEFAZ_DF_TETO_USD_MES) || 1 });
  return async dados => (await reservar() ? solver(dados) : { token: null, custo_usd: null, codigo: 'TETO_DF_ESGOTADO' });
}
