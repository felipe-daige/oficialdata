import { mkdir, appendFile, writeFile, rename, readFile } from 'node:fs/promises';
import { dirname } from 'node:path';
import { randomUUID } from 'node:crypto';
const estados = ['VIVA', 'EXPIRADA', 'SEM_CONEXAO', 'DESCONHECIDA'];
const data = v => v == null ? null : new Date(v).toISOString();
export function sanitizar(s) {
  if (!estados.includes(s.sessao) || !Number.isSafeInteger(s.visitas) || s.visitas < 0) throw Error('Medição inválida');
  return { ts: data(s.ts), sessao: s.sessao, logada_desde: data(s.logada_desde),
    ultima_visita: data(s.ultima_visita), reentrou: s.reentrou === true, visitas: s.visitas };
}
export function criarRegistro({ status, espelho, medicoes }) {
  let fila = Promise.resolve();
  const serializar = fn => { const tarefa = fila.then(fn); fila = tarefa.catch(() => {}); return tarefa; };
  const atomico = async (arquivo, s) => {
    await mkdir(dirname(arquivo), { recursive: true, mode: 0o700 });
    const tmp = `${arquivo}.${randomUUID()}.tmp`;
    await writeFile(tmp, JSON.stringify(s), { mode: 0o600 }); await rename(tmp, arquivo);
  };
  return {
    publicar: s => serializar(async () => {
      const seguro = sanitizar(s);
      await atomico(status, seguro); await atomico(espelho, seguro);
    }),
    registrar: s => serializar(async () => {
      const seguro = sanitizar(s);
      await mkdir(dirname(medicoes), { recursive: true, mode: 0o700 });
      await appendFile(medicoes, JSON.stringify(seguro) + '\n', { mode: 0o600 });
    }),
  };
}
export async function resumir(arquivo) {
  const linhas = (await readFile(arquivo, 'utf8')).trim().split('\n').filter(Boolean).map(s => sanitizar(JSON.parse(s)));
  const episodios = []; let atual = null;
  for (const s of linhas) {
    if (s.sessao === 'VIVA' && (!atual || atual.inicio !== s.logada_desde)) {
      if (atual) { atual.fim = s.ts; atual.motivo = 'NOVA_OBSERVACAO'; }
      atual = { inicio: s.logada_desde, fim: null, motivo: null, visitas: 0, reentradas: 0 };
      episodios.push(atual);
    }
    if (atual) {
      atual.visitas++; if (s.reentrou) atual.reentradas++;
      if (s.sessao !== 'VIVA') { atual.fim = s.ts; atual.motivo = s.sessao; atual = null; }
    }
  }
  return episodios;
}
