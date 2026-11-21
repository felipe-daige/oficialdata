/**
 * Inventário dos Chromes de login, Xvfb e VNC do `rpa-1`, para o painel `/app/admin/sessoes`
 * (docs/plataforma/rpa/sessoes-logadas.md).
 *
 * Roda DENTRO do `rpa-1` por STDIN, sem estar na imagem, chamado pelo religador do host a cada 2 min:
 *   docker exec -i -u www-data oficialdata-rpa-1 node --input-type=module - --gravar < inventario-chromes.mjs
 * Só LÊ `/proc`, o `DevToolsActivePort` de cada perfil e, onde o Chrome nasceu com porta de automação,
 * o `/json/list` (contagem de abas). 🔴 Nunca abre conexão no Chrome de websocket consentido (o do
 * e-CNPJ): cada conexão nova faz ele pedir "Permitir" na tela.
 *
 * Saída: `/dados/app/private/rpa/inventario/chromes.json` (= `storage/app/private/...`), gravada
 * atômica, também impressa no stdout para o religador ler. Nada de URL, cookie ou título de aba.
 */

import { mkdir, readdir, readFile, rename, writeFile } from 'node:fs/promises';

const SAIDA = '/dados/app/private/rpa/inventario/chromes.json';
const TICKS = 100; // getconf CLK_TCK no rpa-1

/** Portas em estado LISTEN (`0A`) de `/proc/net/tcp` e `tcp6` concatenados. */
export const portasEscutando = (texto) => {
  const portas = new Set();
  for (const linha of String(texto).split('\n')) {
    const campos = linha.trim().split(/\s+/);
    if (campos.length < 4 || campos[3] !== '0A' || !campos[1]?.includes(':')) continue;
    portas.add(parseInt(campos[1].split(':').pop(), 16));
  }
  return portas;
};

/** Processo PRINCIPAL de um Chrome com perfil fixo (filhos têm `--type=`); senão nulo. */
export const chromeDe = (argv) => {
  if (!/(google-chrome|\/chrome)$/.test(argv[0] ?? '') || argv.some((a) => a.startsWith('--type='))) return null;
  const perfil = argv.find((a) => a.startsWith('--user-data-dir='))?.slice('--user-data-dir='.length);
  if (!perfil) return null;
  return { perfil, cdp: argv.some((a) => a.startsWith('--remote-debugging-port')) ? 'porta_dinamica' : 'websocket_consentido' };
};

/** Servidor x11vnc: display, porta e endereço de escuta; senão nulo. */
export const vncDe = (argv) => {
  if (!/x11vnc$/.test(argv[0] ?? '')) return null;
  const valor = (nome) => { const i = argv.indexOf(nome); return i >= 0 ? argv[i + 1] : null; };
  return { display: valor('-display'), porta: Number(valor('-rfbport') ?? 5900), escuta: valor('-listen') ?? '0.0.0.0' };
};

const ler = (caminho) => readFile(caminho, 'utf8').catch(() => '');

/** {pid: {argv, ppid, ticks, inicio, pssKb}} de todos os processos visíveis. PSS, não RSS: a árvore do
 * Chrome compartilha páginas e somar RSS passava do teto de 2 GB do container. */
const processos = async () => {
  const lista = {};
  for (const nome of await readdir('/proc').catch(() => [])) {
    if (!/^\d+$/.test(nome)) continue;
    const [cmd, stat, smaps] = await Promise.all([ler(`/proc/${nome}/cmdline`), ler(`/proc/${nome}/stat`), ler(`/proc/${nome}/smaps_rollup`)]);
    if (!stat) continue;
    const campos = stat.slice(stat.lastIndexOf(')') + 2).split(' ');
    lista[nome] = {
      argv: cmd.split('\0').filter(Boolean),
      ppid: campos[1],
      ticks: Number(campos[11]) + Number(campos[12]),
      inicio: Number(campos[19]),
      pssKb: Number(/^Pss:\s+(\d+)/m.exec(smaps)?.[1] ?? 0),
    };
  }
  return lista;
};

const descendentes = (lista, raiz) => {
  const filhos = new Set([raiz]);
  let cresceu = true;
  while (cresceu) {
    cresceu = false;
    for (const [pid, p] of Object.entries(lista)) {
      if (!filhos.has(pid) && filhos.has(p.ppid)) { filhos.add(pid); cresceu = true; }
    }
  }
  return [...filhos];
};

export const inventariar = async () => {
  const boot = Number(/btime (\d+)/.exec(await ler('/proc/stat'))?.[1] ?? 0);
  const desde = (p) => new Date((boot + p.inicio / TICKS) * 1000).toISOString();
  const antes = await processos();
  await new Promise((r) => setTimeout(r, 1000));
  const agora = await processos();
  const portas = portasEscutando(`${await ler('/proc/net/tcp')}\n${await ler('/proc/net/tcp6')}`);

  const chromes = [];
  const vnc = [];
  const xvfb = [];
  for (const [pid, p] of Object.entries(agora)) {
    const chrome = chromeDe(p.argv);
    if (chrome) {
      const arvore = descendentes(agora, pid);
      const cpu = arvore.reduce((t, f) => t + (agora[f].ticks - (antes[f]?.ticks ?? agora[f].ticks)), 0);
      const porta = Number((await ler(`${chrome.perfil}/DevToolsActivePort`)).split('\n')[0]) || null;
      const escutando = porta !== null && portas.has(porta);
      let abas = null;
      if (chrome.cdp === 'porta_dinamica' && escutando) {
        try {
          const lista = await (await fetch(`http://127.0.0.1:${porta}/json/list`, { signal: AbortSignal.timeout(3000) })).json();
          abas = lista.filter((t) => t.type === 'page').length;
        } catch { /* sem resposta: abas fica nulo */ }
      }
      const display = (await ler(`/proc/${pid}/environ`)).split('\0').find((v) => v.startsWith('DISPLAY='))?.slice(8) ?? null;
      chromes.push({
        perfil: chrome.perfil, display, pid: Number(pid), desde: desde(p),
        memoria_mb: Math.round(arvore.reduce((t, f) => t + agora[f].pssKb, 0) / 1024),
        cpu_pct: Math.round((cpu / TICKS) * 100),
        cdp: chrome.cdp, porta, porta_escutando: escutando, abas,
      });
      continue;
    }
    const servidor = vncDe(p.argv);
    if (servidor) vnc.push({ ...servidor, pid: Number(pid), desde: desde(p) });
    if (/Xvfb$/.test(p.argv[0] ?? '') && p.argv[1]) xvfb.push({ display: p.argv[1], pid: Number(pid), desde: desde(p) });
  }

  return { gerado_em: new Date().toISOString(), chromes, vnc, xvfb };
};

// Flag PRÓPRIA: o teste importa este módulo e não pode varrer /proc nem gravar.
if (process.argv.includes('--gravar') || process.argv.includes('--ler')) {
  const dados = await inventariar();
  if (process.argv.includes('--gravar')) {
    await mkdir('/dados/app/private/rpa/inventario', { recursive: true });
    await writeFile(`${SAIDA}.tmp`, JSON.stringify(dados), { mode: 0o644 });
    await rename(`${SAIDA}.tmp`, SAIDA);
  }
  console.log(JSON.stringify(dados));
}
