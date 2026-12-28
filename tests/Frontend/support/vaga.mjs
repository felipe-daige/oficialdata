import { spawn } from 'node:child_process';
import { mkdirSync } from 'node:fs';

// Vagas de navegador para a MÁQUINA toda, não por worktree. Em 28/12/2026 várias sessões abriram
// navegadores juntas, a memória e o swap acabaram e a VPS caiu com a produção e os logins dos robôs.
// Quem segura a vaga é um `flock` filho preso ao stdin deste processo: se o teste morrer, até por
// SIGKILL, o kernel libera a vaga sozinho.
const pasta = process.env.VAGAS_NAVEGADOR_DIR || '/run/lock/oficialdata-navegador';
const total = Number(process.env.VAGAS_NAVEGADOR || 2);

function tentar(numero) {
    return new Promise((resolve, reject) => {
        const filho = spawn('flock', ['-n', '-E', '75', `${pasta}/${numero}`, 'sh', '-c', 'echo ok; exec cat >/dev/null'],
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
    for (let avisou = false; ; avisou = true) {
        for (let i = 1; i <= total; i++) {
            const filho = await tentar(i);
            if (filho) return filho;
        }
        if (!avisou) console.error(`Esperando vaga de navegador (${total} por vez na máquina).`);
        await new Promise(resolve => setTimeout(resolve, 1000));
    }
}

// Uma vaga por processo: teste que abre dois navegadores não espera por si mesmo.
let vaga;
export const vagaDeNavegador = () => (vaga ??= pegar());
