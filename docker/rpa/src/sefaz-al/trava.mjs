/** flock do kernel: queda do processo libera a operação, reserva do ato permanece. */
import { spawn } from 'node:child_process';
export async function adquirirTravaAl(arquivo) {
  return new Promise((resolve, reject) => {
    const p = spawn('flock', ['--nonblock', arquivo, '/bin/sh', '-c', 'printf AL_TRAVADO; cat >/dev/null'], { stdio: ['pipe', 'pipe', 'ignore'] });
    let pronto = false, fim = false;
    const timeout = setTimeout(() => { if (!pronto) { p.stdin.end();p.kill();reject(Error('TRAVA_AL_SEM_RESPOSTA')); } }, 3000);
    p.stdin.on('error', () => {});
    p.once('error', () => { clearTimeout(timeout);reject(Error('TRAVA_AL_INDISPONIVEL')); });
    p.once('exit', () => { fim = true;clearTimeout(timeout);if (!pronto) reject(Error('OPERACAO_AL_OCUPADA')); });
    let texto = '';
    p.stdout.on('data', b => {
      texto += b.toString();if (pronto || !texto.includes('AL_TRAVADO')) return;
      pronto = true;clearTimeout(timeout);
      resolve(async () => { if (fim) return;const saida = new Promise(r => p.once('exit', r));p.stdin.end();await saida; });
    });
  });
}
