/** Provider experimental PB, sem sessão persistente/solver/retry, gate fechado. */
import { mkdir, writeFile } from 'node:fs/promises';
import { join, isAbsolute } from 'node:path';
import { randomUUID } from 'node:crypto';
import { ENTRADA_PB, FORMULARIO_PB, conferirContratoPb, lerContratoPb } from './formulario.mjs';
import { planoPb, vigiarAtoPb, desafioVisivelPb } from './ato.mjs';

export async function capturarPb(page, documento, { marcarClique, marcarPost,
  timeout = 45000, esperar = ms => new Promise(r => setTimeout(r, ms)), vigiar = vigiarAtoPb } = {}) {
  const plano = planoPb(documento);
  if (typeof marcarClique !== 'function' || typeof marcarPost !== 'function') throw Error('MARCADOR_PB_OBRIGATORIO');
  const guarda = await vigiar(page, { marcarPost });
  try {
    await page.goto(ENTRADA_PB, { waitUntil: 'domcontentloaded', timeout: 30000 });
    const frame = await page.waitForFrame(f => f.url().split('?')[0] === FORMULARIO_PB, { timeout: 15000 });
    await frame.waitForSelector('[name="g-recaptcha-response"]', { timeout: 15000 });
    conferirContratoPb(await lerContratoPb(frame));
    if (!(await frame.$eval('[name="rdbTpDocumento"][value="2"]', e => { e.click();return e.checked; })))
      throw Error('TIPO_PB_NAO_CONFIRMADO');
    const preenchido = await frame.$eval('[name="edtNrDocumento"]', (e, doc) => {
      if (e.value) throw Error('CAMPO_PREENCHIDO');
      e.value = doc.replace(/^(\d{2})(\d{3})(\d{3})(\d{4})(\d{2})$/, '$1.$2.$3/$4-$5');
      e.dispatchEvent(new Event('input', { bubbles: true }));e.dispatchEvent(new Event('change', { bubbles: true }));
      return e.value.replace(/\D/g, '');
    }, plano.documento);
    if (preenchido !== plano.documento) throw Error('DOCUMENTO_NAO_CONFERE');
    await page.bringToFront();
    await marcarClique({ ...plano, instante: new Date().toISOString() });
    await frame.$eval('button.g-recaptcha,input.g-recaptcha', e => e.click());
    const fim = Date.now() + timeout;
    do {
      await esperar(500);
      const { posts, resposta } = guarda.estado();
      if (resposta?.pdf && resposta.http === 200 && posts === 1) return { estado: 'SUCESSO',
        bytes: resposta.bytes, sha256: resposta.sha256, posts_atf: 1, origem_respondeu: true };
      if (resposta) return { estado: 'FALHA', codigo: 'RESPOSTA_PB_NAO_HOMOLOGADA',
        posts_atf: posts, origem_respondeu: true, recuperavel: false };
      const desafio = await desafioVisivelPb(page);
      if (desafio) return { estado: 'FALHA', codigo: 'CAPTCHA_HUMANO_NECESSARIO', posts_atf: posts,
        recuperavel: false, origem_respondeu: true };
    } while (Date.now() < fim);
    return { estado: 'FALHA', codigo: 'RESULTADO_INDETERMINADO_SEM_REPETICAO',
      posts_atf: guarda.estado().posts, recuperavel: false };
  } finally { await guarda.fechar(); }
}

export async function pedirCertidaoPb(corpo) {
  let plano;
  try { plano = planoPb(corpo?.documento); }
  catch { return { estado: 'FALHA', codigo: 'ALVO_NAO_HOMOLOGADO', recuperavel: false }; }
  const base = process.env.RPA_SEFAZ_PB_ATOS_DIR ?? '/estado/sefaz-pb/atos';
  if (!isAbsolute(base)) return { estado: 'FALHA', codigo: 'SAIDA_INVALIDA', recuperavel: false };
  await mkdir(base, { recursive: true, mode: 0o700 });
  const dir = join(base, randomUUID());await mkdir(dir, { mode: 0o700 });
  const { comChromeHonesto } = await import('../navegador-honesto.js');
  try {
    return await comChromeHonesto('sefaz-pb-certidao', async page => {
      const r = await capturarPb(page, plano.documento, {
        marcarClique: dados => writeFile(join(dir, 'clique-iniciado.json'), JSON.stringify(dados), { flag: 'wx', mode: 0o600 }),
        marcarPost: dados => writeFile(join(dir, 'post-iniciado.json'), JSON.stringify({ ...plano, ...dados }), { flag: 'wx', mode: 0o600 }),
      });
      if (r.estado !== 'SUCESSO') return r;
      await writeFile(join(dir, 'documento-original.pdf'), r.bytes, { flag: 'wx', mode: 0o600 });
      const { bytes, ...envelope } = r;
      await writeFile(join(dir, 'resultado.json'), JSON.stringify(envelope), { flag: 'wx', mode: 0o600 });
      return { ...envelope, pdf_base64: bytes.toString('base64') };
    });
  } catch { return { estado: 'FALHA', codigo: 'ATO_PB_NAO_CONFERIDO_SEM_REPETICAO', recuperavel: false }; }
}
