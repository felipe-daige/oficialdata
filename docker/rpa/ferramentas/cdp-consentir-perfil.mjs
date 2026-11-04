/** Liga a depuração remota CONSENTIDA num perfil Chrome, sem `--remote-debugging-port`.
 *
 * 🔴 Medido por contraste em 04/11/2026 (mesmo binário, mesmos argumentos, perfil novo):
 * a pref `devtools.remote_debugging.user-enabled` é a ÚNICA variável que faz o Chrome
 * escrever `DevToolsActivePort` e escutar o WebSocket SEM a flag na linha de comando.
 * Sem ela o arquivo nem aparece — e era por isso que o keep-alive do `:90` relatava
 * `SEM_CHROME` sem nunca chegar a pedir consentimento.
 *
 * Importa porque a flag é justamente o que o gov.br recusa no login humano: com a pref,
 * o mesmo Chrome aceita login humano E serve CDP. A API HTTP `/json/*` segue 404 (por
 * desenho), então quem conecta é `cdp-browser-ws.mjs`, lendo o endpoint do perfil.
 * Cada conexão nova ainda exige um clique humano em "Permitir"; o `conexoes` de
 * `infra/sessoes.mjs` reusa a conexão, então é UM clique por processo consumidor.
 *
 * Não inicia, não encerra e não autentica navegador. Nenhum cookie sai do perfil.
 * Contexto: docs/plataforma/rpa/README.md § Login humano gov.br em diagnóstico.
 */
import { readFile, writeFile, rename, stat } from 'node:fs/promises';
import { join } from 'node:path';
import { processosDoPerfil as processosReais } from '../infra/gestor.mjs';

const ARQUIVO = 'Local State';

export async function consentirPerfil({ perfil, processosDoPerfil = processosReais }) {
  if (typeof perfil !== 'string' || !perfil.startsWith('/')) throw Error('PERFIL_INVALIDO');
  await stat(perfil);
  // Chrome mantém as prefs em memória e reescreve o arquivo ao sair: editar com ele
  // vivo perde a alteração em silêncio, que é o pior desfecho possível aqui.
  const vivos = await processosDoPerfil(perfil);
  if (vivos.length) throw Object.assign(Error('CHROME_VIVO'), { code: 'CHROME_VIVO', pids: vivos.map(p => p.pid) });

  const caminho = join(perfil, ARQUIVO);
  let bruto = null;
  try { bruto = await readFile(caminho, 'utf8'); }
  catch (e) { if (e.code !== 'ENOENT') throw e; }

  let estado = {};
  if (bruto !== null && bruto.trim() !== '') {
    // Sobrescrever um Local State ilegível apaga os.crypt e derruba os cookies do perfil.
    try { estado = JSON.parse(bruto); }
    catch { throw Object.assign(Error('LOCAL_STATE_ILEGIVEL'), { code: 'LOCAL_STATE_ILEGIVEL', caminho }); }
    if (estado === null || typeof estado !== 'object' || Array.isArray(estado)) {
      throw Object.assign(Error('LOCAL_STATE_ILEGIVEL'), { code: 'LOCAL_STATE_ILEGIVEL', caminho });
    }
  }

  if (estado.devtools?.remote_debugging?.['user-enabled'] === true) return { alterado: false, caminho };

  const devtools = { ...(estado.devtools ?? {}) };
  devtools.remote_debugging = { ...(devtools.remote_debugging ?? {}), 'user-enabled': true };
  // .tmp + rename: escrita direta trunca o arquivo antes de ter o conteúdo novo.
  const tmp = `${caminho}.tmp`;
  await writeFile(tmp, JSON.stringify({ ...estado, devtools }), { mode: 0o600 });
  await rename(tmp, caminho);
  return { alterado: true, caminho };
}

if (process.argv[1] && import.meta.url === `file://${process.argv[1]}`) {
  const perfil = process.argv[2];
  if (!perfil) { console.error('uso: node cdp-consentir-perfil.mjs <perfil>'); process.exit(2); }
  consentirPerfil({ perfil })
    .then(r => { console.log(JSON.stringify(r)); })
    .catch(e => { console.error(`${e.code ?? 'ERRO'}: ${e.message}${e.pids ? ` pids=${e.pids.join(',')}` : ''}`); process.exit(1); });
}
