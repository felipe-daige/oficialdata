/** Interface local: node cli.mjs catalogo.json instancia observar|iniciar|parar|adquirir|liberar [lease]
 * Catálogo é configuração privada do operador, nunca entrada de uma requisição web.
 */
import { readFile, mkdir, realpath, writeFile, rename } from 'node:fs/promises';
import { join, isAbsolute } from 'node:path';
import { fileURLToPath } from 'node:url';
import { spawn } from 'node:child_process';
import { validarCatalogo, sinalPublico, decidirRecuperacao } from './contrato.mjs';
import { GestorChrome, processosDoPerfil } from './gestor.mjs';
import { observarLocal } from './saude.mjs';

const arquivo = fileURLToPath(import.meta.url);
export async function executar(argv) {
  const [catalogo, instancia, acao, lease = '', bloqueado = '', solicitante = String(process.ppid)] = argv;
  if (!['observar', 'supervisionar', 'iniciar', 'parar', 'adquirir', 'liberar', 'pausar-humano', 'retomar-humano'].includes(acao)) throw Error('Ação inválida');
  const config = JSON.parse(await readFile(catalogo, 'utf8'));
  const todos = validarCatalogo(config.instancias);
  const limiteNo = config.limite_instancias ?? 1;
  if (!Number.isInteger(limiteNo) || limiteNo < 1 || limiteNo > 16) throw Error('Limite do nó inválido');
  const m = todos.find(x => x.id === instancia && x.no === config.no);
  if (!m) throw Error('Instância não pertence ao nó');
  if (!isAbsolute(config.estado ?? '')) throw Error('Diretório de estado inválido');
  await mkdir(config.estado, { recursive: true, mode: 0o700 });
  if (await realpath(config.estado) !== config.estado) throw Error('Estado não pode ser symlink');
  const estado = join(config.estado, instancia);
  await mkdir(estado, { recursive: true, mode: 0o700 });
  if (await realpath(estado) !== estado) throw Error('Instância não pode ser symlink');
  if (bloqueado !== '--sob-flock') {
    // flock pertence ao processo supervisor, liberado pelo kernel inclusive após crash.
    // Uma trava de nó também serializa perfil/estado entre instâncias do catálogo.
    return await new Promise((resolve, reject) => {
      const filho = spawn('flock', ['-w', '10', join(config.estado, 'gestor.lock'),
        process.execPath, arquivo, catalogo, instancia, acao, lease, '--sob-flock', solicitante],
      { stdio: ['ignore', 'pipe', 'pipe'] });
      let out = '', err = '';
      filho.stdout.on('data', d => { out += d; });
      filho.stderr.on('data', d => { err += d; });
      filho.on('error', reject);
      filho.on('exit', code => {
        if (code !== 0) reject(Error(err.trim() || 'Trava indisponível'));
        else { try { resolve(JSON.parse(out)); } catch { reject(Error('Resposta inválida do gestor')); } }
      });
    });
  }
  const gestor = new GestorChrome(m, estado);
  if (acao === 'pausar-humano') return gestor.pausarHumano();
  if (acao === 'retomar-humano') return gestor.retomarHumano();
  if (acao === 'supervisionar' && await gestor.pausaHumana()) {
    return { decisao: 'AGUARDANDO_INTERVENCAO_HUMANA', ...(await gestor.pausarHumano()) };
  }
  const iniciarComLimite = async () => {
    if (!(await processosDoPerfil(m.perfil)).length) {
      let ativos = 0;
      for (const item of todos.filter(x => x.no === config.no)) {
        ativos += (await processosDoPerfil(item.perfil)).length;
      }
      if (ativos >= limiteNo) return { iniciado: false, motivo: 'CAPACIDADE_DO_NO' };
    }
    return gestor.iniciar();
  };
  if (acao === 'observar' || acao === 'supervisionar') {
    const estadoAtual = await observarLocal(m);
    if (acao === 'observar') return sinalPublico(m, estadoAtual);
    let recuperacao = {};
    try { recuperacao = JSON.parse(await readFile(join(estado, 'recuperacao.json'), 'utf8')); }
    catch (e) { if (e.code !== 'ENOENT') throw e; }
    estadoAtual.leases = Object.keys(await gestor.leases()).length;
    const decisao = decidirRecuperacao(m, { ...estadoAtual, ...recuperacao });
    let resultado = null;
    if (decisao === 'INICIAR') {
      recuperacao = { falhas: Math.min(6, (recuperacao.falhas ?? 0) + 1), ultima_tentativa: Date.now() };
      // Persistir tentativa ANTES do spawn: crash não perde backoff.
      await writeFile(join(estado, 'recuperacao.json.tmp'), JSON.stringify(recuperacao), { mode: 0o600 });
      await rename(join(estado, 'recuperacao.json.tmp'), join(estado, 'recuperacao.json'));
      try { resultado = await iniciarComLimite(); }
      catch { resultado = { iniciado: false, motivo: 'FALHA_INICIALIZACAO' }; }
    }
    // Não zera falhas por PID vivo. A adoção do adaptador funcional é necessária para rearmar.
    const sinal = sinalPublico(m, estadoAtual);
    await writeFile(join(estado, 'sinal.json.tmp'), JSON.stringify(sinal), { mode: 0o600 });
    await rename(join(estado, 'sinal.json.tmp'), join(estado, 'sinal.json'));
    return { decisao, resultado, sinal };
  }
  await gestor.preparar();
  if (acao === 'iniciar') return iniciarComLimite();
  if (acao === 'parar') return gestor.parar();
  if (!/^[1-9]\d*$/.test(solicitante)) throw Error('PID solicitante inválido');
  if (acao === 'adquirir') return gestor.adquirir(Number(solicitante));
  return gestor.liberar(lease, Number(solicitante));
}

if (process.argv[1] && fileURLToPath(import.meta.url) === process.argv[1]) {
  executar(process.argv.slice(2)).then(r => process.stdout.write(JSON.stringify(r) + '\n'))
    .catch(e => { process.stderr.write(`${e.message}\n`); process.exitCode = 1; });
}
