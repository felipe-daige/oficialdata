/** CLI local consentida. Uma conexão; somente DOM existente, incluindo iframes da mesma origem. */
import { open, mkdir, writeFile, unlink, realpath } from 'node:fs/promises';
import { createHash, randomUUID } from 'node:crypto';
import { join, isAbsolute } from 'node:path';
import { pathToFileURL } from 'node:url';
import readline from 'node:readline';
import { conectarPorPerfil } from './cdp-browser-ws.mjs';
import { expressaoPe, classificarPe } from '../src/sefaz-pe/diagnostico.mjs';
import { expressaoFontesPortal } from '../src/sefaz-pe/fontes-portal.mjs';

export async function lerFontesPortal(browser) {
  const paginas = await browser.pages();
  try {
    for (const p of paginas) {
      if (new URL(p.url()).hostname === 'atendimento.sefaz.pe.gov.br')
        return await p.avaliar(expressaoFontesPortal);
    }
    return { fontes: [] };
  } finally { await Promise.allSettled(paginas.map(p => p.soltar())); }
}

export async function inspecionarPe(browser) {
  const paginas = await browser.pages();
  const documentos = [];
  try {
    for (const p of paginas) {
      let host;
      try { host = new URL(p.url()).hostname; } catch { continue; }
      if (!['efisco.sefaz.pe.gov.br', 'atendimento.sefaz.pe.gov.br', 'sso.acesso.gov.br',
        'sso.sefaz.pe.gov.br', 'sso.transdigital.ati.pe.gov.br'].includes(host)) continue;
      try { documentos.push(...(await p.avaliar(expressaoPe)).documentos); }
      catch { documentos.push({ url: `https://${host}/[LEITURA_INDISPONIVEL]`, marcadores: {} }); }
    }
    return { instante: new Date().toISOString(), documentos,
      estados: classificarPe({ documentos }), somenteLeitura: true };
  } finally {
    await Promise.allSettled(paginas.map(p => p.soltar()));
  }
}

export async function executar(argv, { conectar = conectarPorPerfil } = {}) {
  const arg = nome => argv[argv.indexOf(`--${nome}`) + 1];
  if (!argv.includes('--perfil') || !argv.includes('--saida')) throw Error('Informe --perfil e --saida absolutos.');
  const perfil = arg('perfil'), saida = arg('saida');
  if (!isAbsolute(perfil) || !isAbsolute(saida)) throw Error('Caminhos devem ser absolutos.');
  const canonico = await realpath(perfil);
  const trava = join('/tmp', `sefaz-pe-inspecao-${createHash('sha256').update(canonico).digest('hex')}.lock`);
  // Exclusão local por perfil: duplicação não cria outro diálogo. Trava órfã requer revisão manual.
  const fd = await open(trava, 'wx', 0o600);
  let browser;
  try {
    await mkdir(saida, { recursive: true, mode: 0o700 });
    console.log('AGUARDANDO_PERMITIR: uma conexão, prazo10min, sem reconexão automática.');
    browser = await conectar({ perfil: canonico, consentimentoMs: 600000 });
    async function ler(fontes = false) {
      const r = fontes ? { instante: new Date().toISOString(), ...(await lerFontesPortal(browser)) }
        : await inspecionarPe(browser);
      const nome = join(saida, `${Date.now()}-${randomUUID()}.json`);
      await writeFile(nome, JSON.stringify(r, null, 2), { mode: 0o600, flag: 'wx' });
      console.log(JSON.stringify(r));
    }
    await ler();
    if (argv.includes('--uma-leitura')) {
      await ler(true);
      console.log('LEITURA_UNICA_CONCLUIDA: Chrome/perfil preservados.');
      return;
    }
    console.log('CONECTADO: comandos = ler, fontes (GET JavaScript referenciado), sair. Nenhuma emissão. Prazo30min.');
    const rl = readline.createInterface({ input: process.stdin });
    const timer = setTimeout(() => rl.close(), 30 * 60000);
    try {
      for await (const linha of rl) {
        if (linha.trim() === 'sair') break;
        if (linha.trim() === 'ler') await ler();
        else if (linha.trim() === 'fontes') await ler(true);
        else console.log('COMANDO_RECUSADO');
      }
    } finally { clearTimeout(timer); rl.close(); }
  } finally {
    await browser?.disconnect().catch(() => undefined);
    await fd.close();
    await unlink(trava);
  }
}

if (process.argv[1] && import.meta.url === pathToFileURL(process.argv[1]).href) {
  executar(process.argv.slice(2)).catch(() => {
    console.error('INSPECAO_INTERROMPIDA: conferir consentimento, caminhos e trava; nenhum retry automático.');
    process.exitCode = 2;
  });
}
