/** Sonda local sem navegação. Chrome consentido nunca recebe conexão automática. */
import { readFile } from 'node:fs/promises';
import { join } from 'node:path';
import { processosDoPerfil } from './gestor.mjs';

export async function observarLocal(m, {
  processos = processosDoPerfil, ler = readFile, requisitar = fetch,
} = {}) {
  const lista = await processos(m.perfil);
  const estado = {
    processo: lista.length > 1 ? 'duplicado' : lista.length ? 'vivo' : 'ausente',
    duplicado: lista.length > 1, cdp: 'desconhecido',
    sessao: m.sessao === 'sem_login' ? 'nao_aplicavel' : 'desconhecida',
  };
  if (lista.length !== 1) return estado;
  if (m.cdp === 'consentido') return estado;
  try {
    const [raw, caminho] = (await ler(join(m.perfil, 'DevToolsActivePort'), 'utf8')).trim().split('\n');
    const porta = Number(raw);
    if (!Number.isInteger(porta) || porta < 1024 || porta > 65535
      || !/^\/devtools\/browser\/[a-zA-Z0-9-]+$/.test(caminho ?? '')) throw Error('Endpoint inválido');
    const r = await requisitar(`http://127.0.0.1:${porta}/json/version`, {
      redirect: 'error', signal: AbortSignal.timeout(2000),
    });
    const corpo = r.ok ? await r.json() : null;
    const ws = new URL(corpo?.webSocketDebuggerUrl ?? 'http://invalido');
    // Porta reciclada por outro perfil não é prova do Chrome esperado.
    estado.cdp = ws.protocol === 'ws:' && ['127.0.0.1', 'localhost'].includes(ws.hostname)
      && Number(ws.port) === porta && ws.pathname === caminho ? 'ok' : 'falha';
  } catch { estado.cdp = 'falha'; }
  return estado;
}
