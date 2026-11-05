import { readFile, mkdir, open, rename } from 'node:fs/promises';
import { createRequire } from 'node:module';
import { comChromeDedicadoSp } from '../src/sefaz-sp/dedicado.mjs';
import { conectarCdpManterSp, manterAplicacaoSp } from '../src/sefaz-sp/manter.mjs';
import { rodadaMonitorDedicadoSp, admissaoMonitorDedicadoSp } from '../src/sefaz-sp/monitor-dedicado.mjs';
const base = process.argv[2], dir = base + '/monitor';
async function ler(nome) { try { return JSON.parse(await readFile(dir + '/' + nome, 'utf8')); } catch (e) { if (e.code === 'ENOENT') return null;throw e; } }
async function salvar(nome, dados) {
  const f = await open(dir + '/' + nome + '.tmp', 'w', 0o600);
  try { await f.writeFile(JSON.stringify(dados, null, 2));await f.sync(); } finally { await f.close(); }
  await rename(dir + '/' + nome + '.tmp', dir + '/' + nome);
}
if (process.argv.includes('--estado')) {
  const estado = await ler('estado.json');console.log(JSON.stringify({ ...estado, admissao: admissaoMonitorDedicadoSp(estado) }));
} else {
  if (!process.argv.includes('--rodada')) throw Error('MONITOR_SP_EXIGE_RODADA');
  let login;
  try { login = JSON.parse(await readFile(base + '/login-humano-20261105-resultado.json', 'utf8')); }
  catch (e) { if (e.code !== 'ENOENT') throw e; }
  if (!login) {
    console.log(JSON.stringify({ estado: 'AGUARDANDO_LOGIN_COMPROVADO', admissao: false, rede_nesta_rodada: false }));
    process.exit(0);
  }
  await comChromeDedicadoSp({ base,
    conectar: browserURL => createRequire('/app/package.json')('puppeteer-core').connect({ browserURL, defaultViewport: null }),
    executar: async (browser, meta) => {
      await mkdir(dir, { recursive: true, mode: 0o700 });
      const anterior = await ler('estado.json');
      if (login.estado !== 'LOGIN_HUMANO_E_SERVIDOR_CONFIRMADOS' && !anterior?.servidor_confirmado) {
        let formulario = false;
        for (const page of await browser.pages()) formulario ||= await page.evaluate(() => location.hostname === 'www4.fazenda.sp.gov.br'
          && !!document.querySelector('#formEmitir #tipoDocumento')
          && [...document.querySelectorAll('button')].some(b => b.textContent.trim() === 'Sair')
          && !/HTTP ERROR 500|Problema \(20\)|Failed to resume the session/i.test(document.body?.textContent ?? '')).catch(() => false);
        if (!formulario) {
          console.log(JSON.stringify({ estado: 'AGUARDANDO_LOGIN_COMPROVADO', admissao: false, rede_nesta_rodada: false }));return;
        }
        // O operador pode terminar depois do observador. DOM só libera a leitura nova,
        // nunca a admissão: manterAplicacaoSp ainda precisa confirmar o servidor.
      }
      const estado = await rodadaMonitorDedicadoSp({ anterior, verificar: async () => {
        const cdp = await conectarCdpManterSp({ browserURL: `http://127.0.0.1:${meta.porta}` });
        try { return await manterAplicacaoSp({ cdp, pagina: await ler('pagina.json'), salvarPagina: p => salvar('pagina.json', p) }); }
        finally { cdp.fechar(); }
      } });
      await salvar('estado.json', { ...estado, chrome: { pid: meta.pid, inicio: meta.inicio }, perfil_compartilhado: false });
      console.log(JSON.stringify({ estado: estado.estado, admissao: estado.admissao, pausado: estado.pausado, verificado_em: estado.verificado_em }));
    } });
}
