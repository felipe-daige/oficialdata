/** Monitor passivo: conexão + DOM já carregado. Nunca renova login ou emite. */
import { pathToFileURL } from 'node:url';
import { appendFile, mkdir, readFile } from 'node:fs/promises';
import { join } from 'node:path';
import { amostrarOrigens } from './saude-origens.mjs';

const estados = new Set(['CONEXAO_EXISTENTE', 'AGUARDANDO_HUMANO', 'PREPARANDO',
  'AGUARDANDO_CONSENTIMENTO', 'CONFERIR_ATO_ANTERIOR', 'SEM_SESSAO']);
const estadosPe = new Set(['SEM_PROVA_FUNCIONAL', 'CARREGANDO', 'CONTA_RECONHECIDA',
  'FORMULARIO_PORTAL_NEGATIVA', 'FORMULARIO_GPF', 'GCC_NAO_EQUIVALE_GPF',
  'AGUARDANDO_LOGIN_HUMANO', 'AGUARDANDO_CADASTRO_HUMANO', 'ERRO_APLICACAO',
  'ERRO_RETORNO_LOGOUT', 'ERRO_AUTENTICACAO']);

export function resumirManutencaoSp(e, agoraMs = Date.now()) {
  const t = Date.parse(e?.observado_em ?? '');
  if (!Number.isFinite(t)) return { estado: 'SEM_MANTENEDOR_CONFIGURADO', autenticacao_atual: 'NAO_CONFIRMADA' };
  const recente = t <= agoraMs + 60000 && agoraMs - t <= 900000;
  const estados = ['APLICACAO_ATIVA', 'AGUARDANDO_INTERVENCAO_HUMANA', 'VERIFICACAO_INDETERMINADA', 'ADIADO_ATENDENTE', 'ADIADO_IDENTIDADE_OU_ATO'];
  const estado = estados.includes(e.estado) ? e.estado : 'INDETERMINADO';
  return { estado: recente ? estado : 'BATIMENTO_ANTIGO_OU_RELOGIO', observado_em: new Date(t).toISOString(),
    idade_segundos: Math.max(0, Math.floor((agoraMs - t) / 1000)), pausado: e.pausado === true,
    autenticacao_atual: recente && estado === 'APLICACAO_ATIVA' ? 'GET_AUTENTICADO_OBSERVADO' : 'NAO_CONFIRMADA',
    nivel_prova: 'FORMULARIO_SEM_EMISSAO', renovacao_continua: 'EM_MEDICAO' };
}

const lerManutencaoSp = async () => { try { return JSON.parse(await readFile('/estado/sefaz-sp/manter/estado.json', 'utf8')); } catch { return null; } };

export async function amostrar({ token, fetchImpl = fetch, coletaOrigens = amostrarOrigens, coletaManutencaoSp = lerManutencaoSp } = {}) {
  if (typeof token !== 'string' || token.length < 16) throw Error('TOKEN_INTERNO_AUSENTE');
  const headers = { Authorization: `Bearer ${token}` };
  const ler = async (path, method) => {
    try {
      const r = await fetchImpl('http://127.0.0.1:3018' + path,
        { method, headers, signal: AbortSignal.timeout(20000) });
      return r.ok ? await r.json() : {};
    } catch { return {}; }
  };
  const tecnico = await ler('/estado', 'GET');
  const pe = await ler('/sefaz-pe/sondar', 'POST');
  const origens = await coletaOrigens({ token, fetchImpl });
  const manutencao = resumirManutencaoSp(await coletaManutencaoSp());
  return { observado_em: new Date().toISOString(), emissao: false,
    navegacao_solicitada: false, prova_autenticacao_servidor: false,
    gate_aberto: false, revisao: /^[a-f0-9]{8}-[a-f0-9]{12}$/.test(tecnico.revisao ?? '')
      ? tecnico.revisao : 'DESCONHECIDA',
    sp: { conexao: estados.has(tecnico.sp?.estado) ? tecnico.sp.estado : 'INDETERMINADA',
      ocupado: tecnico.sp?.ocupado === true, autenticacao: 'NAO_MEDIDA_POR_ESTA_SONDA', manutencao_aplicacao: manutencao },
    pe: { conexao: estados.has(tecnico.pe?.estado) ? tecnico.pe.estado : 'INDETERMINADA',
      ocupado: tecnico.pe?.ocupado === true,
      dom: (pe.estados ?? []).map(e => e.estado).filter(e => estadosPe.has(e)) },
    ap: { sessao: 'DESCARTAVEL_POR_PEDIDO', autenticacao: 'NAO_SE_APLICA' }, origens };
}

export async function monitorar({ token, diretorio, amostras = 7, intervaloMs = 300000,
  coleta = amostrar, esperar = ms => new Promise(r => setTimeout(r, ms)) } = {}) {
  if (!Number.isInteger(amostras) || amostras < 1 || amostras > 13
    || !Number.isInteger(intervaloMs) || intervaloMs < 60000 || intervaloMs > 3600000
    || !diretorio?.startsWith('/estado/sefaz-estaduais/evidencias/')) throw Error('MONITOR_INVALIDO');
  await mkdir(diretorio, { recursive: true, mode: 0o700 });
  const arquivo = join(diretorio, 'monitor-passivo.jsonl');
  for (let i = 0; i < amostras; i++) {
    if (i) await esperar(intervaloMs);
    await appendFile(arquivo, JSON.stringify(await coleta({ token })) + '\n', { mode: 0o600 });
  }
  return { amostras, arquivo, emissao: false };
}

if (process.argv[1] && import.meta.url === pathToFileURL(process.argv[1]).href) {
  monitorar({ token: process.env.RPA_TOKEN,
    diretorio: process.env.RPA_ESTADUAIS_MONITOR_DIR }).then(r => console.log(JSON.stringify(r)))
    .catch(() => { console.error('MONITOR_PASSIVO_INTERROMPIDO');process.exitCode = 2; });
}
