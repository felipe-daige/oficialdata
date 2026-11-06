import { readFile, mkdir, open, rename } from 'node:fs/promises';
import { comChromeDedicadoSp } from '../src/sefaz-sp/dedicado.mjs';
import { conectarCdpManterSp, manterAplicacaoSp } from '../src/sefaz-sp/manter.mjs';
import { rodadaMonitorDedicadoSp, admissaoMonitorDedicadoSp, lerAbaMonitorSp, esperaLoginMonitorSp } from '../src/sefaz-sp/monitor-dedicado.mjs';
import { planoRecuperacaoExecutorSp, recuperarExecutorOficialSp } from '../src/sefaz-sp/recuperacao-executor.mjs';
import { janelaExperimentoSp } from '../src/sefaz-sp/experimento.mjs';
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
    conectar: async browserURL => {
      const cdp = await conectarCdpManterSp({ browserURL });
      return { ...cdp, disconnect: () => cdp.fechar() };
    },
    executar: async (cdp, meta) => {
      await mkdir(dir, { recursive: true, mode: 0o700 });
      const anterior = await ler('estado.json');
      const cookies = (await cdp.send('Storage.getCookies')).cookies;
      const recuperacao = planoRecuperacaoExecutorSp({ anterior: await ler('executor.json'), chrome: meta,
        cookieGovbrPresente: cookies.some(c => c.name === 'Session_Gov_Br_Prod' && ['sso.acesso.gov.br', '.sso.acesso.gov.br'].includes(c.domain)),
        servidorConfirmado: anterior?.servidor_confirmado === true && admissaoMonitorDedicadoSp(anterior) });
      // Plano preserva pendência entre rodadas sem inventar outro reinício.
      const retomada = await recuperarExecutorOficialSp({ plano: recuperacao, janela: janelaExperimentoSp(),
        reservar: async () => {
          const f = await open(dir + '/reentrada-' + meta.pid + '-' + meta.inicio + '.json', 'wx', 0o600);
          try { await f.writeFile(JSON.stringify({ instante: new Date().toISOString(), max_reentradas: 1, logins: 0, emissoes: 0 }));await f.sync(); }
          finally { await f.close(); }
          const d = await open(dir, 'r');try { await d.sync(); } finally { await d.close(); }
        },
        verificar: () => rodadaMonitorDedicadoSp({ anterior: null, verificar: () => manterAplicacaoSp({ cdp,
          pagina: null, salvarPagina: p => salvar('pagina.json', p) }) }) });
      await salvar('executor.json', { ...recuperacao, recuperacao_pendente: retomada?.estado === 'AGUARDANDO_JANELA_PARA_RECUPERACAO', observado_em: new Date().toISOString() });
      if (retomada) {
        await salvar('estado.json', { ...retomada, recuperacao_executor: recuperacao });console.log(JSON.stringify({ estado: retomada.estado, admissao: retomada.admissao === true, recuperacao_executor: recuperacao.estado }));return;
      }
      if (login.estado !== 'LOGIN_HUMANO_E_SERVIDOR_CONFIRMADOS' && !anterior?.servidor_confirmado) {
        const aba = await lerAbaMonitorSp(cdp);
        if (!aba.formulario) {
          const estado = esperaLoginMonitorSp(aba);
          await salvar('estado.json', { ...estado, recuperacao_executor: recuperacao });console.log(JSON.stringify({ ...estado, recuperacao_executor: recuperacao.estado }));return;
        }
        // O operador pode terminar depois do observador. DOM só libera a leitura nova,
        // nunca a admissão: manterAplicacaoSp ainda precisa confirmar o servidor.
      }
      const estado = await rodadaMonitorDedicadoSp({ anterior, verificar: async () => {
        const cdp = await conectarCdpManterSp({ browserURL: `http://127.0.0.1:${meta.porta}` });
        try { return await manterAplicacaoSp({ cdp, pagina: await ler('pagina.json'), salvarPagina: p => salvar('pagina.json', p) }); }
        finally { cdp.fechar(); }
      } });
      await salvar('estado.json', { ...estado, recuperacao_executor: recuperacao, chrome: { pid: meta.pid, inicio: meta.inicio }, perfil_compartilhado: false });
      console.log(JSON.stringify({ estado: estado.estado, admissao: estado.admissao, pausado: estado.pausado, verificado_em: estado.verificado_em }));
    } });
}
