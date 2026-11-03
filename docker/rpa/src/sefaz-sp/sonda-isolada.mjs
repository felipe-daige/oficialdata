/** Sonda sob demanda, independente do processo3018: não importa nem desconecta PE. */
import { readFile, mkdir, open, writeFile, rename, unlink } from 'node:fs/promises';
import { pathToFileURL } from 'node:url';
import { processoSpConfere } from './servico.mjs';
import { sondarBrowserSp } from './sonda.mjs';

export async function sondarIsoladamente({ estadoAtendente, verificarProcesso, conectar, executar = sondarBrowserSp }) {
  const antes = await estadoAtendente();
  if (antes.sp?.ocupado || antes.sp?.estado !== 'CONEXAO_EXISTENTE') return { estado: 'ATENDENTE_SP_NAO_OCIOSO', emissao: false };
  if (!await verificarProcesso()) return { estado: 'IDENTIDADE_SP_DIVERGENTE', emissao: false };
  let browser;
  try {
    browser = await conectar();
    const confirmou = await estadoAtendente();
    if (confirmou.sp?.ocupado || confirmou.sp?.estado !== 'CONEXAO_EXISTENTE') return { estado: 'ATENDENTE_SP_NAO_OCIOSO', emissao: false };
    const resultado = await executar(browser);
    const depois = await estadoAtendente();
    return { ...resultado, atendente_sp_ocupado_ao_encerrar: depois.sp?.ocupado === true,
      conexao_pe_preservada: antes.pe?.estado === depois.pe?.estado,
      concorrencia_emissora: 'NAO_HOMOLOGADA_NAO_USAR_COM_ATO_EM_VOO', reinicio_3018: false };
  } finally { await browser?.disconnect(); }
}

async function main() {
  const { config } = await import('../config.js');
  const { default: puppeteer } = await import('puppeteer-core');
  const perfil = process.env.RPA_SEFAZ_SP_PERFIL, endpoint = process.env.RPA_SEFAZ_SP_CDP_HTTP;
  const pid = Number(process.env.RPA_SEFAZ_SP_PID), inicio = process.env.RPA_SEFAZ_SP_INICIO;
  const dir = process.env.RPA_SEFAZ_SP_SONDA_DIR;
  if (perfil !== '/estado/chromes/sefaz-sp-isolado-20261102/perfil' || endpoint !== 'http://127.0.0.1:9346'
    || !Number.isInteger(pid) || pid < 2 || !/^\d+$/.test(inicio ?? '') || dir !== '/estado/sefaz-sp/sonda-isolada') throw Error('CONFIG_SONDA_INVALIDA');
  await mkdir(dir, { recursive: true, mode: 0o700 });
  const lock = dir + '/operacao.lock', fd = await open(lock, 'wx', 0o600);
  try {
    await fd.writeFile(JSON.stringify({ pid: process.pid, inicio: new Date().toISOString() }));await fd.sync();
    const estadoAtendente = async () => {
      const r = await fetch('http://127.0.0.1:3018/estado', { headers: { Authorization: `Bearer ${config.token}` }, signal: AbortSignal.timeout(5000) });
      if (!r.ok) throw Error('ESTADO_INDISPONIVEL');return r.json();
    };
    const verificarProcesso = async () => {
      const argv = (await readFile(`/proc/${pid}/cmdline`, 'utf8')).split('\0');
      const atual = (await readFile(`/proc/${pid}/stat`, 'utf8')).split(') ')[1].split(' ')[19];
      try { await readFile('/estado/sefaz-sp/atos/ato-a-conferir.json');return false; } catch (e) { if (e.code !== 'ENOENT') throw e; }
      return atual === inicio && processoSpConfere(argv, perfil, '9346');
    };
    const resultado = await sondarIsoladamente({ estadoAtendente, verificarProcesso,
      conectar: () => puppeteer.connect({ browserURL: endpoint, defaultViewport: null, protocolTimeout: 20000 }) });
    const bytes = JSON.stringify({ ...resultado, observado_em: new Date().toISOString() });
    await writeFile(`${dir}/estado-${process.pid}.tmp`, bytes, { flag: 'wx', mode: 0o600 });
    await rename(`${dir}/estado-${process.pid}.tmp`, `${dir}/estado.json`);
    console.log(bytes);
  } finally { await fd.close();await unlink(lock); }
}

if (process.argv[1] && import.meta.url === pathToFileURL(process.argv[1]).href) {
  main().catch(() => { console.error('SONDA_SP_ISOLADA_INTERROMPIDA');process.exitCode = 2; });
}
