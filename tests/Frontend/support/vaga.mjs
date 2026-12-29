import { spawn } from 'node:child_process';
import { mkdirSync } from 'node:fs';

// Vagas de navegador para a MÁQUINA toda, não por worktree. Em 28/12/2026 várias sessões abriram
// navegadores juntas, a memória e o swap acabaram e a VPS caiu com a produção e os logins dos robôs.
// Quem segura a vaga é um `flock` filho preso ao stdin deste processo: se o teste morrer, até por
// SIGKILL, o kernel libera a vaga sozinho.
const pasta = process.env.VAGAS_NAVEGADOR_DIR || '/run/lock/oficialdata-navegador';
const total = Number(process.env.VAGAS_NAVEGADOR || 2);

function travar(arquivo, ...opcoes) {
    return new Promise((resolve, reject) => {
        const filho = spawn('flock', [...opcoes, `${pasta}/${arquivo}`, 'sh', '-c', 'echo ok; exec cat >/dev/null'],
            { stdio: ['pipe', 'pipe', 'ignore'] });
        filho.once('error', reject);
        filho.once('exit', codigo => codigo === 75 ? resolve(null) : reject(new Error(`flock saiu com ${codigo}`)));
        filho.stdout.once('data', () => {
            filho.removeAllListeners('exit');
            for (const alca of [filho, filho.stdin, filho.stdout]) alca.unref();
            resolve(filho);
        });
    });
}

async function pegar() {
    mkdirSync(pasta, { recursive: true });
    const aviso = setTimeout(() => console.error(`Esperando vaga de navegador (${total} por vez na máquina).`), 1500);
    // Ordem de chegada: só o primeiro da fila procura vaga. Sorteando, um teste esperou 15 min (28/12/2026).
    const fila = await travar('fila');
    try {
        for (;;) {
            for (let i = 1; i <= total; i++) {
                const filho = await travar(i, '-n', '-E', '75');
                if (filho) return filho;
            }
            await new Promise(resolve => setTimeout(resolve, 300));
        }
    } finally {
        clearTimeout(aviso);
        fila.stdin.destroy();
    }
}

// Uma vaga por processo: teste que abre dois navegadores não espera por si mesmo.
let vaga;
export const vagaDeNavegador = () => (vaga ??= pegar());
