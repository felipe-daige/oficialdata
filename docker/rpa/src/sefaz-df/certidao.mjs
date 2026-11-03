/** Sessão descartável DF, marcadores privados e retorno do original; gate fechado. */
import { mkdir, writeFile } from 'node:fs/promises';
import { join, isAbsolute } from 'node:path';
import { randomUUID } from 'node:crypto';
import { capturarDf, planoDf } from './ato.mjs';

export async function pedirCertidaoDf(corpo) {
  let plano;
  try { plano = planoDf(corpo?.documento); }
  catch { return { estado: 'FALHA', codigo: 'ALVO_DF_NAO_HOMOLOGADO', recuperavel: false }; }
  const base = process.env.RPA_SEFAZ_DF_ATOS_DIR ?? '/estado/sefaz-df/atos';
  if (!isAbsolute(base)) return { estado: 'FALHA', codigo: 'SAIDA_DF_INVALIDA', recuperavel: false };
  await mkdir(base, { recursive: true, mode: 0o700 });
  const dir = join(base, randomUUID());await mkdir(dir, { mode: 0o700 });
  const { comChromeHonesto } = await import('../navegador-honesto.js');
  try {
    return await comChromeHonesto('sefaz-df-certidao', async page => {
      const r = await capturarDf(page, plano.documento, { confirmo: true,
        marcarInicio: d => writeFile(join(dir, 'post-iniciado.json'), JSON.stringify(d), { flag: 'wx', mode: 0o600 }) });
      if (r.estado !== 'SUCESSO') return r;
      await writeFile(join(dir, 'documento-original.pdf'), r.bytes, { flag: 'wx', mode: 0o600 });
      const { bytes, ...envelope } = r;
      await writeFile(join(dir, 'resultado.json'), JSON.stringify(envelope), { flag: 'wx', mode: 0o600 });
      return { ...envelope, pdf_base64: bytes.toString('base64') };
    });
  } catch { return { estado: 'FALHA', codigo: 'ATO_DF_NAO_CONFERIDO_SEM_REPETICAO', recuperavel: false }; }
}
