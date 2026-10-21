/** Ciclo de vida local; chamadas serializadas pelo CLI/flock. Sem login ou lógica de portal. */
import { mkdir, readFile, readdir, realpath, writeFile, rename, unlink } from 'node:fs/promises';
import { join } from 'node:path';
import { spawn } from 'node:child_process';
import { randomUUID } from 'node:crypto';
import { validarManifesto, dentro } from './contrato.mjs';
import { encerrarCdp } from './encerrar-cdp.mjs';

export async function identidadeProcesso(pid, proc = '/proc') {
  try {
    const [stat, cmd] = await Promise.all([
      readFile(join(proc, String(pid), 'stat'), 'utf8'), readFile(join(proc, String(pid), 'cmdline'), 'utf8'),
    ]);
    const campos = stat.slice(stat.lastIndexOf(')') + 2).split(' ');
    return { pid: Number(pid), inicio: campos[19], argv: cmd.split('\0').filter(Boolean) };
  } catch (e) { if (['ENOENT', 'ESRCH'].includes(e.code)) return null; throw e; }
}
export async function processosDoPerfil(perfil) {
  const saida = [];
  for (const pid of await readdir('/proc')) {
    if (!/^\d+$/.test(pid)) continue;
    const p = await identidadeProcesso(pid);
    if (p?.argv.includes(`--user-data-dir=${perfil}`) && !p.argv.some(a => a.startsWith('--type='))) saida.push(p);
  }
  return saida;
}
const atomico = async (path, obj) => {
  const tmp = `${path}.${randomUUID()}.tmp`;
  await writeFile(tmp, JSON.stringify(obj), { mode: 0o600 }); await rename(tmp, path);
};
const ler = async path => {
  try { return JSON.parse(await readFile(path, 'utf8')); }
  catch (e) { if (e.code === 'ENOENT') return null; throw e; }
};
export class GestorChrome {
  constructor(manifesto, estado) { this.m = validarManifesto(manifesto); this.estado = estado; }
  async preparar() {
    await mkdir(this.estado, { recursive: true, mode: 0o700 });
    if (this.m.modo === 'externo') return;
    await mkdir(this.m.raiz_perfis, { recursive: true, mode: 0o700 });
    const raiz = await realpath(this.m.raiz_perfis);
    if (raiz !== this.m.raiz_perfis) throw Error('Volume de perfis não pode ser symlink');
    await mkdir(this.m.perfil, { recursive: true, mode: 0o700 });
    if (!dentro(raiz, await realpath(this.m.perfil)) || await realpath(this.m.perfil) !== this.m.perfil) throw Error('Perfil não pode apontar para outro diretório');
  }
  async leases() {
    const leases = await ler(join(this.estado, 'leases.json')) ?? {};
    // Tarefa lenta viva nunca perde a proteção apenas porque um TTL venceu.
    for (const [id, l] of Object.entries(leases)) {
      const p = await identidadeProcesso(l.pid);
      if (!p || p.inicio !== l.inicio) delete leases[id];
    }
    await atomico(join(this.estado, 'leases.json'), leases);
    return leases;
  }
  async adquirir(pid) {
    if (await this.pausaHumana()) throw Error('INTERVENCAO_HUMANA');
    const p = await identidadeProcesso(pid);
    if (!p) throw Error('Dono da tarefa ausente');
    const leases = await this.leases();
    if (Object.keys(leases).length >= this.m.limite_tarefas) throw Error('CAPACIDADE_ESGOTADA');
    const id = randomUUID();
    leases[id] = { pid: p.pid, inicio: p.inicio, criado_em: new Date().toISOString() };
    await atomico(join(this.estado, 'leases.json'), leases);
    return { lease: id };
  }
  async liberar(id, pid) {
    const leases = await this.leases(), p = await identidadeProcesso(pid);
    if (!p || leases[id]?.pid !== p.pid || leases[id]?.inicio !== p.inicio) throw Error('Dono da tarefa não confere');
    delete leases[id]; await atomico(join(this.estado, 'leases.json'), leases);
    return { liberada: true };
  }
  async pausaHumana() {
    return await ler(join(this.estado, 'intervencao-humana.json'));
  }
  async pausarHumano() {
    // Persistência antes da drenagem: novas tarefas não podem entrar enquanto
    // as antigas terminam. Sem TTL: expiração não autoriza interromper o humano.
    if (!(await this.pausaHumana())) {
      await atomico(join(this.estado, 'intervencao-humana.json'), { inicio: new Date().toISOString() });
    }
    const tarefas = Object.keys(await this.leases()).length;
    return { estado: tarefas ? 'DRENANDO' : 'PRONTO_PARA_HUMANO', tarefas };
  }
  async retomarHumano() {
    if (Object.keys(await this.leases()).length) throw Error('TAREFAS_EM_ANDAMENTO');
    await unlink(join(this.estado, 'intervencao-humana.json')).catch(e => { if (e.code !== 'ENOENT') throw e; });
    return { retomado: true };
  }
  async iniciar() {
    if (await this.pausaHumana()) throw Error('INTERVENCAO_HUMANA');
    if (this.m.modo === 'externo') throw Error('Instância externa: somente observação');
    await this.preparar();
    const existentes = await processosDoPerfil(this.m.perfil);
    if (existentes.length) return { iniciado: false, motivo: existentes.length === 1 ? 'JA_ATIVO' : 'CONFLITO_DE_PERFIL' };
    if (Object.keys(await this.leases()).length) throw Error('Instância em uso');
    const args = [
      `--user-data-dir=${this.m.perfil}`, '--remote-debugging-address=127.0.0.1',
      '--remote-debugging-port=0', '--no-first-run', '--no-default-browser-check',
      '--disable-background-networking',
      ...(this.m.sandbox === 'container' ? ['--no-sandbox', '--disable-setuid-sandbox'] : []),
      '--window-size=1280,900', '--lang=pt-BR', 'about:blank',
    ];
    const filho = spawn(this.m.executavel, args, {
      env: { ...process.env, DISPLAY: this.m.display }, detached: true, stdio: 'ignore',
    });
    await new Promise((resolve, reject) => { filho.once('spawn', resolve); filho.once('error', reject); });
    filho.unref();
    const p = await identidadeProcesso(filho.pid);
    if (!p) throw Error('Chrome encerrou durante inicialização');
    await atomico(join(this.estado, 'processo.json'), { pid: p.pid, inicio: p.inicio });
    return { iniciado: true, pid: p.pid, funcional: 'desconhecido' };
  }
  async parar() {
    if (await this.pausaHumana()) throw Error('INTERVENCAO_HUMANA');
    if (this.m.modo === 'externo' || this.m.sessao === 'humana') throw Error('Parada requer intervenção coordenada');
    if (Object.keys(await this.leases()).length) throw Error('Instância em uso');
    const salvo = await ler(join(this.estado, 'processo.json'));
    if (!salvo) return { parado: false, motivo: 'SEM_PROPRIEDADE' };
    const p = await identidadeProcesso(salvo.pid);
    if (!p) return { parado: true };
    if (p.inicio !== salvo.inicio || !p.argv.includes(`--user-data-dir=${this.m.perfil}`)) throw Error('Identidade do processo mudou');
    // Browser.close descarrega cookies/SQLite; SIGTERM isolado perdeu cookie no piloto.
    // Externo/humano já recusados acima. Executáveis de teste sem CDP usam SIGTERM.
    if (p.argv.some(a => a.startsWith('--remote-debugging-port='))) {
      try { await encerrarCdp(this.m.perfil); }
      catch (e) {
        if (e.code === 'ENOENT') process.kill(p.pid, 'SIGTERM');
        else return { parado: false, motivo: 'ENCERRAMENTO_CDP_FALHOU' };
      }
    } else process.kill(p.pid, 'SIGTERM');
    for (let i = 0; i < 50; i++) {
      await new Promise(r => setTimeout(r, 100));
      const atual = await identidadeProcesso(p.pid);
      if (!atual || atual.inicio !== p.inicio || !atual.argv.length) {
        await unlink(join(this.estado, 'processo.json')); return { parado: true };
      }
    }
    return { parado: false, motivo: 'NAO_ENCERROU' };
  }
}
