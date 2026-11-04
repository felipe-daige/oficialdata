/** Uma única operação SP entre mantenedor, sonda e emissor. Nunca expirar trava por tempo. */
import { mkdir, open, unlink } from 'node:fs/promises';
import { dirname } from 'node:path';
export const TRAVA_OPERACAO_SP = '/estado/sefaz-sp/sonda-isolada/operacao.lock';
export async function comExclusaoSp(executar, { arquivo = TRAVA_OPERACAO_SP } = {}) {
  await mkdir(dirname(arquivo), { recursive: true, mode: 0o700 });
  let fd;
  try { fd = await open(arquivo, 'wx', 0o600); }
  catch (e) { if (e.code === 'EEXIST') return { estado: 'SESSAO_OCUPADA', codigo: 'SESSAO_OCUPADA', emissao: false };throw e; }
  try {
    await fd.writeFile(JSON.stringify({ pid: process.pid, inicio: new Date().toISOString() }));await fd.sync();
    return await executar();
  } finally { await fd.close();await unlink(arquivo); }
}
