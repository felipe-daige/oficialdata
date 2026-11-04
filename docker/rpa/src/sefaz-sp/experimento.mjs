/** Um experimento explícito; não limpa a pausa do mantenedor e nunca autentica ou emite. */
import { readFile, mkdir, open } from 'node:fs/promises';
import { pathToFileURL } from 'node:url';
import { comExclusaoSp } from './exclusao.mjs';
import { conectarCdpManterSp, manterAplicacaoSp } from './manter.mjs';
import { processoSpConfere } from './servico.mjs';
export function janelaExperimentoSp(agora = new Date()) {
  const partes = new Intl.DateTimeFormat('en-US', { timeZone: 'America/Sao_Paulo', weekday: 'short', hour: '2-digit', hourCycle: 'h23' }).formatToParts(agora);
  const dia = partes.find(p => p.type === 'weekday')?.value, hora = Number(partes.find(p => p.type === 'hour')?.value);
  return !['Sat', 'Sun'].includes(dia) && hora >= 6 && hora < 21;
}
export function planoExperimentoSp() {
  return { hipotese: 'Distinguir credencial local não enviada, recusa SIDEB e impossibilidade de reuso pelo SSO nativo',
    operacao: 'Uma entrada regular protegida em dia útil 06h–21h BRT, sem login ou emissão; cadeia HTTP e atributos por camada',
    criterio: 'Formulário autenticado requer freshHTTP200, rota SIDEB, formulário e Sair; login final identifica camada terminal sem provar TTL ou política de login periódico',
    complemento_humano: 'Somente se a entrada terminar no login: preparar captura e uma autenticação humana em janela útil; observar por até95min em intervalos5min, sem emissão, interrompendo na primeira perda e uma única reentrada nativa',
    distingue: ['Chrome/PID/cookies locais preservados', 'nomes e bloqueios dos cookies enviados', 'SIDEB e redirecionamentos SSO por ordem', 'Set-Cookie por atributos, sem valores', 'POST auxiliar bloqueado pela guarda'],
    nao_conclui: ['TTL exato a partir de intervalo de observação', 'autonomia24/7 com uma janela útil', 'renovação só pela presença de Set-Cookie', 'inatividade versus limite fixo sem sinal servidor ou experimento comparativo'],
    maximo_entradas: 1, maximo_emissoes: 0, login_automatico: false, pausa_mantenedor_preservada: true };
}
export async function executarExperimentoSp({ agora = () => new Date(), conferir, executar }) {
  if (!janelaExperimentoSp(agora())) return { estado: 'AGUARDANDO_JANELA_BRT', emissao: false, rede: false };
  if (!await conferir()) return { estado: 'ADIADO_IDENTIDADE_OU_ATO', emissao: false, rede: false };
  return { ...await executar(), emissao: false, pausa_mantenedor_preservada: true };
}
async function main() {
  if (!process.argv.includes('--sondar-uma-vez')) { console.log(JSON.stringify(planoExperimentoSp(), null, 2));return; }
  const { config } = await import('../config.js');
  const dir = '/estado/sefaz-sp/experimento-20261104', pid = 2193895, ticks = '80983903';
  await mkdir(dir, { recursive: true, mode: 0o700 });
  const salvar = async (n, v) => { const f = await open(dir + '/' + n, 'wx', 0o600);try { await f.writeFile(JSON.stringify(v, null, 2));await f.sync(); } finally { await f.close(); } };
  const estado = async () => {
    const r = await fetch('http://127.0.0.1:3018/estado', { headers: { Authorization: `Bearer ${config.token}` }, signal: AbortSignal.timeout(3000) });
    if (!r.ok) throw Error('ATENDENTE_SEM_RESPOSTA');return r.json();
  };
  const conferir = async () => {
    const e = await estado();if (e.sp?.ocupado || e.sp?.estado !== 'CONEXAO_EXISTENTE') return false;
    const args = (await readFile('/proc/' + pid + '/cmdline', 'utf8')).split('\0');
    const inicio = (await readFile('/proc/' + pid + '/stat', 'utf8')).split(') ')[1].split(' ')[19];
    try { await readFile('/estado/sefaz-sp/atos/ato-a-conferir.json');return false; } catch (e) { if (e.code !== 'ENOENT') throw e; }
    return inicio === ticks && processoSpConfere(args, '/estado/chromes/sefaz-sp-isolado-20261102/perfil', '9346');
  };
  const r = await comExclusaoSp(() => executarExperimentoSp({ conferir, executar: async () => {
    // Reserva durável impede repetir o experimento por retry/reinício da unidade.
    await salvar('reserva.json', { iniciado_em: new Date().toISOString(), plano: planoExperimentoSp() });
    if (!await conferir()) return { estado: 'ADIADO_EMISSOR_MUDOU', rede: false };
    let cdp, pagina;
    try {
      cdp = await conectarCdpManterSp();
      const r = await manterAplicacaoSp({ cdp, pagina: null, salvarPagina: async p => { pagina = p; } });
      return { ...r, rede: true, verificacao_rede_em: new Date().toISOString() };
    } finally {
      if (cdp && pagina?.target) await cdp.send('Target.closeTarget', { targetId: pagina.target }).catch(() => {});
      cdp?.fechar();
    }
  } }));
  await salvar('resultado.json', { ...r, observado_em: new Date().toISOString(), origem: 'EXPERIMENTO_UNICO_SEPARADO_DO_MANTENEDOR' });
  console.log(JSON.stringify({ estado: r.estado, emissao: false, pausa_mantenedor_preservada: true, rede: r.rede === true }));
}
if (process.argv[1] && import.meta.url === pathToFileURL(process.argv[1]).href) main().catch(() => { console.error('EXPERIMENTO_SP_INTERROMPIDO_SEM_REPETICAO');process.exitCode = 2; });
