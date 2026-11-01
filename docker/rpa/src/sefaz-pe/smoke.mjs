/** Sem --confirmo: somente prévia, sem perfil/rede. Emissão só após autorização por ato. */
import { mkdir, writeFile, open, unlink, realpath } from 'node:fs/promises';
import { createHash } from 'node:crypto';
import { join, isAbsolute } from 'node:path';
import { planoPe, capturarAtoPe, expressaoAtoPe } from './ato.mjs';

const args = process.argv.slice(2);
const arg = nome => args.find(v => v.startsWith(`--${nome}=`))?.slice(nome.length + 3);
const plano = planoPe(arg('cnpj'));
const confirmo = args.includes('--confirmo');
console.log(JSON.stringify({ ...plano, confirmado: confirmo }));
if (confirmo) {
  const destino = arg('saida'), perfil = arg('perfil');
  if (!destino || !perfil || !isAbsolute(destino) || !isAbsolute(perfil)) throw Error('Caminhos privados absolutos obrigatórios.');
  const canonico = await realpath(perfil);
  const trava = join('/tmp', `sefaz-pe-inspecao-${createHash('sha256').update(canonico).digest('hex')}.lock`);
  const fd = await open(trava, 'wx', 0o600);
  let browser, paginas = [], iniciou = false, destinoNovo = false;
  try {
    // Diretório exclusivo por ato; não reutilizar saída de uma tentativa anterior.
    await mkdir(destino, { mode: 0o700 });
    destinoNovo = true;
    const { conectarPorPerfil } = await import('../../ferramentas/cdp-browser-ws.mjs');
    browser = await conectarPorPerfil({ perfil: canonico, consentimentoMs: 600000 });
    paginas = await browser.pages();
    const candidatas = [];
    for (const p of paginas) {
      if (new URL(p.url()).hostname !== 'atendimento.sefaz.pe.gov.br') continue;
      try { if ((await p.avaliar(expressaoAtoPe('preflight', plano.documento, true)))?.tipo_cnpj) candidatas.push(p); }
      catch { /* Não adotar outra sessão ou navegar para autenticar. */ }
    }
    if (candidatas.length !== 1) throw Error('FORMULARIO_PE_AMBIGUO_OU_AUSENTE');
    const r = await capturarAtoPe(candidatas[0], plano.documento, { confirmo,
      marcarInicio: async dados => {
        await writeFile(join(destino, 'ato-iniciado.json'), JSON.stringify(dados, null, 2), { mode: 0o600, flag: 'wx' });
        iniciou = true;
      } });
    await writeFile(join(destino, 'documento-original.pdf'), r.bytes, { mode: 0o600, flag: 'wx' });
    const { bytes, ...resumo } = r;
    const resultado = { ...resumo, bytes: bytes.length, instante: new Date().toISOString() };
    await writeFile(join(destino, 'resultado.json'), JSON.stringify(resultado, null, 2), { mode: 0o600, flag: 'wx' });
    console.log(JSON.stringify(resultado));
  } catch {
    const r = { instante: new Date().toISOString(), estado: iniciou ? 'ATO_INICIADO_RESULTADO_INDETERMINADO' : 'NAO_SUBMETIDO',
      repetir: false, gate_aberto: false };
    if (destinoNovo) await writeFile(join(destino, 'falha.json'), JSON.stringify(r, null, 2),
      { mode: 0o600, flag: 'wx' }).catch(() => {});
    console.error(JSON.stringify(r)); process.exitCode = 2;
  } finally {
    await Promise.allSettled(paginas.map(p => p.soltar()));
    await browser?.disconnect().catch(() => undefined);
    await fd.close(); await unlink(trava);
  }
}
