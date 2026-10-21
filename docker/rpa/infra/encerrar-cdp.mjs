/** Encerramento gracioso somente do Chrome próprio previamente identificado pelo gestor. */
import { readFile } from 'node:fs/promises';
import { join } from 'node:path';
export async function encerrarCdp(perfil) {
  const [porta, caminho] = (await readFile(join(perfil, 'DevToolsActivePort'), 'utf8')).trim().split('\n');
  if (!/^\d+$/.test(porta) || Number(porta) < 1024 || Number(porta) > 65535 || !/^\/devtools\/browser\/[A-Za-z0-9-]+$/.test(caminho)) throw Error('Endpoint inválido');
  await new Promise((resolve, reject) => {
    const ws = new WebSocket(`ws://127.0.0.1:${porta}${caminho}`);
    let enviado = false;
    const timer = setTimeout(() => { ws.onerror = () => {}; ws.close(); reject(Error('Encerramento CDP excedeu teto')); }, 5000);
    ws.onopen = () => { enviado = true; ws.send(JSON.stringify({ id: 1, method: 'Browser.close' })); };
    ws.onclose = () => { clearTimeout(timer); enviado ? resolve() : reject(Error('CDP desconectado')); };
    ws.onerror = () => { clearTimeout(timer); reject(Error('CDP indisponível')); };
  });
}
