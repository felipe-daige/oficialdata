/** Experimento único, sem login/emissão; reserva impede repetir uma navegação indeterminada. */
import { open, readFile } from 'node:fs/promises';
import { conferirBaseDedicadoSp, comChromeDedicadoSp } from './dedicado.mjs';
import { sondarBrowserSp } from './sonda.mjs';
import { janelaExperimentoSp } from './experimento.mjs';

async function exclusivo(arquivo, valor) {
  const f = await open(arquivo, 'wx', 0o600);
  try { await f.writeFile(JSON.stringify(valor, null, 2));await f.sync(); } finally { await f.close(); }
  const d = await open(arquivo.slice(0, arquivo.lastIndexOf('/')), 'r');try { await d.sync(); } finally { await d.close(); }
}
async function consultar(base) {
  try { return { ...(JSON.parse(await readFile(base + '/diagnostico-resultado.json', 'utf8'))), recuperacao_local: true }; }
  catch (e) { if (e.code !== 'ENOENT') throw e; }
  try {
    await readFile(base + '/diagnostico-reserva.json');
    return { estado: 'EXPERIMENTO_INDETERMINADO_SEM_REPETICAO', emissao: false, rede: false };
  } catch (e) { if (e.code !== 'ENOENT') throw e;return null; }
}
export async function diagnosticarDedicadoSp({ base, agora = () => new Date(),
  executor = comChromeDedicadoSp, sondar = sondarBrowserSp, instrumentar,
  conectar, consultarAnterior = consultar, reservar = exclusivo, salvar = exclusivo } = {}) {
  conferirBaseDedicadoSp(base, ':108');
  const anterior = await consultarAnterior(base);if (anterior) return anterior;
  if (!janelaExperimentoSp(agora())) return { estado: 'AGUARDANDO_JANELA_BRT', emissao: false, rede: false };
  try {
    await reservar(base + '/diagnostico-reserva.json', { iniciado_em: agora().toISOString(), maximo_entradas: 1,
      maximo_logins: 0, maximo_emissoes: 0, hipotese: 'Identificar os parâmetros oficiais de reautenticação exigidos pelo cliente SIDEB, sem alterar esses parâmetros' });
  } catch (e) {
    if (e.code === 'EEXIST') return { estado: 'EXPERIMENTO_JA_RESERVADO_SEM_REPETICAO', emissao: false, rede: false };
    throw e;
  }
  let r;
  try {
    r = await executor({ base, conectar, executar: browser => sondar(browser, { instrumentar }) });
  } catch { r = { estado: 'EXPERIMENTO_INDETERMINADO_SEM_REPETICAO' }; }
  const resultado = { ...r, emissao: false, login_automatico: false, origem: 'DIAGNOSTICO_DEDICADO_UNICO', observado_em: agora().toISOString() };
  await salvar(base + '/diagnostico-resultado.json', resultado);return resultado;
}
