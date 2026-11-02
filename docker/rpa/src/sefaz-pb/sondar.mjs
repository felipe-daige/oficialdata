/** Só GET público em Chrome descartável; POSTs bloqueados na descoberta. */
import { writeFile, mkdir } from 'node:fs/promises';
import { ENTRADA_PB, FORMULARIO_PB, lerContratoPb, conferirContratoPb } from './formulario.mjs';
import { comChromeHonesto } from '../navegador-honesto.js';

const dir = process.env.RPA_SEFAZ_PB_SONDA_DIR;
if (!dir?.startsWith('/estado/sefaz-estaduais/evidencias/')) throw Error('SAIDA_PRIVADA_OBRIGATORIA');
await mkdir(dir, { recursive: true, mode: 0o700 });
await comChromeHonesto('sefaz-pb-descoberta', async page => {
  let bloqueados = 0;
  await page.setRequestInterception(true);
  page.on('request', r => {
    if (!['GET', 'HEAD'].includes(r.method())) { bloqueados++;return r.abort(); }
    return r.continue();
  });
  const inicio = Date.now();
  await page.goto(ENTRADA_PB, { waitUntil: 'domcontentloaded', timeout: 30000 });
  const frame = await page.waitForFrame(f => f.url().split('?')[0] === FORMULARIO_PB, { timeout: 15000 });
  await frame.waitForSelector('[name="g-recaptcha-response"]', { timeout: 15000 });
  const contrato = await lerContratoPb(frame);
  const r = { ...conferirContratoPb(contrato), observado_em: new Date().toISOString(),
    milissegundos: Date.now() - inicio, requisicoes_nao_get_bloqueadas: bloqueados, contrato_observado: contrato };
  await writeFile(dir + '/sonda.json', JSON.stringify(r, null, 2), { mode: 0o600 });
  console.log(JSON.stringify(r));
});
