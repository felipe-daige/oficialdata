/** Coordena consumidores legados sem substituir sua API de navegador. */
import { readFile } from 'node:fs/promises';
import { join } from 'node:path';
import { executar } from './cli.mjs';
import { validarCatalogo } from './contrato.mjs';
import { travarAba } from './sessoes.mjs';

export async function criarReservaLegada({ catalogo, instancia, perfil, comandar = executar, travar = travarAba }) {
  const config = JSON.parse(await readFile(catalogo, 'utf8'));
  const m = validarCatalogo(config.instancias).find(m => m.id === instancia && m.no === config.no);
  if (!m || m.modo === 'externo' || m.perfil !== perfil) throw Error('PERFIL_LEGADO_NAO_ADOTADO');
  const comando = (acao, lease = '') => comandar([catalogo, instancia, acao, lease, '', String(process.pid)]);
  return async callback => {
    let lease, liberar;
    try {
      lease = (await comando('adquirir')).lease;
      liberar = await travar(join(config.estado, instancia, 'aba.lock'));
      // Não usar timeout global: callback ainda vivo mantém o lease até terminar.
      return await callback();
    } finally {
      try { if (lease) await comando('liberar', lease); }
      finally { if (liberar) await liberar(); }
    }
  };
}
